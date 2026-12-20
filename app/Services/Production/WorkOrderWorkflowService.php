<?php

namespace App\Services\Production;

use App\Models\Employee;
use App\Models\SalesOrder;
use App\Models\StockReservation;
use App\Models\WarehouseStock;
use App\Models\WarehouseStockMovement;
use App\Services\Alerts\UserAlertService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class WorkOrderWorkflowService
{
    public function __construct(private readonly UserAlertService $alerts) {}

    /**
     * Jadwalkan WO dari SO RESERVED.
     * Mendukung:
     * - $splits: [['work_center_id' => 1, 'qty' => 600], ['work_center_id' => 2, 'qty' => 400]]
     *   Jika kosong, otomatis 1 WO per sales_order_item.
     * - $operations: [['operation_name' => 'Cutting', 'work_center_id' => 1, 'is_final' => false], ...]
     *   Jika kosong, otomatis 1 operasi FINAL memakai work_center_id split/WO.
     */
    public function scheduleFromReservedSo(
        SalesOrder $salesOrder,
        ?Employee $actor = null,
        ?string $plannedStart = null,
        ?string $plannedEnd = null,
        ?string $notes = null,
        array $splits = [],
        array $operations = [],
        ?int $targetSalesOrderItemId = null
    ): array {
        $created = [];
        $soLabel = '';
        $revNo = 0;
        $soId = (int) $salesOrder->id;

        DB::transaction(function () use (
            $salesOrder,
            $actor,
            $plannedStart,
            $plannedEnd,
            $notes,
            $splits,
            $operations,
            $targetSalesOrderItemId,
            &$created,
            &$soLabel,
            &$revNo,
            &$soId
        ) {
            $so = SalesOrder::query()->whereKey($salesOrder->id)->lockForUpdate()->firstOrFail();
            $soId = (int) $so->id;
            $status = strtoupper(trim((string) $so->status));

            if ($status !== 'RESERVED') {
                throw new RuntimeException("WO hanya bisa dijadwalkan dari SO berstatus RESERVED (saat ini: {$status}).");
            }

            $so->loadMissing('items');
            $items = $targetSalesOrderItemId
                ? $so->items->where('id', $targetSalesOrderItemId)->values()
                : $so->items->values();

            if ($items->isEmpty()) {
                throw new RuntimeException('Item SO tidak ditemukan untuk dijadwalkan ke Work Order.');
            }

            $soLabel = $so->so_number ?? ('SO-' . $so->id);
            $revNo = max(0, (int) ($so->revision_no ?? 0));
            $now = now();

            $activeReservations = Schema::hasTable('stock_reservations')
                ? StockReservation::query()
                    ->where('sales_order_id', $so->id)
                    ->where('status', StockReservation::STATUS_RESERVED)
                    ->orderBy('id')
                    ->get()
                : collect();

            $woCounter = 0;

            foreach ($items as $itemRow) {
                $itemQty = (float) $itemRow->qty_order;
                $normalizedSplits = $this->normalizeSplits($splits, $itemQty);
                $parentWoId = null;

                foreach ($normalizedSplits as $sIdx => $split) {
                    $woCounter++;
                    $splitQty = (float) $split['qty'];
                    $primaryWcId = $split['work_center_id'];
                    $suffix = count($normalizedSplits) > 1 ? chr(65 + $sIdx) : (string) $woCounter;
                    $woNumber = 'WO-' . $now->format('Ymd') . '-' . $so->id . '-' . $itemRow->id . $suffix . '-R' . $revNo;

                    $woId = (int) DB::table('work_orders')->insertGetId([
                        'wo_number'              => $woNumber,
                        'sales_order_id'         => $so->id,
                        'sales_order_item_id'    => $itemRow->id,
                        'parent_work_order_id'   => $parentWoId,
                        'work_center_id'         => $primaryWcId,
                        'item_id'                => $itemRow->item_id,
                        'bom_header_id'          => $itemRow->bom_header_id,
                        'qty_planned'            => $splitQty,
                        'qty_completed'          => 0,
                        'qty_scrap'              => 0,
                        'status'                 => 'SCHEDULED',
                        'planned_start_at'       => $plannedStart ?: $now,
                        'planned_end_at'         => $plannedEnd ?: null,
                        'notes'                  => $notes ? trim($notes) : null,
                        'created_by_employee_id' => $actor?->id,
                        'updated_by_employee_id' => $actor?->id,
                        'created_at'             => $now,
                        'updated_at'             => $now,
                    ]);

                    if ($sIdx === 0 && count($normalizedSplits) > 1) {
                        $parentWoId = $woId;
                    }

                    $this->seedOperations($woId, $splitQty, $primaryWcId, $operations, $now);

                    if ($woCounter === 1 && Schema::hasTable('work_order_materials') && $activeReservations->isNotEmpty()) {
                        foreach ($activeReservations as $res) {
                            $stock = WarehouseStock::find($res->warehouse_stock_id);
                            DB::table('work_order_materials')->insert([
                                'work_order_id'        => $woId,
                                'stock_reservation_id' => $res->id,
                                'warehouse_stock_id'   => $res->warehouse_stock_id,
                                'item_id'              => $res->item_id ?? $stock?->item_id ?? $itemRow->item_id,
                                'bc_doc_type'          => $stock?->bc_doc_type,
                                'qty_required'         => (float) $res->qty_reserved,
                                'qty_issued'           => 0,
                                'status'               => 'RESERVED',
                                'created_at'           => $now,
                                'updated_at'           => $now,
                            ]);
                        }
                    }

                    $created[] = [
                        'id'             => $woId,
                        'wo_number'      => $woNumber,
                        'work_center_id' => $primaryWcId,
                        'qty_planned'    => $splitQty,
                    ];
                }
            }

            $so->update([
                'status'     => 'IN_PRODUCTION',
                'updated_by' => $actor?->id,
            ]);
        });

        $woList = collect($created)->pluck('wo_number')->implode(', ');
        $this->alerts->notifyPermissionHolders(
            permissionCodes: ['menu.ppic.view', 'ppic.stock_check.view', 'ppic.stock_check.run', 'sales_orders.view'],
            module: 'PRODUCTION',
            eventType: 'WO_SCHEDULED',
            title: "WO Terjadwal: {$soLabel}",
            message: count($created) . " WO dibuat ({$woList}). Status {$soLabel} → IN_PRODUCTION.",
            severity: 'info',
            actionUrl: route('ppic.work-orders.index', ['wo_id' => $created[0]['id'] ?? null]),
            dedupePrefix: "wo_sched:{$soId}:rev:{$revNo}",
            meta: ['sales_order_id' => $soId, 'revision_no' => $revNo, 'work_orders' => $created]
        );

        return $created;
    }

    private function normalizeSplits(array $splits, float $itemQty): array
    {
        $clean = [];
        foreach ($splits as $row) {
            $qty = (float) ($row['qty'] ?? $row['qty_planned'] ?? 0);
            $wcId = isset($row['work_center_id']) && (int) $row['work_center_id'] > 0
                ? (int) $row['work_center_id']
                : null;
            if ($qty > 0) {
                $clean[] = ['work_center_id' => $wcId, 'qty' => $qty];
            }
        }

        if (empty($clean)) {
            return [['work_center_id' => null, 'qty' => $itemQty]];
        }

        $sum = array_sum(array_column($clean, 'qty'));
        if (abs($sum - $itemQty) > 0.01) {
            throw new RuntimeException("Total split qty ({$sum}) harus sama dengan qty SO item ({$itemQty}).");
        }

        return $clean;
    }

    private function seedOperations(int $woId, float $qtyPlanned, ?int $fallbackWcId, array $operations, $now): void
    {
        if (! Schema::hasTable('work_order_operations')) {
            return;
        }

        $cleanOps = [];
        foreach (array_values($operations) as $i => $op) {
            $wcId = (int) ($op['work_center_id'] ?? 0);
            $name = trim((string) ($op['operation_name'] ?? ''));
            if ($wcId <= 0) {
                continue;
            }
            $cleanOps[] = [
                'seq_no'         => $i + 1,
                'operation_name' => $name !== '' ? $name : 'Step ' . ($i + 1),
                'work_center_id' => $wcId,
                'is_final'       => ! empty($op['is_final']),
            ];
        }

        if (empty($cleanOps)) {
            if (! $fallbackWcId) {
                return;
            }
            $cleanOps = [[
                'seq_no'         => 1,
                'operation_name' => 'Produksi Utama',
                'work_center_id' => $fallbackWcId,
                'is_final'       => true,
            ]];
        } else {
            $hasFinal = collect($cleanOps)->contains(fn ($o) => $o['is_final']);
            if (! $hasFinal) {
                $cleanOps[count($cleanOps) - 1]['is_final'] = true;
            }
        }

        foreach ($cleanOps as $op) {
            DB::table('work_order_operations')->insert([
                'work_order_id'  => $woId,
                'seq_no'         => $op['seq_no'],
                'operation_name' => $op['operation_name'],
                'work_center_id' => $op['work_center_id'],
                'qty_planned'    => $qtyPlanned,
                'qty_received'   => $op['seq_no'] === 1 ? $qtyPlanned : 0,
                'qty_good'       => 0,
                'qty_scrap'      => 0,
                'is_final'       => $op['is_final'] ? 1 : 0,
                'status'         => 'PENDING',
                'created_at'     => $now,
                'updated_at'     => $now,
            ]);
        }
    }

    public function issueMaterialForWo(
        int $workOrderId,
        int $reservationId,
        float $issueQty,
        ?Employee $actor = null
    ): void {
        if ($issueQty <= 0) {
            throw new RuntimeException('Qty material issue harus lebih dari 0.');
        }

        DB::transaction(function () use ($workOrderId, $reservationId, $issueQty, $actor) {
            $wo = DB::table('work_orders')->where('id', $workOrderId)->lockForUpdate()->first();
            if (! $wo) {
                throw new RuntimeException('Work Order tidak ditemukan.');
            }
            if (strtoupper((string) $wo->status) === 'COMPLETED') {
                throw new RuntimeException('Work Order sudah COMPLETED.');
            }

            $res = StockReservation::query()->whereKey($reservationId)->lockForUpdate()->firstOrFail();
            if ((int) $res->sales_order_id !== (int) $wo->sales_order_id) {
                throw new RuntimeException('Reservasi tidak sesuai dengan Sales Order pada Work Order ini.');
            }

            $reservedQty = (float) $res->qty_reserved;
            if ($issueQty > $reservedQty + 0.0001) {
                throw new RuntimeException("Qty issue ({$issueQty}) melebihi sisa reservasi ({$reservedQty}).");
            }

            $stock = WarehouseStock::query()->whereKey($res->warehouse_stock_id)->lockForUpdate()->firstOrFail();
            $beforeOnHand = (float) $stock->qty_on_hand;
            $afterOnHand = max(0.0, $beforeOnHand - $issueQty);

            $stock->update([
                'qty_on_hand'      => $afterOnHand,
                'qty_reserved'     => max(0.0, (float) $stock->qty_reserved - $issueQty),
                'last_movement_at' => now(),
            ]);

            $remaining = max(0.0, $reservedQty - $issueQty);
            $isConsumed = $remaining <= 0.0001;

            $res->update([
                'qty_reserved' => $remaining,
                'status'       => $isConsumed ? 'CONSUMED' : StockReservation::STATUS_RESERVED,
            ]);

            if (Schema::hasTable('work_order_materials')) {
                $mat = DB::table('work_order_materials')
                    ->where('work_order_id', $workOrderId)
                    ->where('stock_reservation_id', $reservationId)
                    ->first();

                if ($mat) {
                    $newIssued = (float) $mat->qty_issued + $issueQty;
                    DB::table('work_order_materials')
                        ->where('id', $mat->id)
                        ->update([
                            'qty_issued' => $newIssued,
                            'status'     => $newIssued >= (float) $mat->qty_required - 0.0001 ? 'CONSUMED' : 'PARTIAL',
                            'updated_at' => now(),
                        ]);
                } else {
                    DB::table('work_order_materials')->insert([
                        'work_order_id'        => $workOrderId,
                        'stock_reservation_id' => $res->id,
                        'warehouse_stock_id'   => $stock->id,
                        'item_id'              => $res->item_id ?? $stock->item_id,
                        'bc_doc_type'          => $stock->bc_doc_type,
                        'qty_required'         => $issueQty,
                        'qty_issued'           => $issueQty,
                        'status'               => 'CONSUMED',
                        'created_at'           => now(),
                        'updated_at'           => now(),
                    ]);
                }
            }

            if (Schema::hasTable('warehouse_stock_movements')) {
                WarehouseStockMovement::create([
                    'warehouse_stock_id'     => $stock->id,
                    'warehouse_id'           => $stock->warehouse_id,
                    'item_id'                => $stock->item_id,
                    'bc_doc_type'            => $stock->bc_doc_type,
                    'movement_type'          => 'ISSUE_WO',
                    'qty_before'             => $beforeOnHand,
                    'qty_delta'              => -1 * $issueQty,
                    'qty_after'              => $afterOnHand,
                    'reference_code'         => $wo->wo_number,
                    'reason'                 => "Konsumsi reservasi untuk {$wo->wo_number}",
                    'created_by_employee_id' => $actor?->id,
                ]);
            }

            DB::table('work_orders')
                ->where('id', $workOrderId)
                ->update([
                    'status'                 => strtoupper((string) $wo->status) === 'SCHEDULED' ? 'IN_PROGRESS' : $wo->status,
                    'started_at'             => $wo->started_at ?: now(),
                    'updated_by_employee_id' => $actor?->id,
                    'updated_at'             => now(),
                ]);
        });
    }

    public function recordWip(
        int $workOrderId,
        int $workCenterId,
        float $qtyIn,
        float $qtyGood,
        float $qtyScrap = 0,
        ?string $notes = null,
        ?Employee $actor = null,
        ?int $operationId = null
    ): void {
        if ($qtyIn < 0 || $qtyGood < 0 || $qtyScrap < 0) {
            throw new RuntimeException('Qty WIP tidak boleh negatif.');
        }
        if ($qtyGood + $qtyScrap <= 0) {
            throw new RuntimeException('Isi minimal qty good atau qty scrap.');
        }

        $woNumber = '';
        $nowCompleted = false;

        DB::transaction(function () use ($workOrderId, $workCenterId, $qtyIn, $qtyGood, $qtyScrap, $notes, $actor, $operationId, &$woNumber, &$nowCompleted) {
            $wo = DB::table('work_orders')->where('id', $workOrderId)->lockForUpdate()->first();
            if (! $wo) {
                throw new RuntimeException('Work Order tidak ditemukan.');
            }
            $woNumber = (string) $wo->wo_number;
            $now = now();

            $op = null;
            if (Schema::hasTable('work_order_operations')) {
                $op = $operationId
                    ? DB::table('work_order_operations')->where('id', $operationId)->where('work_order_id', $workOrderId)->lockForUpdate()->first()
                    : DB::table('work_order_operations')->where('work_order_id', $workOrderId)->where('work_center_id', $workCenterId)->orderBy('seq_no')->lockForUpdate()->first();
            }

            DB::table('work_order_wip_logs')->insert([
                'work_order_id'           => $workOrderId,
                'work_order_operation_id' => $op?->id,
                'work_center_id'          => $workCenterId,
                'qty_in'                  => $qtyIn,
                'qty_good'                => $qtyGood,
                'qty_scrap'               => $qtyScrap,
                'notes'                   => $notes ? trim($notes) : null,
                'recorded_by_employee_id' => $actor?->id,
                'recorded_at'             => $now,
                'created_at'              => $now,
                'updated_at'              => $now,
            ]);

            $countsTowardWoFinal = true;

            if ($op) {
                $newOpGood = (float) $op->qty_good + $qtyGood;
                $newOpScrap = (float) $op->qty_scrap + $qtyScrap;
                $opDone = $newOpGood >= (float) $op->qty_planned - 0.0001;

                DB::table('work_order_operations')
                    ->where('id', $op->id)
                    ->update([
                        'qty_good'   => $newOpGood,
                        'qty_scrap'  => $newOpScrap,
                        'status'     => $opDone ? 'COMPLETED' : 'IN_PROGRESS',
                        'updated_at' => $now,
                    ]);

                // Transfer qty_good ke operasi berikutnya
                $nextOp = DB::table('work_order_operations')
                    ->where('work_order_id', $workOrderId)
                    ->where('seq_no', '>', (int) $op->seq_no)
                    ->orderBy('seq_no')
                    ->lockForUpdate()
                    ->first();

                if ($nextOp) {
                    DB::table('work_order_operations')
                        ->where('id', $nextOp->id)
                        ->update([
                            'qty_received' => (float) $nextOp->qty_received + $qtyGood,
                            'status'       => 'IN_PROGRESS',
                            'updated_at'   => $now,
                        ]);
                }

                $countsTowardWoFinal = (bool) $op->is_final;
            }

            $newCompleted = $countsTowardWoFinal
                ? (float) $wo->qty_completed + $qtyGood
                : (float) $wo->qty_completed;
            $newScrap = (float) $wo->qty_scrap + $qtyScrap;
            $isDone = $countsTowardWoFinal && ($newCompleted >= (float) $wo->qty_planned - 0.0001);
            $nowCompleted = $isDone;

            DB::table('work_orders')
                ->where('id', $workOrderId)
                ->update([
                    'qty_completed'          => $newCompleted,
                    'qty_scrap'              => $newScrap,
                    'status'                 => $isDone ? 'COMPLETED' : 'IN_PROGRESS',
                    'started_at'             => $wo->started_at ?: $now,
                    'completed_at'           => $isDone ? $now : $wo->completed_at,
                    'updated_by_employee_id' => $actor?->id,
                    'updated_at'             => $now,
                ]);
        });

        if ($nowCompleted) {
            $this->alerts->notifyPermissionHolders(
                permissionCodes: ['menu.ppic.view', 'ppic.stock_check.view', 'menu.qc.view', 'qc.view'],
                module: 'PRODUCTION',
                eventType: 'WO_COMPLETED',
                title: "WO Selesai: {$woNumber}",
                message: "Target output final {$woNumber} tercapai (COMPLETED). Siap proses QC & FG Putaway.",
                severity: 'success',
                actionUrl: route('ppic.work-orders.index', ['wo_id' => $workOrderId]),
                dedupePrefix: "wo_done:{$workOrderId}"
            );
        }
    }
}