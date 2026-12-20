<?php

namespace App\Services\SalesOrder;

use App\Models\Employee;
use App\Models\SalesOrder;
use App\Models\SalesOrderStockCheck;
use App\Models\StockReservation;
use App\Models\WarehouseStock;
use App\Models\WarehouseStockMovement;
use App\Services\Ppic\FulfilledOrderWorkflowService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SalesOrderRevisionService
{
    public function requestFromPpic(SalesOrder $so, ?Employee $actor, string $reason): array
    {
        return DB::transaction(function () use ($so, $actor, $reason) {
            $lockedSo = SalesOrder::query()->whereKey($so->id)->lockForUpdate()->firstOrFail();
            $fromStatus = strtoupper((string) $lockedSo->status);

            if (! in_array($fromStatus, ['APPROVED', 'STOCK_CHECK', 'RESERVED'], true)) {
                abort(422, "SO berstatus {$fromStatus} tidak bisa diajukan revisi dari PPIC.");
            }

            $releasedCount = $this->releaseActiveReservations($lockedSo, $actor, $reason);

            // Batalkan Draft PR (PR-STK-...) stale jika FulfilledOrderWorkflowService tersedia
            if (class_exists(FulfilledOrderWorkflowService::class)) {
                try {
                    app(FulfilledOrderWorkflowService::class)->cancelStaleStockDraftPr($lockedSo, $actor);
                } catch (\Throwable $e) {
                    // Jangan gagalkan revisi jika belum ada Draft PR
                }
            }

            $soLabel = $lockedSo->so_number ?? $lockedSo->code ?? ('SO-' . $lockedSo->id);
            $nextRev = (int) ($lockedSo->revision_no ?? 0) + 1;

            $updatePayload = ['status' => 'REVISION_REQUESTED'];
            if (Schema::hasColumn('sales_orders', 'revision_no')) {
                $updatePayload['revision_no'] = $nextRev;
            }
            if (Schema::hasColumn('sales_orders', 'revision_reason')) {
                $updatePayload['revision_reason'] = trim($reason);
            }
            if (Schema::hasColumn('sales_orders', 'revision_requested_by')) {
                $updatePayload['revision_requested_by'] = $actor?->id;
            }
            $lockedSo->update($updatePayload);

            $this->writeRevisionLog($lockedSo, $nextRev, 'REQUESTED', $reason, $actor);

            if (Schema::hasTable('sales_order_stock_checks')) {
                SalesOrderStockCheck::create([
                    'sales_order_id'         => $lockedSo->id,
                    'status_from'            => $fromStatus,
                    'status_to'              => 'REVISION_REQUESTED',
                    'total_bom_lines'        => 0,
                    'shortage_lines'         => 0,
                    'total_required_qty'     => 0,
                    'total_available_qty'    => 0,
                    'total_shortage_qty'     => 0,
                    'outcome'                => 'REVISION_REQUESTED',
                    'notes'                  => "Rev-{$nextRev} diminta ke Marketing: " . trim($reason)
                        . ($releasedCount > 0 ? " (Release {$releasedCount} reservasi)" : ''),
                    'checked_by_employee_id' => $actor?->id,
                    'checked_at'             => now(),
                ]);
            }

            $mktUrl = route('marketing.sales-orders.index', ['so_id' => $lockedSo->id]);
            $this->notify('MKT', 'MKT_STAFF', "Revisi SO {$soLabel} (Rev-{$nextRev})", "PPIC meminta revisi {$soLabel}: " . trim($reason), 'warning', $mktUrl);
            $this->notify('MKT', 'MKT_MANAGER', "Info Revisi SO {$soLabel} (Rev-{$nextRev})", "PPIC mengajukan revisi {$soLabel} ke Staff Marketing.", 'info', $mktUrl);

            return ['revision_no' => $nextRev, 'released_count' => $releasedCount];
        });
    }

    public function submitByStaff(SalesOrder $so, ?Employee $actor, ?string $notes = null): void
    {
        DB::transaction(function () use ($so, $actor, $notes) {
            $lockedSo = SalesOrder::query()->whereKey($so->id)->lockForUpdate()->firstOrFail();
            $status = strtoupper((string) $lockedSo->status);

            if (! in_array($status, ['REVISION_REQUESTED', 'REVISION_REJECTED', 'DRAFT'], true)) {
                abort(422, 'Hanya SO berstatus REVISION_REQUESTED, REVISION_REJECTED, atau DRAFT yang bisa dikirim ke Manager Marketing.');
            }

            $lockedSo->update(['status' => 'PENDING_MKT_APPROVAL']);
            $revNo = max(1, (int) ($lockedSo->revision_no ?? 1));
            $soLabel = $lockedSo->so_number ?? $lockedSo->code ?? ('SO-' . $lockedSo->id);

            $this->writeRevisionLog($lockedSo, $revNo, 'SUBMITTED', $notes ?: 'Dikirim oleh Staff Marketing ke Manager Marketing', $actor);

            $this->notify(
                'MKT',
                'MKT_MANAGER',
                "Approval Revisi SO {$soLabel} (Rev-{$revNo})",
                $notes ?: "Staff Marketing telah menyelesaikan revisi {$soLabel} dan menunggu persetujuan.",
                'info',
                route('marketing.sales-orders.index', ['so_id' => $lockedSo->id])
            );
        });
    }

    public function approveByManager(SalesOrder $so, ?Employee $actor, ?string $notes = null): void
    {
        DB::transaction(function () use ($so, $actor, $notes) {
            $lockedSo = SalesOrder::query()->whereKey($so->id)->lockForUpdate()->firstOrFail();
            if (strtoupper((string) $lockedSo->status) !== 'PENDING_MKT_APPROVAL') {
                abort(422, 'Revisi SO hanya bisa di-approve dari status PENDING_MKT_APPROVAL.');
            }

            $updatePayload = ['status' => 'APPROVED'];
            if (Schema::hasColumn('sales_orders', 'revision_approved_by')) {
                $updatePayload['revision_approved_by'] = $actor?->id;
            }
            if (Schema::hasColumn('sales_orders', 'revision_approved_at')) {
                $updatePayload['revision_approved_at'] = now();
            }
            $lockedSo->update($updatePayload);

            $revNo = max(1, (int) ($lockedSo->revision_no ?? 1));
            $soLabel = $lockedSo->so_number ?? $lockedSo->code ?? ('SO-' . $lockedSo->id);

            $this->writeRevisionLog($lockedSo, $revNo, 'APPROVED', $notes ?: 'Revisi disetujui Manager Marketing', $actor);

            $this->notify(
                'PPIC',
                'PPIC_HEAD',
                "SO {$soLabel} Siap Handoff Ulang (Rev-{$revNo})",
                'Revisi SO telah disetujui Manager Marketing. Silakan handoff ulang ke STOCK_CHECK.',
                'success',
                route('ppic.stock-check.index', ['so_id' => $lockedSo->id])
            );
        });
    }

    public function rejectByManager(SalesOrder $so, ?Employee $actor, string $reason): void
    {
        DB::transaction(function () use ($so, $actor, $reason) {
            $lockedSo = SalesOrder::query()->whereKey($so->id)->lockForUpdate()->firstOrFail();
            if (strtoupper((string) $lockedSo->status) !== 'PENDING_MKT_APPROVAL') {
                abort(422, 'Revisi SO hanya bisa ditolak dari status PENDING_MKT_APPROVAL.');
            }

            $updatePayload = ['status' => 'REVISION_REJECTED'];
            if (Schema::hasColumn('sales_orders', 'rejection_reason')) {
                $updatePayload['rejection_reason'] = trim($reason);
            }
            $lockedSo->update($updatePayload);

            $revNo = max(1, (int) ($lockedSo->revision_no ?? 1));
            $soLabel = $lockedSo->so_number ?? $lockedSo->code ?? ('SO-' . $lockedSo->id);

            $this->writeRevisionLog($lockedSo, $revNo, 'REJECTED', trim($reason), $actor);

            $this->notify(
                'MKT',
                'MKT_STAFF',
                "Revisi SO {$soLabel} Ditolak Manager",
                'Alasan penolakan: ' . trim($reason),
                'danger',
                route('marketing.sales-orders.index', ['so_id' => $lockedSo->id])
            );
        });
    }

    private function releaseActiveReservations(SalesOrder $so, ?Employee $actor, string $reason): int
    {
        if (! Schema::hasTable('stock_reservations')) {
            return 0;
        }

        $soLabel = $so->so_number ?? $so->code ?? ('SO-' . $so->id);
        $count = 0;

        $rows = StockReservation::query()
            ->where('sales_order_id', $so->id)
            ->where('status', StockReservation::STATUS_RESERVED)
            ->lockForUpdate()
            ->get();

        foreach ($rows as $res) {
            $stock = WarehouseStock::query()->whereKey($res->warehouse_stock_id)->lockForUpdate()->first();
            if ($stock) {
                $take = min((float) $stock->qty_reserved, (float) $res->qty_reserved);
                $stock->update([
                    'qty_reserved'     => max(0.0, (float) $stock->qty_reserved - $take),
                    'last_movement_at' => now(),
                ]);

                if (Schema::hasTable('warehouse_stock_movements')) {
                    WarehouseStockMovement::create([
                        'warehouse_stock_id'     => $stock->id,
                        'warehouse_id'           => $stock->warehouse_id,
                        'item_id'                => $stock->item_id,
                        'bc_doc_type'            => $stock->bc_doc_type,
                        'movement_type'          => 'RELEASE_RESERVE',
                        'qty_before'             => (float) $stock->qty_on_hand,
                        'qty_delta'              => $take,
                        'qty_after'              => (float) $stock->qty_on_hand,
                        'reference_code'         => $soLabel,
                        'reason'                 => "Release reservasi revisi SO: {$reason}",
                        'created_by_employee_id' => $actor?->id,
                    ]);
                }
            }

            $res->update([
                'status' => defined(StockReservation::class . '::STATUS_RELEASED')
                    ? StockReservation::STATUS_RELEASED
                    : 'RELEASED',
            ]);
            $count++;
        }

        return $count;
    }

    private function writeRevisionLog(SalesOrder $so, int $revNo, string $action, string $notes, ?Employee $actor): void
    {
        if (! Schema::hasTable('sales_order_revisions')) {
            return;
        }

        $items = Schema::hasTable('sales_order_items')
            ? DB::table('sales_order_items')->where('sales_order_id', $so->id)->get()
            : collect();

        DB::table('sales_order_revisions')->insert([
            'sales_order_id'    => $so->id,
            'revision_no'       => $revNo,
            'action'            => $action,
            'notes'             => $notes,
            'actor_employee_id' => $actor?->id,
            'snapshot_json'     => json_encode($items),
            'created_at'        => now(),
            'updated_at'        => now(),
        ]);
    }

    private function notify(string $dept, string $role, string $title, string $message, string $severity, string $url): void
    {
        if (! Schema::hasTable('workflow_notifications')) {
            return;
        }

        DB::table('workflow_notifications')->insert([
            'recipient_employee_id' => null,
            'department_code'       => $dept,
            'role_code'             => $role,
            'module'                => 'SALES_ORDER',
            'severity'              => $severity,
            'title'                 => $title,
            'message'               => $message,
            'action_url'            => $url,
            'read_at'               => null,
            'created_at'            => now(),
            'updated_at'            => now(),
        ]);
    }
}