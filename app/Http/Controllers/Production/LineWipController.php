<?php

namespace App\Http\Controllers\Production;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\StockReservation;
use App\Services\Alerts\UserAlertService;
use App\Services\Production\WorkOrderWorkflowService;
use App\Support\PermissionGate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class LineWipController extends Controller
{
    public function __construct(
        private readonly WorkOrderWorkflowService $workOrderService,
        private readonly UserAlertService $alerts,
    ) {}

    private function currentEmployee(): ?Employee
    {
        $user = auth()->user();
        if (! $user) {
            return null;
        }

        return $user instanceof Employee ? $user : ($user->employee ?? null);
    }

    private function isSuperAdmin(?Employee $emp): bool
    {
        if (! $emp) {
            return false;
        }
        if (method_exists($emp, 'hasRole') && $emp->hasRole('SUPER_ADMIN')) {
            return true;
        }
        $emp->loadMissing('jobLevel.roles');

        return collect($emp->jobLevel?->roles ?? [])
            ->contains(fn ($r) => strtoupper((string) ($r->code ?? '')) === 'SUPER_ADMIN');
    }

    private function canAccess(string $action): bool
    {
        $emp = $this->currentEmployee();
        if (! $emp) {
            return false;
        }
        if ($this->isSuperAdmin($emp)) {
            return true;
        }
        if (PermissionGate::allows('production_wip', $action)) {
            return true;
        }

        $codes = match ($action) {
            'view'   => ['menu.production_wip.view', 'production.wip.view', 'ppic.work_orders.view'],
            'record' => ['production.wip.record', 'ppic.work_orders.manage'],
            default  => ["production.wip.{$action}"],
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

    /**
     * @return array<int, int>|null null = semua line (unrestricted)
     */
    private function allowedWorkCenterIds(?Employee $emp): ?array
    {
        if ($this->isSuperAdmin($emp)) {
            return null;
        }
        if (! $emp) {
            return [];
        }

        $emp->loadMissing('jobLevel.roles');
        $roleIds = collect($emp->jobLevel?->roles ?? [])
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();

        if ($roleIds->isNotEmpty() && Schema::hasTable('role_work_centers')) {
            $ids = DB::table('role_work_centers')
                ->whereIn('role_id', $roleIds)
                ->pluck('work_center_id')
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->all();

            if (! empty($ids)) {
                return $ids;
            }
        }

        // Jika belum ada mapping khusus di role_work_centers, cek apakah role PPIC/manajemen
        $roleCodes = collect($emp->jobLevel?->roles ?? [])
            ->map(fn ($r) => strtoupper((string) ($r->code ?? '')));

        if ($roleCodes->intersect(['PPIC_MANAGER', 'PROD_MANAGER', 'PLANT_MANAGER'])->isNotEmpty()) {
            return null;
        }

        return [];
    }

    public function index(Request $request): View
    {
        abort_unless($this->canAccess('view'), 403, 'Anda tidak memiliki akses ke WIP per Line.');

        $emp = $this->currentEmployee();
        $allowedWcIds = $this->allowedWorkCenterIds($emp);

        $lines = Schema::hasTable('work_centers')
            ? DB::table('work_centers')
                ->when(is_array($allowedWcIds), fn ($q) => $q->whereIn('id', $allowedWcIds ?: [0]))
                ->orderBy('code')
                ->get(['id', 'code', 'name'])
            : collect();

        $selectedLineId = (int) $request->input('line_id', $lines->first()?->id ?? 0);
        if (is_array($allowedWcIds) && $selectedLineId > 0 && ! in_array($selectedLineId, $allowedWcIds, true)) {
            $selectedLineId = (int) ($lines->first()?->id ?? 0);
        }

        $shiftFilter = strtoupper((string) $request->input('shift', 'ALL'));
        $search = trim((string) $request->input('q', ''));
        $selectedWoId = (int) $request->input('wo_id', 0);

        $workOrdersQuery = DB::table('work_orders as wo')
            ->leftJoin('sales_orders as so', 'so.id', '=', 'wo.sales_order_id')
            ->leftJoin('items as it', 'it.id', '=', 'wo.item_id')
            ->leftJoin('work_centers as wc', 'wc.id', '=', 'wo.work_center_id')
            ->whereIn('wo.status', ['SCHEDULED', 'IN_PROGRESS'])
            ->select([
                'wo.*',
                'so.so_number',
                'it.sku as item_sku',
                'it.name as item_name',
                'wc.code as line_code',
                'wc.name as line_name',
            ]);

        if ($selectedLineId > 0) {
            $workOrdersQuery->where(function ($q) use ($selectedLineId) {
                $q->where('wo.work_center_id', $selectedLineId);
                if (Schema::hasTable('work_order_operations')) {
                    $q->orWhereExists(function ($sub) use ($selectedLineId) {
                        $sub->select(DB::raw(1))
                            ->from('work_order_operations as o')
                            ->whereColumn('o.work_order_id', 'wo.id')
                            ->where('o.work_center_id', $selectedLineId);
                    });
                }
            });
        } elseif (is_array($allowedWcIds)) {
            $workOrdersQuery->whereIn('wo.work_center_id', $allowedWcIds ?: [0]);
        }

        if ($search !== '') {
            $workOrdersQuery->where(function ($sub) use ($search) {
                $sub->where('wo.wo_number', 'like', "%{$search}%")
                    ->orWhere('so.so_number', 'like', "%{$search}%")
                    ->orWhere('it.sku', 'like', "%{$search}%");
            });
        }

        $workOrders = $workOrdersQuery->orderByDesc('wo.id')->paginate(15)->withQueryString();

        $selectedWo = $selectedWoId > 0
            ? collect($workOrders->items())->firstWhere('id', $selectedWoId) ?? DB::table('work_orders')->where('id', $selectedWoId)->first()
            : collect($workOrders->items())->first();

        $operations = collect();
        $reservations = collect();
        $wipLogs = collect();

        if ($selectedWo) {
            if (Schema::hasTable('work_order_operations')) {
                $operations = DB::table('work_order_operations as o')
                    ->leftJoin('work_centers as wc', 'wc.id', '=', 'o.work_center_id')
                    ->where('o.work_order_id', $selectedWo->id)
                    ->when($selectedLineId > 0, fn ($q) => $q->where('o.work_center_id', $selectedLineId))
                    ->select([
                        'o.*',
                        DB::raw("COALESCE(wc.code, CONCAT('WC-', o.work_center_id)) as wc_code"),
                        DB::raw("COALESCE(wc.name, 'Work Center') as wc_name"),
                    ])
                    ->orderBy('o.seq_no')
                    ->get();
            }

            if (Schema::hasTable('stock_reservations')) {
                $reservations = StockReservation::query()
                    ->with(['warehouseStock.warehouse', 'warehouseStock.item'])
                    ->where('sales_order_id', $selectedWo->sales_order_id)
                    ->orderByDesc('id')
                    ->get();
            }

            if (Schema::hasTable('work_order_wip_logs')) {
                $wipLogs = DB::table('work_order_wip_logs as w')
                    ->leftJoin('work_order_operations as o', 'o.id', '=', 'w.work_order_operation_id')
                    ->leftJoin('work_centers as wc', 'wc.id', '=', 'w.work_center_id')
                    ->where('w.work_order_id', $selectedWo->id)
                    ->when($selectedLineId > 0, fn ($q) => $q->where('w.work_center_id', $selectedLineId))
                    ->when(
                        in_array($shiftFilter, ['SHIFT_1', 'SHIFT_2', 'SHIFT_3'], true) && Schema::hasColumn('work_order_wip_logs', 'shift'),
                        fn ($q) => $q->where('w.shift', $shiftFilter)
                    )
                    ->select([
                        'w.*',
                        'o.operation_name',
                        'o.seq_no',
                        DB::raw("COALESCE(wc.code, CONCAT('WC-', w.work_center_id)) as wc_code"),
                    ])
                    ->orderByDesc('w.id')
                    ->limit(30)
                    ->get();
            }
        }

        $today = now()->toDateString();
        $todayStats = Schema::hasTable('work_order_wip_logs')
            ? DB::table('work_order_wip_logs')
                ->whereDate('recorded_at', $today)
                ->when($selectedLineId > 0, fn ($q) => $q->where('work_center_id', $selectedLineId))
                ->when(is_array($allowedWcIds) && $selectedLineId === 0, fn ($q) => $q->whereIn('work_center_id', $allowedWcIds ?: [0]))
                ->selectRaw('COALESCE(SUM(qty_good),0) as good_sum, COALESCE(SUM(qty_scrap),0) as scrap_sum, COUNT(*) as logs_count')
                ->first()
            : (object) ['good_sum' => 0, 'scrap_sum' => 0, 'logs_count' => 0];

        $canRecord = $this->canAccess('record');

        return view('pages.production.wip.index', compact(
            'lines',
            'selectedLineId',
            'allowedWcIds',
            'workOrders',
            'selectedWo',
            'operations',
            'reservations',
            'wipLogs',
            'todayStats',
            'shiftFilter',
            'search',
            'canRecord'
        ));
    }

    public function feed(Request $request): JsonResponse
    {
        abort_unless($this->canAccess('view'), 403);

        $emp = $this->currentEmployee();
        $allowedWcIds = $this->allowedWorkCenterIds($emp);

        $activeWoCount = DB::table('work_orders')
            ->whereIn('status', ['SCHEDULED', 'IN_PROGRESS'])
            ->when(is_array($allowedWcIds), fn ($q) => $q->whereIn('work_center_id', $allowedWcIds ?: [0]))
            ->count();

        return response()->json([
            'active_wo_count' => (int) $activeWoCount,
            'checked_at'      => now()->toIso8601String(),
        ]);
    }

    public function store(Request $request, int $workOrderId): RedirectResponse
    {
        abort_unless($this->canAccess('record'), 403, 'Anda tidak memiliki hak mencatat WIP.');

        $emp = $this->currentEmployee();
        $allowedWcIds = $this->allowedWorkCenterIds($emp);

        $data = $request->validate([
            'operation_id'   => ['nullable', 'integer', 'exists:work_order_operations,id'],
            'work_center_id' => ['required', 'integer', 'exists:work_centers,id'],
            'shift'          => ['nullable', 'string', Rule::in(['SHIFT_1', 'SHIFT_2', 'SHIFT_3'])],
            'qty_in'         => ['required', 'numeric', 'min:0'],
            'qty_good'       => ['required', 'numeric', 'min:0'],
            'qty_scrap'      => ['nullable', 'numeric', 'min:0'],
            'notes'          => ['nullable', 'string', 'max:500'],
        ]);

        $wcId = (int) $data['work_center_id'];
        if (is_array($allowedWcIds) && ! in_array($wcId, $allowedWcIds, true)) {
            abort(403, 'Anda tidak ditugaskan pada Work Center / Line ini.');
        }

        $shift = $data['shift'] ?? null;
        $notes = trim((string) ($data['notes'] ?? ''));
        $hasShiftCol = Schema::hasTable('work_order_wip_logs') && Schema::hasColumn('work_order_wip_logs', 'shift');

        if ($shift && ! $hasShiftCol) {
            $notes = $notes !== '' ? "[{$shift}] {$notes}" : "[{$shift}]";
        }

        $this->workOrderService->recordWip(
            workOrderId: $workOrderId,
            workCenterId: $wcId,
            qtyIn: (float) $data['qty_in'],
            qtyGood: (float) $data['qty_good'],
            qtyScrap: (float) ($data['qty_scrap'] ?? 0),
            notes: $notes !== '' ? $notes : null,
            actor: $emp,
            operationId: ! empty($data['operation_id']) ? (int) $data['operation_id'] : null
        );

        if ($shift && $hasShiftCol) {
            DB::table('work_order_wip_logs')
                ->where('work_order_id', $workOrderId)
                ->orderByDesc('id')
                ->limit(1)
                ->update(['shift' => $shift]);
        }

        $wo = DB::table('work_orders')->where('id', $workOrderId)->first();
        $scrapQty = (float) ($data['qty_scrap'] ?? 0);
        $goodQty = (float) $data['qty_good'];
        $woStatus = strtoupper((string) ($wo->status ?? ''));

        // Notifikasi dinamis ke PPIC/QC bila scrap tinggi atau WO selesai
        if ($wo && ($scrapQty >= max(5, $goodQty * 0.1) || $woStatus === 'COMPLETED')) {
            $isDone = $woStatus === 'COMPLETED';
            $shiftLabel = $shift ?: 'SHIFT';

            $this->alerts->notifyPermissionHolders(
                $isDone ? ['menu.ppic.view', 'menu.qc_parameters.view'] : ['menu.ppic.view'],
                'PRODUCTION',
                $isDone ? 'WO_COMPLETED_FOR_QC' : 'WIP_HIGH_SCRAP',
                $isDone
                    ? "WO Selesai (Siap QC): {$wo->wo_number}"
                    : "Alert Scrap Tinggi: {$wo->wo_number}",
                $isDone
                    ? "Output final tercapai pada line WC-{$wcId} ({$shiftLabel}). Siap diperiksa QC."
                    : "Scrap tercatat {$scrapQty} (Good {$goodQty}) pada WC-{$wcId} ({$shiftLabel}).",
                $isDone ? 'success' : 'warning',
                route('production.wip.index', ['line_id' => $wcId, 'wo_id' => $workOrderId]),
                "line_wip:{$workOrderId}:" . now()->format('YmdHi')
            );
        }

        return redirect()
            ->route('production.wip.index', ['line_id' => $wcId, 'wo_id' => $workOrderId])
            ->with('toast', [
                'title'    => 'WIP Line Tersimpan',
                'message'  => "Good {$goodQty} · Scrap {$scrapQty} berhasil dicatat.",
                'severity' => 'success',
            ]);
    }
}