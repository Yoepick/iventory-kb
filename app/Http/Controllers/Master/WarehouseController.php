<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Warehouse;
use App\Support\PermissionGate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class WarehouseController extends Controller
{
    private function canWh(string $action): bool
    {
        $user = auth()->user();
        $emp = $user instanceof Employee ? $user : ($user?->employee ?? $user);
        if (! $emp) {
            return false;
        }

        if (method_exists($emp, 'hasRole') && $emp->hasRole('SUPER_ADMIN')) {
            return true;
        }

        if (PermissionGate::allows('warehouses', $action) || PermissionGate::allows('warehouse', $action)) {
            return true;
        }

        $codes = match ($action) {
            'view'   => ['menu.warehouses.view', 'warehouses.view', 'warehouses.all'],
            'create' => ['warehouses.create', 'warehouses.all'],
            'update' => ['warehouses.update', 'warehouses.all'],
            'delete' => ['warehouses.delete', 'warehouses.all'],
            default  => ["warehouses.{$action}", 'warehouses.all'],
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
            ->flatMap(fn ($r) => $r->permissions ?? collect())
            ->map(fn ($p) => strtolower((string) ($p->code ?? '')))
            ->filter();

        return $roleCodes->intersect(array_map('strtolower', $codes))->isNotEmpty();
    }

    public function index(Request $request): View
    {
        abort_unless($this->canWh('view'), 403, 'Anda tidak memiliki hak akses View Master Gudang.');

        $search = trim((string) $request->input('q', ''));
        $type = strtoupper((string) $request->input('type', 'ALL'));

        $warehouses = Warehouse::query()
            ->with(['department', 'admins'])
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('code', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%")
                        ->orWhere('location', 'like', "%{$search}%");
                });
            })
            ->when($type !== 'ALL', fn ($q) => $q->where('type', $type))
            ->orderBy('code')
            ->paginate(15)
            ->withQueryString();

        $departments = Department::orderBy('name')->get(['id', 'code', 'name']);
        $employees = Employee::where('is_active', true)->orderBy('name')->get(['id', 'name', 'department_id']);
        $types = Warehouse::TYPES;

        $stats = [
            'total'   => Warehouse::count(),
            'active'  => Warehouse::where('is_active', true)->count(),
            'bonded'  => Warehouse::where('is_bonded', true)->count(),
            'mrp'     => Warehouse::where('is_mrp_included', true)->count(),
        ];

        $abilities = [
            'create' => $this->canWh('create'),
            'update' => $this->canWh('update'),
            'delete' => $this->canWh('delete'),
        ];

        return view('pages.master.warehouses.index', compact(
            'warehouses', 'departments', 'employees', 'types', 'stats', 'abilities', 'search', 'type'
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->canWh('create'), 403, 'Anda tidak memiliki hak akses Create Master Gudang.');

        $validated = $this->validatePayload($request);

        $warehouse = DB::transaction(function () use ($validated, $request) {
            $wh = Warehouse::create([
                'code'            => strtoupper(trim($validated['code'])),
                'name'            => trim($validated['name']),
                'type'            => $validated['type'],
                'department_id'   => $validated['department_id'] ?? null,
                'bc_doc_type'     => $validated['bc_doc_type'] ?? null,
                'location'        => $validated['location'] ?? null,
                'description'     => $validated['description'] ?? null,
                'is_bonded'       => $request->boolean('is_bonded'),
                'is_mrp_included' => $request->boolean('is_mrp_included'),
                'is_active'       => $request->boolean('is_active', true),
            ]);

            $this->syncAdmins(
                $wh,
                $validated['admin_ids'] ?? [],
                $validated['primary_admin_id'] ?? null
            );

            return $wh;
        });

        return back()->with('toast', [
            'title'    => 'Gudang Ditambahkan',
            'message'  => "{$warehouse->code} — {$warehouse->name} berhasil disimpan.",
            'severity' => 'success',
        ]);
    }

    public function update(Request $request, Warehouse $warehouse): RedirectResponse
    {
        abort_unless($this->canWh('update'), 403, 'Anda tidak memiliki hak akses Update Master Gudang.');

        $validated = $this->validatePayload($request, $warehouse->id);

        DB::transaction(function () use ($warehouse, $validated, $request) {
            $warehouse->update([
                'code'            => strtoupper(trim($validated['code'])),
                'name'            => trim($validated['name']),
                'type'            => $validated['type'],
                'department_id'   => $validated['department_id'] ?? null,
                'bc_doc_type'     => $validated['bc_doc_type'] ?? null,
                'location'        => $validated['location'] ?? null,
                'description'     => $validated['description'] ?? null,
                'is_bonded'       => $request->boolean('is_bonded'),
                'is_mrp_included' => $request->boolean('is_mrp_included'),
                'is_active'       => $request->boolean('is_active'),
            ]);

            $this->syncAdmins(
                $warehouse,
                $validated['admin_ids'] ?? [],
                $validated['primary_admin_id'] ?? null
            );
        });

        return back()->with('toast', [
            'title'    => 'Gudang Diperbarui',
            'message'  => "{$warehouse->code} — {$warehouse->name} berhasil diperbarui.",
            'severity' => 'success',
        ]);
    }

    public function destroy(Warehouse $warehouse): RedirectResponse
    {
        abort_unless($this->canWh('delete'), 403, 'Anda tidak memiliki hak akses Delete Master Gudang.');

        $label = "{$warehouse->code} — {$warehouse->name}";
        $warehouse->delete();

        return back()->with('toast', [
            'title'    => 'Gudang Dihapus',
            'message'  => "{$label} berhasil dihapus.",
            'severity' => 'info',
        ]);
    }

    private function validatePayload(Request $request, ?int $ignoreId = null): array
    {
        $codeRule = Rule::unique('warehouses', 'code')->whereNull('deleted_at');
        if ($ignoreId) {
            $codeRule->ignore($ignoreId);
        }

        return $request->validate([
            'code'             => ['required', 'string', 'max:30', $codeRule],
            'name'             => ['required', 'string', 'max:120'],
            'type'             => ['required', Rule::in(array_keys(Warehouse::TYPES))],
            'department_id'    => ['nullable', 'exists:departments,id'],
            'bc_doc_type'      => ['nullable', Rule::in(['BC_27', 'BC_30', 'BC_41', 'NON_BC'])],
            'location'         => ['nullable', 'string', 'max:180'],
            'description'      => ['nullable', 'string', 'max:1000'],
            'admin_ids'        => ['nullable', 'array'],
            'admin_ids.*'      => ['exists:employees,id'],
            'primary_admin_id' => ['nullable', 'exists:employees,id'],
        ]);
    }

    private function syncAdmins(Warehouse $warehouse, array $adminIds, ?int $primaryId): void
    {
        $adminIds = array_values(array_unique(array_map('intval', $adminIds)));
        if ($primaryId && ! in_array((int) $primaryId, $adminIds, true)) {
            $adminIds[] = (int) $primaryId;
        }

        $sync = [];
        foreach ($adminIds as $empId) {
            $sync[$empId] = ['is_primary' => $primaryId ? ((int) $primaryId === $empId) : false];
        }

        $warehouse->admins()->sync($sync);
    }
}