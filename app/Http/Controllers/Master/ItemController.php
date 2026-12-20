<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Unit;
use App\Support\PermissionGate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ItemController extends Controller
{
    private function canItem(string $action): bool
    {
        if (
            PermissionGate::allows('item', $action)
            || PermissionGate::allows('items', $action)
        ) {
            return true;
        }

        $user = auth()->user();
        $emp = $user instanceof Employee ? $user : ($user?->employee ?? $user);
        if (! $emp) {
            return false;
        }

        if (method_exists($emp, 'hasRole') && $emp->hasRole('SUPER_ADMIN')) {
            return true;
        }

        $codes = match ($action) {
            'view'   => ['menu.items.view', 'items.view', 'item.view', 'items.all', 'item.all', 'menu.master.view', 'menu.ppic.view'],
            'create' => ['items.create', 'item.create', 'items.all', 'item.all'],
            'update' => ['items.update', 'item.update', 'items.all', 'item.all'],
            'delete' => ['items.delete', 'item.delete', 'items.all', 'item.all'],
            default  => ["items.{$action}", "item.{$action}", 'items.all', 'item.all'],
        };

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
            ->flatMap(fn ($role) => $role->permissions ?? collect())
            ->map(fn ($perm) => strtolower((string) ($perm->code ?? '')))
            ->filter();

        return $roleCodes->intersect(array_map('strtolower', $codes))->isNotEmpty();
    }

    public function index(Request $request): View
    {
        abort_unless($this->canItem('view'), 403, 'Anda tidak memiliki hak akses View Item.');

        $search = trim((string) $request->get('q', ''));
        $type = strtoupper((string) $request->get('type', 'ALL'));

        $items = Item::query()
            ->with(['category', 'unit'])
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('sku', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%")
                        ->orWhere('hs_code', 'like', "%{$search}%");
                });
            })
            ->when(in_array($type, ['RAW_MATERIAL', 'WIP', 'FINISHED_GOOD', 'PACKAGING', 'AUXILIARY'], true), function ($q) use ($type) {
                $q->where('item_type', $type);
            })
            ->orderBy('sku')
            ->paginate(20)
            ->withQueryString();

        $categories = ItemCategory::where('is_active', true)->orderBy('name')->get();
        $units = Unit::where('is_active', true)->orderBy('code')->get();

        $stats = [
            'total' => Item::count(),
            'fg' => Item::where('item_type', 'FINISHED_GOOD')->count(),
            'rm' => Item::where('item_type', 'RAW_MATERIAL')->count(),
            'active' => Item::where('is_active', true)->count(),
        ];

        $abilities = [
            'view'   => true,
            'create' => $this->canItem('create'),
            'update' => $this->canItem('update'),
            'delete' => $this->canItem('delete'),
        ];

        return view('pages.master.items.index', compact('items', 'categories', 'units', 'search', 'type', 'stats', 'abilities'));
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->canItem('create'), 403, 'Anda tidak memiliki hak akses Create Item.');

        $data = $request->validate([
            'sku' => ['required', 'string', 'max:60', 'unique:items,sku'],
            'name' => ['required', 'string', 'max:180'],
            'hs_code' => ['nullable', 'string', 'max:30'],
            'category_id' => ['required', 'exists:item_categories,id'],
            'unit_id' => ['required', 'exists:units,id'],
            'item_type' => ['required', Rule::in(['RAW_MATERIAL', 'WIP', 'FINISHED_GOOD', 'PACKAGING', 'AUXILIARY'])],
            'min_stock' => ['required', 'numeric', 'min:0'],
            'reorder_point' => ['required', 'numeric', 'min:0'],
            'standard_cost' => ['required', 'numeric', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $data['sku'] = strtoupper(trim($data['sku']));
        $data['is_active'] = $request->boolean('is_active', true);

        Item::create($data);

        return back()->with('toast', ['title' => 'Tersimpan', 'message' => "SKU {$data['sku']} ditambahkan."]);
    }

    public function update(Request $request, Item $item): RedirectResponse
    {
        abort_unless($this->canItem('update'), 403, 'Anda tidak memiliki hak akses Update Item.');

        $data = $request->validate([
            'sku' => ['required', 'string', 'max:60', Rule::unique('items', 'sku')->ignore($item->id)],
            'name' => ['required', 'string', 'max:180'],
            'hs_code' => ['nullable', 'string', 'max:30'],
            'category_id' => ['required', 'exists:item_categories,id'],
            'unit_id' => ['required', 'exists:units,id'],
            'item_type' => ['required', Rule::in(['RAW_MATERIAL', 'WIP', 'FINISHED_GOOD', 'PACKAGING', 'AUXILIARY'])],
            'min_stock' => ['required', 'numeric', 'min:0'],
            'reorder_point' => ['required', 'numeric', 'min:0'],
            'standard_cost' => ['required', 'numeric', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $data['sku'] = strtoupper(trim($data['sku']));
        $data['is_active'] = $request->boolean('is_active', false);

        $item->update($data);

        return back()->with('toast', ['title' => 'Diperbarui', 'message' => "SKU {$item->sku} diperbarui."]);
    }

    public function destroy(Item $item): RedirectResponse
    {
        abort_unless($this->canItem('delete'), 403, 'Anda tidak memiliki hak akses Delete Item.');

        $item->delete();

        return back()->with('toast', ['title' => 'Dihapus', 'message' => "SKU {$item->sku} dihapus."]);
    }
}