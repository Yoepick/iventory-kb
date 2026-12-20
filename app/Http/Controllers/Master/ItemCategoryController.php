<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\ItemCategory;
use App\Support\PermissionGate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ItemCategoryController extends Controller
{
    private function canItemCategory(string $action): bool
    {
        if (
            PermissionGate::allows('item_category', $action)
            || PermissionGate::allows('item_categories', $action)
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
            'view'   => ['menu.item_categories.view', 'item_categories.view', 'item_category.view', 'item_categories.all', 'item_category.all', 'menu.master.view', 'menu.items.view'],
            'create' => ['item_categories.create', 'item_category.create', 'item_categories.all', 'item_category.all'],
            'update' => ['item_categories.update', 'item_category.update', 'item_categories.all', 'item_category.all'],
            'delete' => ['item_categories.delete', 'item_category.delete', 'item_categories.all', 'item_category.all'],
            default  => ["item_categories.{$action}", "item_category.{$action}", 'item_categories.all', 'item_category.all'],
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
        abort_unless($this->canItemCategory('view'), 403, 'Anda tidak memiliki hak akses View Kategori Item.');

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

        $abilities = [
            'view'   => true,
            'create' => $this->canItemCategory('create'),
            'update' => $this->canItemCategory('update'),
            'delete' => $this->canItemCategory('delete'),
        ];

        return view('pages.master.item-categories.index', compact('categories', 'search', 'stats', 'abilities'));
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->canItemCategory('create'), 403, 'Anda tidak memiliki hak akses Create Kategori Item.');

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
        abort_unless($this->canItemCategory('update'), 403, 'Anda tidak memiliki hak akses Update Kategori Item.');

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
        abort_unless($this->canItemCategory('delete'), 403, 'Anda tidak memiliki hak akses Delete Kategori Item.');

        $itemCategory->delete();

        return back()->with('toast', ['title' => 'Dihapus', 'message' => "Kategori {$itemCategory->name} dihapus."]);
    }
}