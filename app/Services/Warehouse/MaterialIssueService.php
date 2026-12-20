<?php

namespace App\Services\Warehouse;

use App\Models\Employee;
use App\Models\StockReservation;
use App\Services\Alerts\UserAlertService;
use App\Services\Production\WorkOrderWorkflowService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MaterialIssueService
{
    public function __construct(
        private readonly WorkOrderWorkflowService $workOrderService,
        private readonly UserAlertService $alerts,
    ) {}

    public function issueOrRequest(
        int $workOrderId,
        int $reservationId,
        float $issueQty,
        string $reason,
        ?Employee $actor
    ): array {
        $wo = DB::table('work_orders')->where('id', $workOrderId)->first();
        if (! $wo) {
            throw ValidationException::withMessages(['work_order_id' => 'Work Order tidak ditemukan.']);
        }

        $res = StockReservation::query()
            ->with(['warehouseStock.item', 'warehouseStock.warehouse'])
            ->findOrFail($reservationId);

        if ((int) $res->sales_order_id !== (int) $wo->sales_order_id) {
            throw ValidationException::withMessages(['reservation_id' => 'Reservasi tidak sesuai dengan Sales Order WO.']);
        }

        $reservedQty = (float) $res->qty_reserved;

        // Kasus normal: sesuai sisa reservasi -> langsung eksekusi
        if ($issueQty <= $reservedQty + 0.00001) {
            $this->workOrderService->issueMaterialForWo(
                workOrderId: $workOrderId,
                reservationId: $reservationId,
                issueQty: $issueQty,
                actor: $actor
            );

            $currentStatus = strtoupper((string) ($res->fresh()?->status ?? $res->status ?? ''));

            $this->notifyWarehouseManagers(
                workOrder: $wo,
                res: $res,
                issueQty: $issueQty,
                isConsumed: $currentStatus === 'CONSUMED'
            );

            return ['mode' => 'EXECUTED'];
        }

        // Kasus pengecualian: over-issue -> ajukan ke Manager Gudang
        $excessQty = round($issueQty - $reservedQty, 4);
        $reqNo = 'WIR-' . now()->format('YmdHis') . '-' . random_int(100, 999);

        $reqId = DB::table('warehouse_issue_requests')->insertGetId([
            'request_no'                 => $reqNo,
            'work_order_id'              => $workOrderId,
            'reservation_id'             => $reservationId,
            'requested_qty'              => $issueQty,
            'reserved_qty_snapshot'      => $reservedQty,
            'excess_qty'                 => $excessQty,
            'reason'                     => $reason !== '' ? $reason : 'Over-issue melebihi sisa reservasi WO',
            'status'                     => 'PENDING',
            'requested_by_employee_id' => $actor?->id ?? 0,
            'created_at'                 => now(),
            'updated_at'                 => now(),
        ]);

        $sku = $res->warehouseStock?->item?->sku ?? ('Res #' . $reservationId);

        $this->alerts->notifyPermissionHolders(
            permissionCodes: ['warehouse.material_issue.approve'],
            module: 'WAREHOUSE',
            eventType: 'WAREHOUSE_EXCESS_APPROVAL',
            title: "Approval Over-Issue {$reqNo} ({$wo->wo_number})",
            message: "Diminta {$issueQty} {$sku} (sisa reservasi {$reservedQty}, selisih +{$excessQty}). Alasan: {$reason}",
            severity: 'warning',
            actionUrl: route('warehouse.material-issue.index', ['wo_id' => $workOrderId, 'tab' => 'approvals']),
            dedupePrefix: "wir_req:{$reqId}",
            meta: [
                'request_id'     => $reqId,
                'request_no'     => $reqNo,
                'work_order_id'  => $workOrderId,
                'reservation_id' => $reservationId,
                'requested_qty'  => $issueQty,
                'excess_qty'     => $excessQty,
            ]
        );

        return ['mode' => 'PENDING_APPROVAL', 'request_no' => $reqNo];
    }

    public function approveRequest(int $requestId, ?string $notes, ?Employee $approver): void
    {
        $req = DB::table('warehouse_issue_requests')->where('id', $requestId)->first();
        if (! $req || $req->status !== 'PENDING') {
            throw ValidationException::withMessages(['request_id' => 'Pengajuan tidak ditemukan atau sudah diproses.']);
        }

        // Top-up reservasi sementara di dalam transaksi sebelum issue, lalu eksekusi ISSUE_WO
        DB::transaction(function () use ($req, $approver, $notes) {
            $res = StockReservation::query()->lockForUpdate()->findOrFail($req->reservation_id);
            $stock = DB::table('warehouse_stocks')->where('id', $res->warehouse_stock_id)->lockForUpdate()->first();

            if (! $stock) {
                throw ValidationException::withMessages(['stock' => 'Stok gudang tidak ditemukan.']);
            }

            $avail = (float) $stock->qty_on_hand - (float) $stock->qty_reserved;
            $neededExcess = max(0.0, (float) $req->requested_qty - (float) $res->qty_reserved);

            if ($avail + 0.00001 < $neededExcess) {
                throw ValidationException::withMessages(['stock' => 'Stok on-hand bebas tidak mencukupi untuk menyetujui over-issue.']);
            }

            if ($neededExcess > 0) {
                DB::table('warehouse_stocks')
                    ->where('id', $stock->id)
                    ->update([
                        'qty_reserved' => round((float) $stock->qty_reserved + $neededExcess, 4),
                        'updated_at'   => now(),
                    ]);

                $res->qty_reserved = round((float) $res->qty_reserved + $neededExcess, 4);
                $res->status = 'RESERVED';
                $res->save();
            }

            DB::table('warehouse_issue_requests')
                ->where('id', $req->id)
                ->update([
                    'status'                  => 'APPROVED',
                    'approved_by_employee_id' => $approver?->id,
                    'approved_at'             => now(),
                    'approval_notes'          => $notes,
                    'updated_at'              => now(),
                ]);
        });

        $this->workOrderService->issueMaterialForWo(
            workOrderId: (int) $req->work_order_id,
            reservationId: (int) $req->reservation_id,
            issueQty: (float) $req->requested_qty,
            actor: $approver
        );

        DB::table('warehouse_issue_requests')
            ->where('id', $req->id)
            ->update(['status' => 'EXECUTED', 'updated_at' => now()]);

        $this->alerts->notifyEmployees(
            employeeIds: [(int) $req->requested_by_employee_id],
            module: 'WAREHOUSE',
            eventType: 'WAREHOUSE_EXCESS_APPROVED',
            title: "Over-Issue Disetujui: {$req->request_no}",
            message: "Pengajuan {$req->requested_qty} telah disetujui dan dieksekusi ke mutasi ISSUE_WO.",
            severity: 'success',
            actionUrl: route('warehouse.material-issue.index', ['wo_id' => $req->work_order_id]),
            dedupePrefix: "wir_app:{$req->id}"
        );
    }

    public function rejectRequest(int $requestId, ?string $notes, ?Employee $approver): void
    {
        $req = DB::table('warehouse_issue_requests')->where('id', $requestId)->first();
        if (! $req || $req->status !== 'PENDING') {
            throw ValidationException::withMessages(['request_id' => 'Pengajuan tidak ditemukan atau sudah diproses.']);
        }

        DB::table('warehouse_issue_requests')
            ->where('id', $requestId)
            ->update([
                'status'                  => 'REJECTED',
                'approved_by_employee_id' => $approver?->id,
                'approved_at'             => now(),
                'approval_notes'          => $notes ?: 'Ditolak oleh Manager Gudang',
                'updated_at'              => now(),
            ]);

        $this->alerts->notifyEmployees(
            employeeIds: [(int) $req->requested_by_employee_id],
            module: 'WAREHOUSE',
            eventType: 'WAREHOUSE_EXCESS_REJECTED',
            title: "Over-Issue Ditolak: {$req->request_no}",
            message: 'Catatan Manager Gudang: ' . ($notes ?: 'Ditolak.'),
            severity: 'danger',
            actionUrl: route('warehouse.material-issue.index', ['wo_id' => $req->work_order_id, 'tab' => 'approvals']),
            dedupePrefix: "wir_rej:{$requestId}"
        );
    }

    private function notifyWarehouseManagers(object $workOrder, StockReservation $res, float $issueQty, bool $isConsumed): void
    {
        $sku = $res->warehouseStock?->item?->sku ?? ('Res #' . $res->id);

        $this->alerts->notifyPermissionHolders(
            permissionCodes: ['warehouse.material_issue.approve'],
            module: 'WAREHOUSE',
            eventType: $isConsumed ? 'MATERIAL_CONSUMED' : 'MATERIAL_ISSUED',
            title: "Audit Issue Gudang: {$workOrder->wo_number}",
            message: "Direct issue {$issueQty} {$sku} dieksekusi (status reservasi: " . ($isConsumed ? 'CONSUMED' : 'RESERVED') . ').',
            severity: 'info',
            actionUrl: route('warehouse.material-issue.index', ['wo_id' => $workOrder->id]),
            dedupePrefix: "mgr_audit:{$workOrder->id}:{$res->id}:" . now()->format('YmdHi')
        );
    }
}