<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\FgPutaway;
use App\Models\QcInspection;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Models\WarehouseStockMovement;
use App\Services\Alerts\UserAlertService;
use App\Support\PermissionGate;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class FgPutawayController extends Controller
{
    public function __construct(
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
        if (method_exists($emp, 'loadMissing')) {
            $emp->loadMissing('jobLevel.roles');
        }
        return collect($emp->jobLevel?->roles ?? [])
            ->contains(fn ($r) => strtoupper((string) ($r->code ?? '')) === 'SUPER_ADMIN');
    }

    private function hasPermissionCodes(?Employee $emp, array $codes): bool
    {
        if (! $emp) {
            return false;
        }
        if ($this->isSuperAdmin($emp)) {
            return true;
        }
        if (method_exists($emp, 'hasPermission')) {
            foreach ($codes as $code) {
                if ($emp->hasPermission($code)) {
                    return true;
                }
            }
        }
        if (method_exists($emp, 'loadMissing')) {
            $emp->loadMissing('jobLevel.roles.permissions');
        }
        $roleCodes = collect($emp->jobLevel?->roles ?? [])
            ->flatMap(fn ($r) => $r->permissions ?? collect())
            ->map(fn ($p) => strtolower((string) ($p->code ?? '')))
            ->filter();

        return $roleCodes->intersect(array_map('strtolower', $codes))->isNotEmpty();
    }

    private function canView(?Employee $emp): bool
    {
        return PermissionGate::allows('warehouse', 'view')
            || PermissionGate::allows('warehouse_stocks', 'view')
            || $this->hasPermissionCodes($emp, [
                'menu.fg_putaway.view',
                'fg_putaway.view',
                'fg_putaway.post',
                'warehouse.view',
                'menu.warehouse_stocks.view',
                'warehouse_stocks.view',
                'ppic.view',
                'qc.view',
            ]);
    }

    private function canPost(?Employee $emp): bool
    {
        return PermissionGate::allows('warehouse_stocks', 'adjust')
            || $this->hasPermissionCodes($emp, [
                'fg_putaway.post',
                'warehouse_stocks.adjust',
                'warehouses.update',
            ]);
    }

    /**
     * @return array<int, int>|null null = semua gudang
     */
    private function allowedWarehouseIds(?Employee $emp): ?array
    {
        if ($this->isSuperAdmin($emp)) {
            return null;
        }
        if (! $emp) {
            return [];
        }

        if (method_exists($emp, 'loadMissing')) {
            $emp->loadMissing('jobLevel.roles.permissions');
        }

        $permCodes = collect($emp->jobLevel?->roles ?? [])
            ->flatMap(fn ($r) => $r->permissions ?? collect())
            ->map(fn ($p) => strtolower((string) ($p->code ?? '')))
            ->filter();

        if ($permCodes->contains('warehouse.all') || $permCodes->contains('warehouse.stocks.all_warehouses')) {
            return null;
        }

        $roleIds = collect($emp->jobLevel?->roles ?? [])
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();

        if ($roleIds->isNotEmpty() && Schema::hasTable('role_warehouses')) {
            $roleWhIds = DB::table('role_warehouses')
                ->whereIn('role_id', $roleIds)
                ->pluck('warehouse_id')
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->all();

            if (! empty($roleWhIds)) {
                return $roleWhIds;
            }
        }

        if (Schema::hasTable('warehouse_admins')) {
            return DB::table('warehouse_admins')
                ->where('employee_id', $emp->id)
                ->pluck('warehouse_id')
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->all();
        }

        return [];
    }

    private function generatePutawayNumber(): string
    {
        $prefix = 'FGP-' . now()->format('Ymd') . '-';
        $last = FgPutaway::query()
            ->where('putaway_number', 'like', $prefix . '%')
            ->orderByDesc('id')
            ->value('putaway_number');

        $seq = 1;
        if ($last && preg_match('/(\d+)$/', $last, $m)) {
            $seq = ((int) $m[1]) + 1;
        }

        return $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }

    private function remainingQueueSql(): string
    {
        return '(CAST(qty_pass AS SIGNED) - CAST(COALESCE(qty_putaway, 0) AS SIGNED)) > 0';
    }

    public function index(Request $request): View
    {
        $emp = $this->currentEmployee();
        abort_unless($this->canView($emp), 403, 'Anda tidak memiliki akses ke menu FG Putaway.');

        $allowedWhIds = $this->allowedWarehouseIds($emp);
        $tab = strtolower(trim((string) $request->query('tab', 'queue')));
        $search = trim((string) $request->query('q', ''));

        $warehouses = Warehouse::query()
            ->where('is_active', true)
            ->when(is_array($allowedWhIds), fn ($q) => $q->whereIn('id', $allowedWhIds ?: [0]))
            ->orderByRaw("CASE WHEN UPPER(type) IN ('FG', 'FINISHED_GOOD', 'FINISHED_GOODS') THEN 0 ELSE 1 END")
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'type', 'bc_doc_type', 'is_bonded']);

        $queueRelations = ['salesOrder', 'workCenter', 'inspector'];
        if (class_exists(\App\Models\WorkOrder::class)) {
            $queueRelations[] = 'workOrder.item';
        }

        $queueQuery = QcInspection::query()
            ->with($queueRelations)
            ->whereIn('status', ['PASSED', 'PARTIAL'])
            ->whereRaw($this->remainingQueueSql())
            ->when($search !== '', function ($q) use ($search) {
                $q->where('inspection_number', 'like', "%{$search}%");
                if (class_exists(\App\Models\WorkOrder::class)) {
                    $q->orWhereHas('workOrder', fn ($wq) => $wq->where('wo_number', 'like', "%{$search}%"));
                }
            })
            ->latest('inspected_at')
            ->latest('id');

        $historyQuery = FgPutaway::query()
            ->with(['qcInspection', 'workOrder', 'salesOrder', 'item', 'warehouse', 'operator'])
            ->when(is_array($allowedWhIds), fn ($q) => $q->whereIn('warehouse_id', $allowedWhIds ?: [0]))
            ->when($search !== '', function ($q) use ($search) {
                $q->where('putaway_number', 'like', "%{$search}%")
                    ->orWhereHas('qcInspection', fn ($qc) => $qc->where('inspection_number', 'like', "%{$search}%"))
                    ->orWhereHas('item', fn ($it) => $it->where('sku', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%"));
            })
            ->latest('id');

        $queue = $queueQuery->paginate(15, ['*'], 'queue_page')->withQueryString();
        $history = $historyQuery->paginate(15, ['*'], 'history_page')->withQueryString();

        $summary = [
            'queue_batches' => QcInspection::query()
                ->whereIn('status', ['PASSED', 'PARTIAL'])
                ->whereRaw($this->remainingQueueSql())
                ->count(),
            'queue_qty' => (int) QcInspection::query()
                ->whereIn('status', ['PASSED', 'PARTIAL'])
                ->whereRaw($this->remainingQueueSql())
                ->selectRaw('COALESCE(SUM(GREATEST(CAST(qty_pass AS SIGNED) - CAST(COALESCE(qty_putaway, 0) AS SIGNED), 0)), 0) as total')
                ->value('total'),
            'posted_today' => FgPutaway::query()
                ->whereDate('putaway_at', today())
                ->count(),
            'posted_qty_today' => (float) FgPutaway::query()
                ->whereDate('putaway_at', today())
                ->sum('qty_putaway'),
        ];

        $incomingAlerts = collect();
        if ($emp && Schema::hasTable('user_alerts')) {
            $recipientCol = Schema::hasColumn('user_alerts', 'recipient_employee_id')
                ? 'recipient_employee_id'
                : (Schema::hasColumn('user_alerts', 'employee_id') ? 'employee_id' : null);

            if ($recipientCol) {
                $alertQuery = DB::table('user_alerts')
                    ->where($recipientCol, $emp->id)
                    ->where(function ($q) {
                        $q->where('module', 'QC')
                            ->orWhereIn('event_type', [
                                'QC_PASSED_READY_FG',
                                'QC_PARTIAL_RELEASE',
                                'FG_PUTAWAY_POSTED',
                            ]);
                    });

                if (Schema::hasColumn('user_alerts', 'read_at')) {
                    $alertQuery->whereNull('read_at');
                } elseif (Schema::hasColumn('user_alerts', 'is_read')) {
                    $alertQuery->where('is_read', 0);
                }

                $incomingAlerts = $alertQuery
                    ->orderByDesc('id')
                    ->limit(10)
                    ->get()
                    ->map(fn ($row) => [
                        'id'            => (int) $row->id,
                        'module'        => (string) ($row->module ?? 'QC'),
                        'event_type'    => (string) ($row->event_type ?? ''),
                        'title'         => (string) ($row->title ?? ''),
                        'message'       => (string) ($row->message ?? ''),
                        'severity'      => (string) ($row->severity ?? 'success'),
                        'action_url'    => $row->action_url ?? null,
                        'created_human' => ! empty($row->created_at) ? Carbon::parse($row->created_at)->diffForHumans() : '',
                    ])
                    ->values();
            }
        }

        $canPost = $this->canPost($emp) && ($allowedWhIds === null || count($allowedWhIds) > 0);
        $fgWarehouse = $warehouses->first(function ($w) {
            return in_array(strtoupper((string) ($w->type ?? '')), ['FG', 'FINISHED_GOOD', 'FINISHED_GOODS'], true);
        });
        $defaultWarehouseId = (int) ($fgWarehouse?->id ?? $warehouses->first()?->id ?? 0);

        return view('pages.warehouse.fg-putaway.index', compact(
            'queue',
            'history',
            'warehouses',
            'summary',
            'incomingAlerts',
            'tab',
            'search',
            'canPost',
            'allowedWhIds',
            'defaultWarehouseId'
        ));
    }

    public function feed(): JsonResponse
    {
        $emp = $this->currentEmployee();
        abort_unless($this->canView($emp), 403);

        $count = Schema::hasTable('qc_inspections')
            ? QcInspection::query()
                ->whereIn('status', ['PASSED', 'PARTIAL'])
                ->whereRaw($this->remainingQueueSql())
                ->count()
            : 0;

        return response()->json([
            'queue_count' => (int) $count,
            'checked_at'  => now()->toIso8601String(),
        ]);
    }

    public function store(Request $request, QcInspection $inspection): RedirectResponse
    {
        $emp = $this->currentEmployee();
        abort_unless($this->canPost($emp), 403, 'Anda tidak memiliki hak akses untuk posting FG Putaway.');

        $allowedWhIds = $this->allowedWarehouseIds($emp);

        $validated = $request->validate([
            'warehouse_id'  => ['required', 'exists:warehouses,id'],
            'bc_doc_type'   => ['required', Rule::in(array_keys(WarehouseStock::BC_TYPES))],
            'qty_putaway'   => ['required', 'numeric', 'min:0.0001'],
            'rack_location' => ['nullable', 'string', 'max:100'],
            'notes'         => ['nullable', 'string', 'max:1000'],
        ]);

        $whId = (int) $validated['warehouse_id'];
        if (is_array($allowedWhIds) && ! in_array($whId, $allowedWhIds, true)) {
            abort(403, 'Anda bukan admin yang ditugaskan untuk gudang ini.');
        }

        $putaway = DB::transaction(function () use ($inspection, $validated, $whId, $emp) {
            $lockedQc = QcInspection::query()
                ->with(['workOrder', 'salesOrder'])
                ->whereKey($inspection->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($lockedQc->status, ['PASSED', 'PARTIAL'], true)) {
                abort(422, 'Hanya batch QC berstatus PASSED atau PARTIAL yang dapat di-putaway.');
            }

            $qtyPass = (float) $lockedQc->qty_pass;
            $qtyAlreadyPutaway = (float) ($lockedQc->qty_putaway ?? 0);
            $qtyRemaining = max(0.0, $qtyPass - $qtyAlreadyPutaway);
            $inputQty = (float) $validated['qty_putaway'];

            if ($qtyRemaining <= 0) {
                abort(422, 'Batch QC ini sudah selesai di-putaway seluruhnya.');
            }

            if ($inputQty > $qtyRemaining) {
                abort(422, "Qty putaway ({$inputQty}) melebihi sisa siap putaway ({$qtyRemaining}).");
            }

            $itemId = (int) ($lockedQc->workOrder?->item_id ?? 0);
            if ($itemId <= 0) {
                abort(422, 'Item Finished Goods tidak ditemukan pada Work Order referensi.');
            }

            $putawayNumber = $this->generatePutawayNumber();

            $stock = WarehouseStock::query()
                ->where('warehouse_id', $whId)
                ->where('item_id', $itemId)
                ->where('bc_doc_type', $validated['bc_doc_type'])
                ->lockForUpdate()
                ->first();

            $qtyBefore = $stock ? (float) $stock->qty_on_hand : 0.0;
            $qtyAfter  = $qtyBefore + $inputQty;

            if (! $stock) {
                $stock = WarehouseStock::create([
                    'warehouse_id'     => $whId,
                    'item_id'          => $itemId,
                    'bc_doc_type'      => $validated['bc_doc_type'],
                    'qty_on_hand'      => $qtyAfter,
                    'qty_reserved'     => 0,
                    'min_stock'        => 0,
                    'rack_location'    => $validated['rack_location'] ?? null,
                    'last_movement_at' => now(),
                ]);
            } else {
                $stock->update([
                    'qty_on_hand'      => $qtyAfter,
                    'rack_location'    => $validated['rack_location'] ?: $stock->rack_location,
                    'last_movement_at' => now(),
                ]);
            }

            WarehouseStockMovement::create([
                'warehouse_stock_id'     => $stock->id,
                'warehouse_id'           => $whId,
                'item_id'                => $itemId,
                'bc_doc_type'            => $validated['bc_doc_type'],
                'movement_type'          => 'FG_PUTAWAY',
                'qty_before'             => $qtyBefore,
                'qty_delta'              => $inputQty,
                'qty_after'              => $qtyAfter,
                'reference_code'         => $putawayNumber,
                'reason'                 => trim("FG Putaway dari {$lockedQc->inspection_number}" . ($validated['notes'] ? " — {$validated['notes']}" : '')),
                'created_by_employee_id' => $emp?->id,
            ]);

            $fgPutaway = FgPutaway::create([
                'putaway_number'   => $putawayNumber,
                'qc_inspection_id' => $lockedQc->id,
                'work_order_id'    => $lockedQc->work_order_id,
                'sales_order_id'   => $lockedQc->sales_order_id,
                'item_id'          => $itemId,
                'warehouse_id'     => $whId,
                'bc_doc_type'      => $validated['bc_doc_type'],
                'rack_location'    => $validated['rack_location'] ?? null,
                'qty_putaway'      => $inputQty,
                'status'           => 'POSTED',
                'notes'            => $validated['notes'] ?? null,
                'putaway_by'       => $emp?->id,
                'putaway_at'       => now(),
            ]);

            $newQtyPutaway = $qtyAlreadyPutaway + $inputQty;
            $qcUpdate = ['qty_putaway' => $newQtyPutaway];
            if ($newQtyPutaway >= $qtyPass && Schema::hasColumn('qc_inspections', 'putaway_at')) {
                $qcUpdate['putaway_at'] = now();
            }

            DB::table('qc_inspections')
                ->where('id', $lockedQc->id)
                ->update($qcUpdate);

            return $fgPutaway;
        });

        $putaway->load(['qcInspection', 'workOrder', 'salesOrder', 'item', 'warehouse']);
        $woNumber = $putaway->workOrder?->wo_number ?? ('WO#' . $putaway->work_order_id);
        $soNumber = $putaway->salesOrder?->so_number ?? ($putaway->sales_order_id ? 'SO#' . $putaway->sales_order_id : '-');
        $whName = $putaway->warehouse?->name ?? ('WH#' . $putaway->warehouse_id);
        $url = route('warehouse.fg-putaway.index', ['tab' => 'history', 'highlight' => $putaway->id]);

        $this->alerts->notifyPermissionHolders(
            ['ppic.view', 'sales_order.view', 'warehouse.view', 'menu.warehouse_stocks.view'],
            'WAREHOUSE',
            'FG_PUTAWAY_POSTED',
            "FG Putaway Selesai: {$putaway->putaway_number}",
            "Qty " . number_format((float) $putaway->qty_putaway, 2) . " dari {$woNumber} (SO: {$soNumber}) masuk ke {$whName}. Siap lanjut Packing / Picking SO.",
            'success',
            $url,
            "fg_putaway:{$putaway->id}",
            [
                'fg_putaway_id'    => $putaway->id,
                'putaway_number'   => $putaway->putaway_number,
                'qc_inspection_id' => $putaway->qc_inspection_id,
                'work_order_id'    => $putaway->work_order_id,
                'sales_order_id'   => $putaway->sales_order_id,
                'warehouse_id'     => $putaway->warehouse_id,
                'qty_putaway'      => (float) $putaway->qty_putaway,
            ]
        );

        return redirect()
            ->route('warehouse.fg-putaway.index', ['tab' => 'history', 'highlight' => $putaway->id])
            ->with('toast', [
                'title'    => 'FG Putaway Berhasil',
                'message'  => "{$putaway->putaway_number} berhasil diposting ke {$whName}.",
                'severity' => 'success',
            ]);
    }

    public function pdf(FgPutaway $putaway): View
    {
        $emp = $this->currentEmployee();
        abort_unless($this->canView($emp), 403, 'Anda tidak memiliki akses ke menu FG Putaway.');

        $allowedWhIds = $this->allowedWarehouseIds($emp);
        if (is_array($allowedWhIds) && ! in_array((int) $putaway->warehouse_id, $allowedWhIds, true)) {
            abort(403, 'Anda tidak memiliki akses ke dokumen FG Putaway untuk gudang ini.');
        }

        $putaway->load(['qcInspection', 'workOrder', 'salesOrder', 'item', 'warehouse', 'operator']);
        $printedBy = $emp?->name ?? auth()->user()?->name ?? '-';

        return view('pages.warehouse.fg-putaway.pdf', compact('putaway', 'printedBy'));
    }
}