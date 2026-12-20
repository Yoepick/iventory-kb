<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Item;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Models\WarehouseStockMovement;
use App\Support\PermissionGate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class WarehouseStockController extends Controller
{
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

    private function canStock(string $action): bool
    {
        $emp = $this->currentEmployee();
        if (! $emp) {
            return false;
        }
        if ($this->isSuperAdmin($emp)) {
            return true;
        }
        if (PermissionGate::allows('warehouse_stocks', $action)) {
            return true;
        }

        $codes = match ($action) {
            'view'   => ['menu.warehouse_stocks.view', 'warehouse_stocks.view', 'warehouses.view'],
            'adjust' => ['warehouse_stocks.adjust', 'warehouses.update'],
            default  => ["warehouse_stocks.{$action}"],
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
     * @return array<int, int>|null null = semua gudang (unrestricted)
     */
    private function allowedWarehouseIds(?Employee $emp): ?array
    {
        if ($this->isSuperAdmin($emp)) {
            return null;
        }
        if (! $emp) {
            return [];
        }

        $emp->loadMissing('jobLevel.roles.permissions');

        $permCodes = collect($emp->jobLevel?->roles ?? [])
            ->flatMap(fn ($r) => $r->permissions ?? collect())
            ->map(fn ($p) => strtolower((string) ($p->code ?? '')))
            ->filter();

        if ($permCodes->contains('warehouse.all') || $permCodes->contains('warehouse.stocks.all_warehouses')) {
            return null;
        }

        // 1. Prioritas utama: mapping per role di role_warehouses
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

        // 2. Fallback: mapping langsung per pegawai di warehouse_admins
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

    public function index(Request $request): View
    {
        abort_unless($this->canStock('view'), 403, 'Anda tidak memiliki hak akses Stok per Gudang & BC.');

        $emp = $this->currentEmployee();
        $allowedWhIds = $this->allowedWarehouseIds($emp);

        $perPage = (int) $request->input('per_page', 15);
        if (! in_array($perPage, [10, 15, 25, 50], true)) {
            $perPage = 15;
        }

        $warehouses = Warehouse::query()
            ->where('is_active', true)
            ->when(is_array($allowedWhIds), fn ($q) => $q->whereIn('id', $allowedWhIds ?: [0]))
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'type', 'bc_doc_type', 'is_bonded', 'is_mrp_included']);

        $warehouseId = $request->input('warehouse_id', 'ALL');
        $bcType      = strtoupper((string) $request->input('bc_doc_type', 'ALL'));
        $mrpFilter   = strtoupper((string) $request->input('mrp', 'ALL'));
        $search      = trim((string) $request->input('q', ''));

        $baseQuery = WarehouseStock::query()
            ->with([
                'warehouse:id,code,name,type,bc_doc_type,is_bonded,is_mrp_included',
                'item:id,sku,name,unit_id',
                'movements' => fn ($q) => $q->with('employee:id,name')->limit(10),
            ])
            ->when(is_array($allowedWhIds), fn ($q) => $q->whereIn('warehouse_id', $allowedWhIds ?: [0]))
            ->when($warehouseId !== 'ALL' && $warehouseId !== '', fn ($q) => $q->where('warehouse_id', (int) $warehouseId))
            ->when($bcType !== 'ALL' && $bcType !== '', fn ($q) => $q->where('bc_doc_type', $bcType))
            ->when($mrpFilter === 'MRP', fn ($q) => $q->whereHas('warehouse', fn ($w) => $w->where('is_mrp_included', true)))
            ->when($mrpFilter === 'NON_MRP', fn ($q) => $q->whereHas('warehouse', fn ($w) => $w->where('is_mrp_included', false)))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('rack_location', 'like', "%{$search}%")
                        ->orWhereHas('item', function ($i) use ($search) {
                            $i->where('sku', 'like', "%{$search}%")
                                ->orWhere('name', 'like', "%{$search}%");
                            if (is_numeric($search)) {
                                $i->orWhere('id', (int) $search);
                            }
                        })
                        ->orWhereHas('warehouse', fn ($w) => $w->where('code', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%"));
                });
            });

        $statsQuery = clone $baseQuery;
        $allMatching = $statsQuery->get(['qty_on_hand', 'qty_reserved', 'min_stock']);

        $stats = [
            'rows'      => $allMatching->count(),
            'on_hand'   => (float) $allMatching->sum('qty_on_hand'),
            'reserved'  => (float) $allMatching->sum('qty_reserved'),
            'low_stock' => $allMatching->filter(fn ($r) => ((float) $r->qty_on_hand - (float) $r->qty_reserved) <= (float) $r->min_stock)->count(),
        ];

        $stocks = $baseQuery
            ->orderBy('warehouse_id')
            ->orderBy('bc_doc_type')
            ->orderBy('item_id')
            ->paginate($perPage)
            ->withQueryString();

        $items = Item::query()
            ->orderBy('sku')
            ->get(['id', 'sku', 'name']);

        $abilities = [
            'adjust' => $this->canStock('adjust') && ($allowedWhIds === null || count($allowedWhIds) > 0),
        ];

        return view('pages.warehouse.stocks.index', compact(
            'stocks', 'warehouses', 'items', 'stats', 'abilities',
            'warehouseId', 'bcType', 'mrpFilter', 'search', 'allowedWhIds'
        ));
    }

    public function adjust(Request $request): RedirectResponse
    {
        abort_unless($this->canStock('adjust'), 403, 'Anda tidak memiliki hak akses Stok Awal / Penyesuaian.');

        $emp = $this->currentEmployee();
        $allowedWhIds = $this->allowedWarehouseIds($emp);

        $validated = $request->validate([
            'warehouse_id'   => ['required', 'exists:warehouses,id'],
            'item_id'        => ['required', 'exists:items,id'],
            'bc_doc_type'    => ['required', Rule::in(array_keys(WarehouseStock::BC_TYPES))],
            'mode'           => ['required', Rule::in(['OPENING_STOCK', 'ADJUSTMENT_IN', 'ADJUSTMENT_OUT'])],
            'qty'            => ['required', 'numeric', 'min:0.0001'],
            'min_stock'      => ['nullable', 'numeric', 'min:0'],
            'rack_location'  => ['nullable', 'string', 'max:100'],
            'reference_code' => ['nullable', 'string', 'max:80'],
            'reason'         => ['required', 'string', 'max:500'],
        ]);

        $whId = (int) $validated['warehouse_id'];
        if (is_array($allowedWhIds) && ! in_array($whId, $allowedWhIds, true)) {
            abort(403, 'Anda bukan admin yang ditugaskan untuk gudang ini.');
        }

        DB::transaction(function () use ($validated, $whId, $emp) {
            $stock = WarehouseStock::query()
                ->where('warehouse_id', $whId)
                ->where('item_id', (int) $validated['item_id'])
                ->where('bc_doc_type', $validated['bc_doc_type'])
                ->lockForUpdate()
                ->first();

            $qtyBefore   = $stock ? (float) $stock->qty_on_hand : 0.0;
            $qtyReserved = $stock ? (float) $stock->qty_reserved : 0.0;
            $inputQty    = (float) $validated['qty'];

            if ($validated['mode'] === 'OPENING_STOCK') {
                $qtyAfter = $inputQty;
                $qtyDelta = $qtyAfter - $qtyBefore;
            } elseif ($validated['mode'] === 'ADJUSTMENT_IN') {
                $qtyDelta = $inputQty;
                $qtyAfter = $qtyBefore + $qtyDelta;
            } else {
                $qtyDelta = -$inputQty;
                $qtyAfter = $qtyBefore + $qtyDelta;
            }

            if ($qtyAfter < $qtyReserved) {
                abort(422, "Saldo akhir ({$qtyAfter}) tidak boleh lebih kecil dari qty reserved ({$qtyReserved}).");
            }

            if (! $stock) {
                $stock = WarehouseStock::create([
                    'warehouse_id'     => $whId,
                    'item_id'          => (int) $validated['item_id'],
                    'bc_doc_type'      => $validated['bc_doc_type'],
                    'qty_on_hand'      => $qtyAfter,
                    'qty_reserved'     => 0,
                    'min_stock'        => (float) ($validated['min_stock'] ?? 0),
                    'rack_location'    => $validated['rack_location'] ?? null,
                    'last_movement_at' => now(),
                ]);
            } else {
                $stock->update([
                    'qty_on_hand'      => $qtyAfter,
                    'min_stock'        => array_key_exists('min_stock', $validated) && $validated['min_stock'] !== null
                        ? (float) $validated['min_stock']
                        : $stock->min_stock,
                    'rack_location'    => $validated['rack_location'] ?? $stock->rack_location,
                    'last_movement_at' => now(),
                ]);
            }

            WarehouseStockMovement::create([
                'warehouse_stock_id'     => $stock->id,
                'warehouse_id'           => $whId,
                'item_id'                => (int) $validated['item_id'],
                'bc_doc_type'            => $validated['bc_doc_type'],
                'movement_type'          => $validated['mode'],
                'qty_before'             => $qtyBefore,
                'qty_delta'              => $qtyDelta,
                'qty_after'              => $qtyAfter,
                'reference_code'         => $validated['reference_code'] ?? null,
                'reason'                 => $validated['reason'],
                'created_by_employee_id' => $emp?->id,
            ]);
        });

        return back()->with('toast', [
            'title'    => 'Stok Diperbarui',
            'message'  => 'Saldo stok gudang & mutasi berhasil dicatat.',
            'severity' => 'success',
        ]);
    }
}