<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\SalesOrder;
use App\Services\Alerts\UserAlertService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SalesOrderRevisionController extends Controller
{
    public function __construct(private readonly UserAlertService $alerts) {}

    private function actorId(): ?int
    {
        $user = auth()->user();
        if (! $user) {
            return null;
        }

        return $user instanceof Employee ? (int) $user->id : (int) ($user->employee?->id ?? $user->id);
    }

    public function submit(Request $request, SalesOrder $salesOrder): RedirectResponse
    {
        $status = strtoupper(trim((string) $salesOrder->status));
        abort_unless(in_array($status, ['REVISION_REQUESTED', 'REVISION_REJECTED', 'DRAFT', 'REJECTED'], true), 422);

        $data = $request->validate([
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $actorId = $this->actorId();
        $revNo = max(1, (int) ($salesOrder->revision_no ?? 1));

        DB::transaction(function () use ($salesOrder, $data, $actorId, $revNo) {
            $salesOrder->update([
                'status'           => 'PENDING_MKT_APPROVAL',
                'rejection_reason' => null,
                'submitted_by'     => $actorId,
                'submitted_at'     => now(),
                'updated_by'       => $actorId,
            ]);

            if (Schema::hasTable('sales_order_revisions')) {
                DB::table('sales_order_revisions')->insert([
                    'sales_order_id'    => $salesOrder->id,
                    'revision_no'       => $revNo,
                    'action'            => 'SUBMITTED',
                    'notes'             => trim((string) ($data['notes'] ?? 'Revisi SO diajukan ke approval Marketing')),
                    'actor_employee_id' => $actorId,
                    'created_at'        => now(),
                    'updated_at'        => now(),
                ]);
            }
        });

        $this->alerts->notifyPermissionHolders(
            permissionCodes: ['sales_order.approve', 'sales_orders.approve', 'sales_order.all'],
            module: 'sales_order',
            eventType: 'REVISION_SUBMITTED',
            title: "Approval Revisi {$salesOrder->so_number} (Rev-{$revNo})",
            message: "Revisi SO {$salesOrder->so_number} menunggu approval Manager Marketing.",
            severity: 'warning',
            actionUrl: route('marketing.sales-orders.index', ['status' => 'PENDING_MKT_APPROVAL']),
            dedupePrefix: "so_rev_submit:{$salesOrder->id}:rev:{$revNo}"
        );

        return back()->with('toast', [
            'title'   => 'Revisi Diajukan',
            'message' => "{$salesOrder->so_number} (Rev-{$revNo}) menunggu approval Marketing.",
        ]);
    }

    public function approve(Request $request, SalesOrder $salesOrder): RedirectResponse
    {
        $status = strtoupper(trim((string) $salesOrder->status));
        abort_unless($status === 'PENDING_MKT_APPROVAL', 422);

        $actorId = $this->actorId();
        $revNo = max(1, (int) ($salesOrder->revision_no ?? 1));

        DB::transaction(function () use ($salesOrder, $actorId, $revNo) {
            $salesOrder->update([
                'status'      => 'APPROVED',
                'approved_by' => $actorId,
                'approved_at' => now(),
                'updated_by'  => $actorId,
            ]);

            if (Schema::hasTable('sales_order_revisions')) {
                DB::table('sales_order_revisions')->insert([
                    'sales_order_id'    => $salesOrder->id,
                    'revision_no'       => $revNo,
                    'action'            => 'APPROVED',
                    'notes'             => 'Revisi SO disetujui Manager Marketing',
                    'actor_employee_id' => $actorId,
                    'created_at'        => now(),
                    'updated_at'        => now(),
                ]);
            }
        });

        $this->alerts->notifyPermissionHolders(
            permissionCodes: ['menu.ppic.view', 'ppic.stock_check.view', 'ppic.stock_check.run'],
            module: 'ppic',
            eventType: 'REVISION_APPROVED',
            title: "Revisi Disetujui: {$salesOrder->so_number} (Rev-{$revNo})",
            message: "SO {$salesOrder->so_number} kembali APPROVED dan siap cek stok / reservasi ulang.",
            severity: 'success',
            actionUrl: route('ppic.stock-check.index', ['so_id' => $salesOrder->id]),
            dedupePrefix: "so_rev_app:{$salesOrder->id}:rev:{$revNo}"
        );

        return back()->with('toast', [
            'title'   => 'Revisi Disetujui',
            'message' => "{$salesOrder->so_number} kembali berstatus APPROVED.",
        ]);
    }

    public function reject(Request $request, SalesOrder $salesOrder): RedirectResponse
    {
        $status = strtoupper(trim((string) $salesOrder->status));
        abort_unless($status === 'PENDING_MKT_APPROVAL', 422);

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);
        $reason = trim($data['reason']);
        $actorId = $this->actorId();
        $revNo = max(1, (int) ($salesOrder->revision_no ?? 1));

        DB::transaction(function () use ($salesOrder, $reason, $actorId, $revNo) {
            $salesOrder->update([
                'status'           => 'REVISION_REJECTED',
                'rejection_reason' => $reason,
                'updated_by'       => $actorId,
            ]);

            if (Schema::hasTable('sales_order_revisions')) {
                DB::table('sales_order_revisions')->insert([
                    'sales_order_id'    => $salesOrder->id,
                    'revision_no'       => $revNo,
                    'action'            => 'REJECTED',
                    'notes'             => $reason,
                    'actor_employee_id' => $actorId,
                    'created_at'        => now(),
                    'updated_at'        => now(),
                ]);
            }
        });

        if ($salesOrder->created_by) {
            $this->alerts->notifyEmployee(
                employeeId: (int) $salesOrder->created_by,
                module: 'sales_order',
                eventType: 'REVISION_REJECTED',
                title: "Revisi Ditolak: {$salesOrder->so_number} (Rev-{$revNo})",
                message: "Alasan: {$reason}",
                severity: 'danger',
                actionUrl: route('marketing.sales-orders.index', ['q' => $salesOrder->so_number]),
                dedupeKey: "so_rev_rej:{$salesOrder->id}:rev:{$revNo}"
            );
        }

        return back()->with('toast', [
            'title'   => 'Revisi Ditolak',
            'message' => "{$salesOrder->so_number} berstatus REVISION_REJECTED.",
        ]);
    }
}