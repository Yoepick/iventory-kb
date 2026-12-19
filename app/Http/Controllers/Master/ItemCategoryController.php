<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\ItemCategory;
use App\Support\PermissionGate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ItemCategoryController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless(PermissionGate::allows('item_category', 'view'), 403, 'Anda tidak memiliki hak akses View Kategori Item.');

        $search = trim((string) $request->get('q', ''));

        $categories = ItemCategory::query()
            ->withCount('items')
            ->when($search !== '', function ($q) use ($search) {
                $q->where('code', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%");
            })
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        $stats = [
            'total' => ItemCategory::count(),
            'active' => ItemCategory::where('is_active', true)->count(),
        ];

        return view('pages.master.item-categories.index', compact('categories', 'search', 'stats'));
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(PermissionGate::allows('item_category', 'create'), 403, 'Anda tidak memiliki hak akses Create Kategori Item.');

        $data = $request->validate([
            'code' => ['required', 'string', 'max:30', 'unique:item_categories,code'],
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $data['code'] = strtoupper(trim($data['code']));
        $data['is_active'] = $request->boolean('is_active', true);

        ItemCategory::create($data);

        return back()->with('toast', ['title' => 'Tersimpan', 'message' => "Kategori {$data['name']} ditambahkan."]);
    }

    public function update(Request $request, ItemCategory $itemCategory): RedirectResponse
    {
        abort_unless(PermissionGate::allows('item_category', 'update'), 403, 'Anda tidak memiliki hak akses Update Kategori Item.');

        $data = $request->validate([
            'code' => ['required', 'string', 'max:30', Rule::unique('item_categories', 'code')->ignore($itemCategory->id)],
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $data['code'] = strtoupper(trim($data['code']));
        $data['is_active'] = $request->boolean('is_active', false);

        $itemCategory->update($data);

        return back()->with('toast', ['title' => 'Diperbarui', 'message' => "Kategori {$itemCategory->name} diperbarui."]);
    }

    public function destroy(ItemCategory $itemCategory): RedirectResponse
    {
        abort_unless(PermissionGate::allows('item_category', 'delete'), 403, 'Anda tidak memiliki hak akses Delete Kategori Item.');

        $itemCategory->delete();

        return back()->with('toast', ['title' => 'Dihapus', 'message' => "Kategori {$itemCategory->name} dihapus."]);
    }
}