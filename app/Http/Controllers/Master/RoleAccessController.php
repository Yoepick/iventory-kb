<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Permission;
use App\Models\Role;
use App\Support\PermissionGate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RoleAccessController extends Controller
{
    private function canRole(string $action): bool
    {
        if (
            PermissionGate::allows('role', $action)
            || PermissionGate::allows('roles', $action)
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
            'view'   => ['menu.roles.view', 'roles.view', 'role.view', 'roles.all', 'role.all'],
            'create' => ['roles.create', 'role.create', 'roles.all', 'role.all'],
            'update' => ['roles.update', 'role.update', 'roles.all', 'role.all'],
            'delete' => ['roles.delete', 'role.delete', 'roles.all', 'role.all'],
            default  => ["roles.{$action}", "role.{$action}", 'roles.all', 'role.all'],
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

    public function index(): View
    {
        abort_unless($this->canRole('view'), 403, 'Anda tidak memiliki hak akses View Role.');

        $roles = Role::query()
            ->with([
                'permissions:id,module,action,code,name',
                'jobLevels' => fn ($q) => $q
                    ->with('department:id,code,name')
                    ->withCount('employees')
                    ->orderBy('department_id')
                    ->orderBy('tier_rank'),
            ])
            ->orderBy('code')
            ->get();

        $permissions = Permission::query()
            ->orderBy('module')
            ->orderBy('action')
            ->get(['id', 'module', 'action', 'code', 'name']);

        $departments = Department::query()
            ->with([
                'jobLevels' => fn ($q) => $q
                    ->withCount('employees')
                    ->orderBy('tier_rank')
                    ->orderBy('code'),
            ])
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'is_active']);

        $stats = [
            'role_total' => $roles->count(),
            'role_active' => $roles->where('is_active', true)->count(),
            'permission_total' => $permissions->count(),
            'linked_levels' => DB::table('job_level_role')->distinct('job_level_id')->count('job_level_id'),
        ];

        $abilities = [
            'view'   => true,
            'create' => $this->canRole('create'),
            'update' => $this->canRole('update'),
            'delete' => $this->canRole('delete'),
        ];

        return view('pages.master.roles.index', compact('roles', 'permissions', 'departments', 'stats', 'abilities'));
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->canRole('create'), 403, 'Anda tidak memiliki hak akses Create Role.');

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:40', 'unique:roles,code'],
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string'],
        ]);

        Role::create([
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'description' => $validated['description'] ?? null,
            'is_active' => $request->boolean('is_active'),
        ]);

        return back()->with('toast', ['title' => 'Berhasil', 'message' => 'Role baru berhasil ditambahkan.']);
    }

    public function update(Request $request, Role $role): RedirectResponse
    {
        abort_unless($this->canRole('update'), 403, 'Anda tidak memiliki hak akses Update Role.');

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:40', Rule::unique('roles', 'code')->ignore($role->id)],
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string'],
        ]);

        $role->update([
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'description' => $validated['description'] ?? null,
            'is_active' => $request->boolean('is_active'),
        ]);

        return back()->with('toast', ['title' => 'Berhasil', 'message' => "Role {$role->code} berhasil diperbarui."]);
    }

    public function destroy(Role $role): RedirectResponse
    {
        abort_unless($this->canRole('delete'), 403, 'Anda tidak memiliki hak akses Delete Role.');

        $code = $role->code;
        $role->delete();

        return back()->with('toast', ['title' => 'Terhapus', 'message' => "Role {$code} berhasil dihapus."]);
    }

    public function syncPermissions(Request $request, Role $role): JsonResponse
    {
        abort_unless($this->canRole('update'), 403, 'Anda tidak memiliki hak akses Update Role.');

        $validated = $request->validate([
            'permission_ids' => ['nullable', 'array'],
            'permission_ids.*' => ['integer', 'exists:permissions,id'],
        ]);

        $permissionIds = collect($validated['permission_ids'] ?? [])
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        DB::transaction(function () use ($role, $permissionIds) {
            $role->permissions()->sync($permissionIds);
        });

        // Jika PermissionGate / cache dipakai, bersihkan di sini bila ada method-nya
        if (method_exists(PermissionGate::class, 'flush')) {
            PermissionGate::flush();
        }

        $updated = $role->load([
            'permissions:id,module,action,code,name',
            'jobLevels' => fn ($q) => $q->with('department:id,code,name')->withCount('employees'),
        ]);

        return response()->json([
            'message' => "Hak akses pada role {$role->code} berhasil disimpan.",
            'role' => $updated,
        ]);
    }

    public function syncJobLevels(Request $request, Role $role): JsonResponse
    {
        abort_unless($this->canRole('update'), 403, 'Anda tidak memiliki hak akses Update Role.');

        $validated = $request->validate([
            'job_level_ids' => ['nullable', 'array'],
            'job_level_ids.*' => ['integer', 'exists:job_levels,id'],
        ]);

        $role->jobLevels()->sync($validated['job_level_ids'] ?? []);

        $updated = $role->load([
            'permissions:id,module,action,code,name',
            'jobLevels' => fn ($q) => $q->with('department:id,code,name')->withCount('employees'),
        ]);

        $linkedCount = DB::table('job_level_role')->distinct('job_level_id')->count('job_level_id');

        return response()->json([
            'message' => "Tautan departemen & level untuk role {$role->code} berhasil disimpan.",
            'role' => $updated,
            'linked_levels_count' => $linkedCount,
        ]);
    }
}