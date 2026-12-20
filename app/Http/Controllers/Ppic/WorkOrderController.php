<?php

namespace App\Http\Controllers\Ppic;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\SalesOrder;
use App\Models\StockReservation;
use App\Services\Production\WorkOrderWorkflowService;
use App\Support\PermissionGate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class WorkOrderController extends Controller
{
    private function currentEmployee(): ?Employee
    {
        $user = auth()->user();
        if (! $user) {
            return null;
        }

        return $user instanceof Employee ? $user : ($user->employee ?? null);
    }

    private function canWo(string $action): bool
    {
        $emp = $this->currentEmployee();
        if (! $emp) {
            return false;
        }
        if (method_exists($emp, 'hasRole') && $emp->hasRole('SUPER_ADMIN')) {
            return true;
        }
        if (PermissionGate::allows('ppic', $action)) {
            return true;
        }

        $codes = match ($action) {
            'view'  => ['menu.ppic.view', 'ppic.stock_check.view', 'ppic.work_orders.view', 'ppic.view'],
            'write' => ['ppic.stock_check.run', 'ppic.stock_reserve', 'ppic.work_orders.manage', 'ppic.update'],
            default => ["ppic.{$action}"],
        };

        if (method_exists($emp, 'hasPermission')) {
            foreach ($codes as $code) {
                if ($emp->hasPermission($code)) {
                    return true;
                }
            }
        }

        $emp->loadMissing('jobLevel.roles.permissions');
        $roleCodes = collect($emp->jobLevel?->roles ?? [])
            ->flatMap(fn ($r) => $r->permissions ?? collect())
            ->map(fn ($p) => strtolower((string) ($p->code ?? '')))
            ->filter();

        return $roleCodes->intersect(array_map('strtolower', $codes))->isNotEmpty();
    }

    public function index(Request $request): View
    {
        abort_unless($this->canWo('view'), 403, 'Anda tidak memiliki hak akses Work Order & WIP.');

        $statusFilter = strtoupper((string) $request->input('status', 'ALL'));
        $search = trim((string) $request->input('q', ''));
        $selectedWoId = (int) $request->input('wo_id', 0);

        $reservedOrders = SalesOrder::query()
            ->with(['customer', 'items.item'])
            ->where('status', 'RESERVED')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $workOrders = DB::table('work_orders as wo')
            ->leftJoin('sales_orders as so', 'so.id', '=', 'wo.sales_order_id')
            ->leftJoin('items as it', 'it.id', '=', 'wo.item_id')
            ->leftJoin('work_centers as wc', 'wc.id', '=', 'wo.work_center_id')
            ->select([
                'wo.*',
                'so.so_number',
                'so.revision_no',
                'it.sku as item_sku',
                'it.name as item_name',
                'wc.code as line_code',
                'wc.name as line_name',
            ])
            ->when($statusFilter !== 'ALL' && $statusFilter !== '', fn ($q) => $q->where('wo.status', $statusFilter))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('wo.wo_number', 'like', "%{$search}%")
                        ->orWhere('so.so_number', 'like', "%{$search}%")
                        ->orWhere('it.sku', 'like', "%{$search}%");
                });
            })
            ->orderByDesc('wo.id')
            ->paginate(12)
            ->withQueryString();

        $selectedWo = $selectedWoId > 0
            ? collect($workOrders->items())->firstWhere('id', $selectedWoId) ?? DB::table('work_orders')->where('id', $selectedWoId)->first()
            : collect($workOrders->items())->first();

        $operations = collect();
        $reservations = collect();
        $wipLogs = collect();

        if ($selectedWo && Schema::hasTable('work_order_operations')) {
            $operations = DB::table('work_order_operations as o')
                ->leftJoin('work_centers as wc', 'wc.id', '=', 'o.work_center_id')
                ->where('o.work_order_id', $selectedWo->id)
                ->select([
                    'o.*',
                    DB::raw("COALESCE(wc.code, CONCAT('WC-', o.work_center_id)) as wc_code"),
                    DB::raw("COALESCE(wc.name, 'Work Center') as wc_name"),
                ])
                ->orderBy('o.seq_no')
                ->get();
        }

        if ($selectedWo && Schema::hasTable('stock_reservations')) {
            $reservations = StockReservation::query()
                ->with(['warehouseStock.warehouse', 'warehouseStock.item'])
                ->where('sales_order_id', $selectedWo->sales_order_id)
                ->orderByDesc('id')
                ->get();
        }

        if ($selectedWo && Schema::hasTable('work_order_wip_logs')) {
            $wipLogs = DB::table('work_order_wip_logs as w')
                ->leftJoin('work_order_operations as o', 'o.id', '=', 'w.work_order_operation_id')
                ->leftJoin('work_centers as wc', 'wc.id', '=', 'w.work_center_id')
                ->leftJoin('employees as e', 'e.id', '=', 'w.recorded_by_employee_id')
                ->where('w.work_order_id', $selectedWo->id)
                ->select([
                    'w.*',
                    'o.operation_name',
                    'o.seq_no',
                    DB::raw("COALESCE(wc.code, CONCAT('WC-', w.work_center_id)) as wc_code"),
                    DB::raw("COALESCE(wc.name, 'Work Center') as wc_name"),
                    'e.name as recorder_name',
                ])
                ->orderByDesc('w.id')
                ->limit(25)
                ->get();
        }

        $workCenters = Schema::hasTable('work_centers')
            ? DB::table('work_centers')->orderBy('code')->get(['id', 'code', 'name'])
            : collect();

        $stats = [
            'reserved_so' => SalesOrder::where('status', 'RESERVED')->count(),
            'scheduled'   => DB::table('work_orders')->where('status', 'SCHEDULED')->count(),
            'in_progress' => DB::table('work_orders')->where('status', 'IN_PROGRESS')->count(),
            'completed'   => DB::table('work_orders')->where('status', 'COMPLETED')->count(),
        ];

        $canWrite = $this->canWo('write');

        return view('pages.ppic.work-orders.index', compact(
            'reservedOrders',
            'workOrders',
            'selectedWo',
            'operations',
            'reservations',
            'wipLogs',
            'workCenters',
            'stats',
            'statusFilter',
            'search',
            'canWrite'
        ));
    }

    public function schedule(Request $request, WorkOrderWorkflowService $service): RedirectResponse
    {
        abort_unless($this->canWo('write'), 403);

        $data = $request->validate([
            'sales_order_id'               => ['required', 'exists:sales_orders,id'],
            'sales_order_item_id'          => ['nullable', 'integer'],
            'planned_start_at'             => ['nullable', 'date'],
            'planned_end_at'               => ['nullable', 'date', 'after_or_equal:planned_start_at'],
            'notes'                        => ['nullable', 'string', 'max:500'],
            'splits'                       => ['nullable', 'array'],
            'splits.*.work_center_id'      => ['nullable', 'integer'],
            'splits.*.qty'                 => ['nullable', 'numeric', 'min:0'],
            'operations'                   => ['nullable', 'array'],
            'operations.*.operation_name'  => ['nullable', 'string', 'max:80'],
            'operations.*.work_center_id' => ['nullable', 'integer'],
            'operations.*.is_final'        => ['nullable'],
        ]);

        $so = SalesOrder::findOrFail((int) $data['sales_order_id']);
        $created = $service->scheduleFromReservedSo(
            salesOrder: $so,
            actor: $this->currentEmployee(),
            plannedStart: $data['planned_start_at'] ?? null,
            plannedEnd: $data['planned_end_at'] ?? null,
            notes: $data['notes'] ?? null,
            splits: $data['splits'] ?? [],
            operations: $data['operations'] ?? [],
            targetSalesOrderItemId: ! empty($data['sales_order_item_id']) ? (int) $data['sales_order_item_id'] : null
        );

        return redirect()
            ->route('ppic.work-orders.index', ['wo_id' => $created[0]['id'] ?? null])
            ->with('toast', [
                'title'    => 'Jadwal WO Dibuat',
                'message'  => count($created) . " Work Order dijadwalkan dari {$so->so_number}.",
                'severity' => 'success',
            ]);
    }

    public function issueMaterial(Request $request, int $workOrderId, WorkOrderWorkflowService $service): RedirectResponse
    {
        abort_unless($this->canWo('write'), 403);

        $data = $request->validate([
            'reservation_id' => ['required', 'integer', 'exists:stock_reservations,id'],
            'issue_qty'      => ['required', 'numeric', 'gt:0'],
        ]);

        $service->issueMaterialForWo(
            $workOrderId,
            (int) $data['reservation_id'],
            (float) $data['issue_qty'],
            $this->currentEmployee()
        );

        return redirect()
            ->route('ppic.work-orders.index', ['wo_id' => $workOrderId])
            ->with('toast', [
                'title'    => 'Material Issue Berhasil',
                'message'  => 'Reservasi dikonsumsi & mutasi ISSUE_WO tercatat.',
                'severity' => 'success',
            ]);
    }

    public function recordWip(Request $request, int $workOrderId, WorkOrderWorkflowService $service): RedirectResponse
    {
        abort_unless($this->canWo('write'), 403);

        $data = $request->validate([
            'operation_id'   => ['nullable', 'integer', 'exists:work_order_operations,id'],
            'work_center_id' => ['required', 'integer', 'exists:work_centers,id'],
            'shift'          => ['nullable', 'string', Rule::in(['SHIFT_1', 'SHIFT_2', 'SHIFT_3'])],
            'qty_in'         => ['required', 'numeric', 'min:0'],
            'qty_good'       => ['required', 'numeric', 'min:0'],
            'qty_scrap'      => ['nullable', 'numeric', 'min:0'],
            'notes'          => ['nullable', 'string', 'max:500'],
        ]);

        $shift = $data['shift'] ?? null;
        $notes = trim((string) ($data['notes'] ?? ''));
        $hasShiftCol = Schema::hasTable('work_order_wip_logs') && Schema::hasColumn('work_order_wip_logs', 'shift');

        if ($shift && ! $hasShiftCol) {
            $notes = $notes !== '' ? "[{$shift}] {$notes}" : "[{$shift}]";
        }

        $service->recordWip(
            workOrderId: $workOrderId,
            workCenterId: (int) $data['work_center_id'],
            qtyIn: (float) $data['qty_in'],
            qtyGood: (float) $data['qty_good'],
            qtyScrap: (float) ($data['qty_scrap'] ?? 0),
            notes: $notes !== '' ? $notes : null,
            actor: $this->currentEmployee(),
            operationId: ! empty($data['operation_id']) ? (int) $data['operation_id'] : null
        );

        if ($shift && $hasShiftCol) {
            DB::table('work_order_wip_logs')
                ->where('work_order_id', $workOrderId)
                ->orderByDesc('id')
                ->limit(1)
                ->update(['shift' => $shift]);
        }

        return redirect()
            ->route('ppic.work-orders.index', ['wo_id' => $workOrderId])
            ->with('toast', [
                'title'    => 'WIP Tercatat',
                'message'  => 'Output & routing per work center berhasil diperbarui.',
                'severity' => 'info',
            ]);
    }
}