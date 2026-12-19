<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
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
    public function index(Request $request): View
    {
        abort_unless(PermissionGate::allows('item', 'view'), 403, 'Anda tidak memiliki hak akses View Item.');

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

        return view('pages.master.items.index', compact('items', 'categories', 'units', 'search', 'type', 'stats'));
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(PermissionGate::allows('item', 'create'), 403, 'Anda tidak memiliki hak akses Create Item.');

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
        abort_unless(PermissionGate::allows('item', 'update'), 403, 'Anda tidak memiliki hak akses Update Item.');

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
        abort_unless(PermissionGate::allows('item', 'delete'), 403, 'Anda tidak memiliki hak akses Delete Item.');

        $item->delete();

        return back()->with('toast', ['title' => 'Dihapus', 'message' => "SKU {$item->sku} dihapus."]);
    }
}