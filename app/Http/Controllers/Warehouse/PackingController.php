<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\FgPutaway;
use App\Models\PackingCarton;
use App\Models\PackingCartonItem;
use App\Models\PackingList;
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
use Illuminate\View\View;

class PackingController extends Controller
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
            || $this->hasPermissionCodes($emp, [
                'menu.packing.view',
                'packing.view',
                'packing.create',
                'packing.seal',
                'warehouse.view',
                'ppic.view',
                'sales_order.view',
            ]);
    }

    private function canCreate(?Employee $emp): bool
    {
        return $this->hasPermissionCodes($emp, [
            'packing.create',
            'packing.seal',
            'warehouse_stocks.adjust',
        ]);
    }

    private function canSeal(?Employee $emp): bool
    {
        return $this->hasPermissionCodes($emp, [
            'packing.seal',
            'warehouse_stocks.adjust',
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
            ->pluck('id')->map(fn ($id) => (int) $id)->filter()->unique()->values();

        if ($roleIds->isNotEmpty() && Schema::hasTable('role_warehouses')) {
            $roleWhIds = DB::table('role_warehouses')
                ->whereIn('role_id', $roleIds)
                ->pluck('warehouse_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
            if (! empty($roleWhIds)) {
                return $roleWhIds;
            }
        }

        if (Schema::hasTable('warehouse_admins')) {
            return DB::table('warehouse_admins')
                ->where('employee_id', $emp->id)
                ->pluck('warehouse_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        }

        return [];
    }

    private function remainingPackSql(): string
    {
        return '(CAST(qty_putaway AS DECIMAL(18,4)) - CAST(COALESCE(qty_packed, 0) AS DECIMAL(18,4))) > 0';
    }

    private function generatePackingNumber(): string
    {
        $prefix = 'PKL-' . now()->format('Ymd') . '-';
        $last = PackingList::query()
            ->where('packing_number', 'like', $prefix . '%')
            ->orderByDesc('id')
            ->value('packing_number');

        $seq = 1;
        if ($last && preg_match('/(\d+)$/', $last, $m)) {
            $seq = ((int) $m[1]) + 1;
        }

        return $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }

    public function index(Request $request): View
    {
        $emp = $this->currentEmployee();
        abort_unless($this->canView($emp), 403, 'Anda tidak memiliki akses ke menu Packing Karton.');

        $allowedWhIds = $this->allowedWarehouseIds($emp);
        $tab = strtolower(trim((string) $request->query('tab', 'queue')));
        $search = trim((string) $request->query('q', ''));

        $queueQuery = FgPutaway::query()
            ->with(['qcInspection', 'workOrder', 'salesOrder', 'item', 'warehouse'])
            ->where('status', 'POSTED')
            ->whereRaw($this->remainingPackSql())
            ->when(is_array($allowedWhIds), fn ($q) => $q->whereIn('warehouse_id', $allowedWhIds ?: [0]))
            ->when($search !== '', function ($q) use ($search) {
                $q->where('putaway_number', 'like', "%{$search}%")
                    ->orWhereHas('item', fn ($it) => $it->where('sku', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%"))
                    ->orWhereHas('salesOrder', fn ($so) => $so->where('so_number', 'like', "%{$search}%"));
            })
            ->latest('putaway_at')
            ->latest('id');

        $historyQuery = PackingList::query()
            ->with(['fgPutaway', 'salesOrder', 'workOrder', 'warehouse', 'packer', 'sealer', 'cartons.items.item'])
            ->when(is_array($allowedWhIds), fn ($q) => $q->whereIn('warehouse_id', $allowedWhIds ?: [0]))
            ->when($search !== '', function ($q) use ($search) {
                $q->where('packing_number', 'like', "%{$search}%")
                    ->orWhereHas('salesOrder', fn ($so) => $so->where('so_number', 'like', "%{$search}%"));
            })
            ->latest('id');

        $queue = $queueQuery->paginate(15, ['*'], 'queue_page')->withQueryString();
        $history = $historyQuery->paginate(15, ['*'], 'history_page')->withQueryString();

        $summary = [
            'queue_batches' => FgPutaway::query()
                ->where('status', 'POSTED')
                ->whereRaw($this->remainingPackSql())
                ->when(is_array($allowedWhIds), fn ($q) => $q->whereIn('warehouse_id', $allowedWhIds ?: [0]))
                ->count(),
            'queue_qty' => (float) FgPutaway::query()
                ->where('status', 'POSTED')
                ->whereRaw($this->remainingPackSql())
                ->when(is_array($allowedWhIds), fn ($q) => $q->whereIn('warehouse_id', $allowedWhIds ?: [0]))
                ->selectRaw('COALESCE(SUM(GREATEST(CAST(qty_putaway AS DECIMAL(18,4)) - CAST(COALESCE(qty_packed, 0) AS DECIMAL(18,4)), 0)), 0) as total')
                ->value('total'),
            'cartons_today' => PackingCarton::query()
                ->whereDate('created_at', today())
                ->count(),
            'sealed_today' => PackingList::query()
                ->where('status', 'SEALED')
                ->whereDate('sealed_at', today())
                ->count(),
        ];

        $incomingAlerts = collect();
        if ($emp && Schema::hasTable('user_alerts')) {
            $recipientCol = Schema::hasColumn('user_alerts', 'recipient_employee_id')
                ? 'recipient_employee_id'
                : (Schema::hasColumn('user_alerts', 'employee_id') ? 'employee_id' : null);

            if ($recipientCol) {
                $alertQuery = DB::table('user_alerts')
                    ->where($recipientCol, $emp->id)
                    ->whereIn('event_type', ['FG_PUTAWAY_POSTED', 'PACKING_STARTED', 'PACKING_SEALED']);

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
                        'module'        => (string) ($row->module ?? 'WAREHOUSE'),
                        'event_type'    => (string) ($row->event_type ?? ''),
                        'title'         => (string) ($row->title ?? ''),
                        'message'       => (string) ($row->message ?? ''),
                        'severity'      => (string) ($row->severity ?? 'success'),
                        'created_human' => ! empty($row->created_at) ? Carbon::parse($row->created_at)->diffForHumans() : '',
                    ])
                    ->values();
            }
        }

        $canCreate = $this->canCreate($emp) && ($allowedWhIds === null || count($allowedWhIds) > 0);
        $canSeal = $this->canSeal($emp) && ($allowedWhIds === null || count($allowedWhIds) > 0);

        return view('pages.warehouse.packing.index', compact(
            'queue',
            'history',
            'summary',
            'incomingAlerts',
            'tab',
            'search',
            'canCreate',
            'canSeal',
            'allowedWhIds'
        ));
    }

    public function feed(): JsonResponse
    {
        $emp = $this->currentEmployee();
        abort_unless($this->canView($emp), 403);

        $allowedWhIds = $this->allowedWarehouseIds($emp);

        $count = Schema::hasTable('fg_putaways')
            ? FgPutaway::query()
                ->where('status', 'POSTED')
                ->whereRaw($this->remainingPackSql())
                ->when(is_array($allowedWhIds), fn ($q) => $q->whereIn('warehouse_id', $allowedWhIds ?: [0]))
                ->count()
            : 0;

        return response()->json([
            'queue_count' => (int) $count,
            'checked_at'  => now()->toIso8601String(),
        ]);
    }

    public function store(Request $request, FgPutaway $putaway): RedirectResponse
    {
        $emp = $this->currentEmployee();
        abort_unless($this->canCreate($emp), 403, 'Anda tidak memiliki hak akses untuk membuat Packing Karton.');

        $allowedWhIds = $this->allowedWarehouseIds($emp);
        if (is_array($allowedWhIds) && ! in_array((int) $putaway->warehouse_id, $allowedWhIds, true)) {
            abort(403, 'Anda bukan admin yang ditugaskan untuk gudang ini.');
        }

        $validated = $request->validate([
            'qty_per_carton' => ['required', 'numeric', 'min:1'],
            'total_qty'      => ['required', 'numeric', 'min:0.0001'],
            'rack_location'  => ['nullable', 'string', 'max:100'],
            'net_weight'     => ['nullable', 'numeric', 'min:0'],
            'gross_weight'   => ['nullable', 'numeric', 'min:0'],
            'dimension_cm'   => ['nullable', 'string', 'max:60'],
            'notes'          => ['nullable', 'string', 'max:1000'],
            'seal_now'       => ['nullable', 'boolean'],
        ]);

        $packing = DB::transaction(function () use ($putaway, $validated, $emp) {
            $lockedFg = FgPutaway::query()
                ->with(['item', 'salesOrder', 'workOrder', 'warehouse'])
                ->whereKey($putaway->id)
                ->lockForUpdate()
                ->firstOrFail();

            $qtyPutaway = (float) $lockedFg->qty_putaway;
            $qtyPacked  = (float) ($lockedFg->qty_packed ?? 0);
            $remaining  = max(0.0, $qtyPutaway - $qtyPacked);
            $inputQty   = (float) $validated['total_qty'];
            $perCarton  = (float) $validated['qty_per_carton'];

            if ($remaining <= 0) {
                abort(422, 'Batch FG Putaway ini sudah selesai di-packing seluruhnya.');
            }
            if ($inputQty > $remaining) {
                abort(422, "Qty packing ({$inputQty}) melebihi sisa siap packing ({$remaining}).");
            }

            $sealNow = ! empty($validated['seal_now']) && $this->canSeal($emp);
            $cartonCount = (int) ceil($inputQty / $perCarton);
            $packingNumber = $this->generatePackingNumber();

            $list = PackingList::create([
                'packing_number' => $packingNumber,
                'fg_putaway_id'  => $lockedFg->id,
                'sales_order_id' => $lockedFg->sales_order_id,
                'work_order_id'  => $lockedFg->work_order_id,
                'warehouse_id'   => $lockedFg->warehouse_id,
                'bc_doc_type'    => $lockedFg->bc_doc_type,
                'status'         => $sealNow ? 'SEALED' : 'IN_PROGRESS',
                'total_cartons'  => $cartonCount,
                'total_qty'      => $inputQty,
                'notes'          => $validated['notes'] ?? null,
                'packed_by'      => $emp?->id,
                'sealed_by'      => $sealNow ? $emp?->id : null,
                'sealed_at'      => $sealNow ? now() : null,
            ]);

            $leftToPack = $inputQty;
            for ($i = 1; $i <= $cartonCount; $i++) {
                $qtyInCarton = min($perCarton, $leftToPack);
                $cartonNo = 'CTN-' . str_pad((string) $i, 3, '0', STR_PAD_LEFT);

                $carton = PackingCarton::create([
                    'packing_list_id' => $list->id,
                    'carton_no'       => $cartonNo,
                    'barcode'         => "{$packingNumber}-{$cartonNo}",
                    'rack_location'   => $validated['rack_location'] ?? $lockedFg->rack_location,
                    'net_weight'      => $validated['net_weight'] ?? 0,
                    'gross_weight'    => $validated['gross_weight'] ?? 0,
                    'dimension_cm'    => $validated['dimension_cm'] ?? null,
                    'status'          => $sealNow ? 'SEALED' : 'OPEN',
                    'sealed_at'       => $sealNow ? now() : null,
                ]);

                PackingCartonItem::create([
                    'packing_carton_id' => $carton->id,
                    'fg_putaway_id'     => $lockedFg->id,
                    'item_id'           => $lockedFg->item_id,
                    'bc_doc_type'       => $lockedFg->bc_doc_type,
                    'qty'               => $qtyInCarton,
                ]);

                $leftToPack -= $qtyInCarton;
            }

            if ($sealNow) {
                $this->deductFgStock($lockedFg, $inputQty, $packingNumber, $emp);
            }

            DB::table('fg_putaways')
                ->where('id', $lockedFg->id)
                ->update(['qty_packed' => $qtyPacked + $inputQty]);

            return $list;
        });

        $packing->load(['salesOrder', 'workOrder', 'warehouse']);
        $event = $packing->status === 'SEALED' ? 'PACKING_SEALED' : 'PACKING_STARTED';
        $title = $packing->status === 'SEALED'
            ? "Packing Karton SEALED: {$packing->packing_number}"
            : "Packing Karton Dimulai: {$packing->packing_number}";
        $soNum = $packing->salesOrder?->so_number ?? '-';
        $url = route('warehouse.packing.index', ['tab' => 'history', 'highlight' => $packing->id]);

        $this->alerts->notifyPermissionHolders(
            ['ppic.view', 'sales_order.view', 'warehouse.view', 'menu.packing.view'],
            'WAREHOUSE',
            $event,
            $title,
            "{$packing->total_cartons} karton ({$packing->total_qty} pcs) untuk SO {$soNum} status {$packing->status}.",
            'success',
            $url,
            "packing:{$packing->id}:{$event}",
            [
                'packing_list_id' => $packing->id,
                'packing_number'  => $packing->packing_number,
                'sales_order_id'  => $packing->sales_order_id,
                'total_cartons'   => $packing->total_cartons,
                'total_qty'       => (float) $packing->total_qty,
            ]
        );

        return redirect()
            ->route('warehouse.packing.index', ['tab' => 'history', 'highlight' => $packing->id])
            ->with('toast', [
                'title'    => 'Packing Berhasil',
                'message'  => "{$packing->packing_number} ({$packing->total_cartons} karton) tersimpan dengan status {$packing->status}.",
                'severity' => 'success',
            ]);
    }

    public function seal(PackingList $packing): RedirectResponse
    {
        $emp = $this->currentEmployee();
        abort_unless($this->canSeal($emp), 403, 'Anda tidak memiliki hak akses untuk Seal Packing.');

        $allowedWhIds = $this->allowedWarehouseIds($emp);
        if (is_array($allowedWhIds) && ! in_array((int) $packing->warehouse_id, $allowedWhIds, true)) {
            abort(403, 'Anda bukan admin yang ditugaskan untuk gudang ini.');
        }

        DB::transaction(function () use ($packing, $emp) {
            $locked = PackingList::query()
                ->with(['fgPutaway', 'cartons'])
                ->whereKey($packing->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === 'SEALED') {
                abort(422, 'Packing List ini sudah berstatus SEALED.');
            }

            if ($locked->fgPutaway) {
                $this->deductFgStock($locked->fgPutaway, (float) $locked->total_qty, $locked->packing_number, $emp);
            }

            $locked->update([
                'status'    => 'SEALED',
                'sealed_by' => $emp?->id,
                'sealed_at' => now(),
            ]);

            $locked->cartons()->update([
                'status'    => 'SEALED',
                'sealed_at' => now(),
            ]);
        });

        $packing->load('salesOrder');
        $soNum = $packing->salesOrder?->so_number ?? '-';
        $url = route('warehouse.packing.index', ['tab' => 'history', 'highlight' => $packing->id]);

        $this->alerts->notifyPermissionHolders(
            ['ppic.view', 'sales_order.view', 'warehouse.view', 'menu.packing.view'],
            'WAREHOUSE',
            'PACKING_SEALED',
            "Packing Karton SEALED: {$packing->packing_number}",
            "{$packing->total_cartons} karton ({$packing->total_qty} pcs) untuk SO {$soNum} siap dikirim / dokumen BC keluar.",
            'success',
            $url,
            "packing:{$packing->id}:PACKING_SEALED"
        );

        return back()->with('toast', [
            'title'    => 'Packing Sealed',
            'message'  => "{$packing->packing_number} berhasil di-seal & stok FG dikurangi.",
            'severity' => 'success',
        ]);
    }

    private function deductFgStock(FgPutaway $fg, float $qty, string $refCode, ?Employee $emp): void
    {
        $stock = WarehouseStock::query()
            ->where('warehouse_id', $fg->warehouse_id)
            ->where('item_id', $fg->item_id)
            ->where('bc_doc_type', $fg->bc_doc_type)
            ->lockForUpdate()
            ->first();

        if (! $stock) {
            return;
        }

        $qtyBefore = (float) $stock->qty_on_hand;
        $qtyAfter  = max(0.0, $qtyBefore - $qty);

        $stock->update([
            'qty_on_hand'      => $qtyAfter,
            'last_movement_at' => now(),
        ]);

        WarehouseStockMovement::create([
            'warehouse_stock_id'     => $stock->id,
            'warehouse_id'           => $fg->warehouse_id,
            'item_id'                => $fg->item_id,
            'bc_doc_type'            => $fg->bc_doc_type,
            'movement_type'          => 'CARTON_PACK',
            'qty_before'             => $qtyBefore,
            'qty_delta'              => -$qty,
            'qty_after'              => $qtyAfter,
            'reference_code'         => $refCode,
            'reason'                 => "Packing karton dari {$fg->putaway_number}",
            'created_by_employee_id' => $emp?->id,
        ]);
    }

    public function pdf(Request $request, PackingList $packing): View
    {
        $emp = $this->currentEmployee();
        abort_unless($this->canView($emp), 403, 'Anda tidak memiliki akses ke menu Packing Karton.');

        $allowedWhIds = $this->allowedWarehouseIds($emp);
        if (is_array($allowedWhIds) && ! in_array((int) $packing->warehouse_id, $allowedWhIds, true)) {
            abort(403, 'Anda tidak memiliki akses ke dokumen Packing List untuk gudang ini.');
        }

        $packing->load(['fgPutaway', 'salesOrder', 'workOrder', 'warehouse', 'packer', 'sealer', 'cartons.items.item']);
        $printedBy = $emp?->name ?? auth()->user()?->name ?? '-';
        $mode = strtolower(trim((string) $request->query('mode', 'list')));

        $viewName = $mode === 'labels'
            ? 'pages.warehouse.packing.labels-pdf'
            : 'pages.warehouse.packing.pdf';

        return view($viewName, compact('packing', 'printedBy'));
    }
}