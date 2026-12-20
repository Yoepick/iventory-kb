<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Unit;
use App\Support\PermissionGate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UnitController extends Controller
{
    private function canUnit(string $action): bool
    {
        if (PermissionGate::allows('unit', $action) || PermissionGate::allows('units', $action)) {
            return true;
        }

        $user = auth()->user();
        $emp = $user instanceof \App\Models\Employee ? $user : ($user?->employee ?? $user);
        if (! $emp) {
            return false;
        }

        if (method_exists($emp, 'hasRole') && $emp->hasRole('SUPER_ADMIN')) {
            return true;
        }

        if (! method_exists($emp, 'hasPermission')) {
            return false;
        }

        $codes = match ($action) {
            'view'   => ['menu.units.view', 'units.view', 'units.all', 'unit.all', 'menu.master.view'],
            'create' => ['units.create', 'unit.create', 'units.all', 'unit.all'],
            'update' => ['units.update', 'unit.update', 'units.all', 'unit.all'],
            'delete' => ['units.delete', 'unit.delete', 'units.all', 'unit.all'],
            default  => ["units.{$action}", "unit.{$action}", 'units.all', 'unit.all'],
        };

        foreach ($codes as $code) {
            if ($emp->hasPermission($code)) {
                return true;
            }
        }

        return false;
    }

    public function index(Request $request): View
    {
        abort_unless($this->canUnit('view'), 403, 'Anda tidak memiliki hak akses View UOM.');

        $search = trim((string) $request->get('q', ''));

        $units = Unit::query()
            ->when($search !== '', function ($q) use ($search) {
                $q->where('code', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%")
                    ->orWhere('base_unit_code', 'like', "%{$search}%");
            })
            ->orderBy('code')
            ->paginate(20)
            ->withQueryString();

        $stats = [
            'total' => Unit::count(),
            'active' => Unit::where('is_active', true)->count(),
            'converted' => Unit::where('conversion_factor', '!=', 1)->count(),
        ];

        $abilities = [
            'view' => true,
            'create' => $this->canUnit('create'),
            'update' => $this->canUnit('update'),
            'delete' => $this->canUnit('delete'),
        ];

        return view('pages.master.units.index', compact('units', 'search', 'stats', 'abilities'));
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->canUnit('create'), 403, 'Anda tidak memiliki hak akses Create UOM.');

        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', 'unique:units,code'],
            'name' => ['required', 'string', 'max:80'],
            'base_unit_code' => ['nullable', 'string', 'max:20'],
            'conversion_factor' => ['required', 'numeric', 'gt:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $data['code'] = strtoupper(trim($data['code']));
        $data['base_unit_code'] = filled($data['base_unit_code'] ?? null)
            ? strtoupper(trim($data['base_unit_code']))
            : $data['code'];
        $data['is_active'] = $request->boolean('is_active', true);

        Unit::create($data);

        return back()->with('toast', ['title' => 'Tersimpan', 'message' => "UOM {$data['code']} ditambahkan."]);
    }

    public function update(Request $request, Unit $unit): RedirectResponse
    {
        abort_unless($this->canUnit('update'), 403, 'Anda tidak memiliki hak akses Update UOM.');

        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', Rule::unique('units', 'code')->ignore($unit->id)],
            'name' => ['required', 'string', 'max:80'],
            'base_unit_code' => ['nullable', 'string', 'max:20'],
            'conversion_factor' => ['required', 'numeric', 'gt:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $data['code'] = strtoupper(trim($data['code']));
        $data['base_unit_code'] = filled($data['base_unit_code'] ?? null)
            ? strtoupper(trim($data['base_unit_code']))
            : $data['code'];
        $data['is_active'] = $request->boolean('is_active', false);

        $unit->update($data);

        return back()->with('toast', ['title' => 'Diperbarui', 'message' => "UOM {$unit->code} diperbarui."]);
    }

    public function destroy(Unit $unit): RedirectResponse
    {
        abort_unless($this->canUnit('delete'), 403, 'Anda tidak memiliki hak akses Delete UOM.');

        $unit->delete();

        return back()->with('toast', ['title' => 'Dihapus', 'message' => "UOM {$unit->code} dihapus."]);
    }
}