<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Warehouse;
use App\Support\PermissionGate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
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

        $roles =$this->loadAllRoles();

        $permissions = Permission::query()
            ->orderBy('module')
            ->orderBy('action')
            ->get(['id', 'module', 'action', 'code', 'name']);

        $departments =$this->loadAllDepartments();

        $warehouses = Warehouse::query()
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'is_mrp_included']);

        $workCenters = collect();
        if (Schema::hasTable('work_centers')) {
            $wcQuery = DB::table('work_centers');
            if (Schema::hasColumn('work_centers', 'is_active')) {
                $wcQuery->where('is_active', 1);
            }
            $workCenters =$wcQuery
                ->orderBy('code')
                ->get(['id', 'code', 'name'])
                ->map(fn ($row) => [
                    'id'   => (int) $row->id,
                    'code' => (string) $row->code,
                    'name' => (string) $row->name,
                ])
                ->values();
        }

        $stats = [
            'role_total'       => $roles->count(),
            'role_active'      => $roles->where('is_active', true)->count(),
            'permission_total' => $permissions->count(),
            'linked_levels'    => DB::table('job_level_role')->distinct('job_level_id')->count('job_level_id'),
        ];

        $abilities = [
            'view'   => true,
            'create' => $this->canRole('create'),
            'update' => $this->canRole('update'),
            'delete' => $this->canRole('delete'),
        ];

        return view('pages.master.roles.index', compact(
            'roles',
            'permissions',
            'departments',
            'warehouses',
            'workCenters',
            'stats',
            'abilities'
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->canRole('create'), 403, 'Anda tidak memiliki hak akses Create Role.');

        $validated =$request->validate([
            'code'        => ['required', 'string', 'max:40', 'unique:roles,code'],
            'name'        => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string'],
        ]);

        Role::create([
            'code'        => strtoupper(trim($validated['code'])),
            'name'        => trim($validated['name']),
            'description' => $validated['description'] ?? null,
            'is_active'   => $request->boolean('is_active'),
        ]);

        return back()->with('toast', ['title' => 'Berhasil', 'message' => 'Role baru berhasil ditambahkan.']);
    }

    public function update(Request $request, Role$role): RedirectResponse
    {
        abort_unless($this->canRole('update'), 403, 'Anda tidak memiliki hak akses Update Role.');

        $validated =$request->validate([
            'code'        => ['required', 'string', 'max:40', Rule::unique('roles', 'code')->ignore($role->id)],
            'name'        => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string'],
        ]);

        $role->update([
            'code'        => strtoupper(trim($validated['code'])),
            'name'        => trim($validated['name']),
            'description' => $validated['description'] ?? null,
            'is_active'   => $request->boolean('is_active'),
        ]);

        return back()->with('toast', ['title' => 'Berhasil', 'message' => "Role {$role->code} berhasil diperbarui."]);
    }

    public function destroy(Role $role): RedirectResponse
    {
        abort_unless($this->canRole('delete'), 403, 'Anda tidak memiliki hak akses Delete Role.');

        if (DB::table('job_level_role')->where('role_id', $role->id)->exists()) {
            return back()->withErrors([
                'role' => "Role {$role->code} masih tertaut ke departemen/level jabatan. Lepas tautan terlebih dahulu.",
            ]);
        }

        $code =$role->code;
        DB::transaction(function () use ($role) {
            if (Schema::hasTable('role_work_centers')) {
                DB::table('role_work_centers')->where('role_id', $role->id)->delete();
            }
            $role->delete();
        });

        return back()->with('toast', ['title' => 'Terhapus', 'message' => "Role {$code} berhasil dihapus."]);
    }

    public function syncPermissions(Request $request, Role$role): JsonResponse
    {
        abort_unless($this->canRole('update'), 403, 'Anda tidak memiliki hak akses Update Role.');

        $validated =$request->validate([
            'permission_ids'   => ['nullable', 'array'],
            'permission_ids.*' => ['integer', 'exists:permissions,id'],
        ]);

        $rawIds = collect($validated['permission_ids'] ?? [])
            ->map(fn ($id) => (int)$id)
            ->filter(fn ($id) =>$id > 0)
            ->unique()
            ->values();

        $permissionIds = $this->normalizePermissionIds($rawIds->all());

        DB::transaction(function () use ($role,$permissionIds) {
            $role->permissions()->sync($permissionIds);
        });

        if (method_exists(PermissionGate::class, 'flush')) {
            PermissionGate::flush();
        }

        $allRoles = $this->loadAllRoles();$updated = $allRoles->firstWhere('id',$role->id) ?? $this->loadRoleRelations($role);

        return response()->json([
            'message' => "Hak akses pada role {$role->code} berhasil disimpan.",
            'role'    => $updated,
            'roles'   => $allRoles,
        ]);
    }

    public function syncJobLevels(Request $request, Role$role): JsonResponse
    {
        abort_unless($this->canRole('update'), 403, 'Anda tidak memiliki hak akses Update Role.');

        $validated =$request->validate([
            'job_level_ids'   => ['nullable', 'array'],
            'job_level_ids.*' => ['integer', 'exists:job_levels,id'],
        ]);

        $jobLevelIds = collect($validated['job_level_ids'] ?? [])
            ->map(fn ($id) => (int)$id)
            ->filter(fn ($id) =>$id > 0)
            ->unique()
            ->values()
            ->all();

        if (! empty($jobLevelIds)) {$conflicts = DB::table('job_level_role as jlr')
                ->join('roles as r', 'r.id', '=', 'jlr.role_id')
                ->join('job_levels as jl', 'jl.id', '=', 'jlr.job_level_id')
                ->leftJoin('departments as d', 'd.id', '=', 'jl.department_id')
                ->whereIn('jlr.job_level_id', $jobLevelIds)
                ->where('jlr.role_id', '!=', $role->id)
                ->select([
                    'jlr.job_level_id',
                    'r.code as role_code',
                    'r.name as role_name',
                    'jl.code as level_code',
                    'jl.name as level_name',
                    'd.code as dept_code',
                ])
                ->get();

            if ($conflicts->isNotEmpty()) {
                $summary =$conflicts
                    ->map(fn ($c) => "{$c->dept_code}/{$c->level_code} sudah dipakai role {$c->role_code}")
                    ->implode('; ');

                return response()->json([
                    'message'   => "Gagal menyimpan: {$summary}. Lepas dulu dari role tersebut atau pilih level lain.",
                    'conflicts' => $conflicts,
                ], 422);
            }
        }

        DB::transaction(function () use ($role,$jobLevelIds) {
            $role->jobLevels()->sync($jobLevelIds);
        });

        if (method_exists(PermissionGate::class, 'flush')) {
            PermissionGate::flush();
        }

        $allRoles =$this->loadAllRoles();
        $updated =$allRoles->firstWhere('id', $role->id) ?? $this->loadRoleRelations($role);$linkedCount = DB::table('job_level_role')->distinct('job_level_id')->count('job_level_id');

        return response()->json([
            'message'             => "Tautan departemen & level untuk role {$role->code} berhasil disimpan.",
            'role'                => $updated,
            'roles'               => $allRoles,
            'linked_levels_count' => $linkedCount,
        ]);
    }

    public function syncWarehouses(Request $request, Role$role): JsonResponse
    {
        abort_unless($this->canRole('update'), 403, 'Anda tidak memiliki hak akses Update Role.');

        $validated =$request->validate([
            'warehouse_ids'   => ['nullable', 'array'],
            'warehouse_ids.*' => ['integer', 'exists:warehouses,id'],
        ]);

        $warehouseIds = collect($validated['warehouse_ids'] ?? [])
            ->map(fn ($id) => (int)$id)
            ->filter(fn ($id) =>$id > 0)
            ->unique()
            ->values()
            ->all();

        DB::transaction(function () use ($role,$warehouseIds) {
            $role->warehouses()->sync($warehouseIds);
        });

        if (method_exists(PermissionGate::class, 'flush')) {
            PermissionGate::flush();
        }

        $allRoles = $this->loadAllRoles();$updated = $allRoles->firstWhere('id',$role->id) ?? $this->loadRoleRelations($role);

        return response()->json([
            'message' => "Akses gudang untuk role {$role->code} berhasil disimpan.",
            'role'    => $updated,
            'roles'   => $allRoles,
        ]);
    }

    public function syncWorkCenters(Request $request, Role$role): JsonResponse
    {
        abort_unless($this->canRole('update'), 403, 'Anda tidak memiliki hak akses Update Role.');

        $validated =$request->validate([
            'work_center_ids'      => ['nullable', 'array'],
            'work_center_ids.*'    => ['integer', 'exists:work_centers,id'],
            'can_record_wip_ids'   => ['nullable', 'array'],
            'can_record_wip_ids.*' => ['integer', 'exists:work_centers,id'],
        ]);

        $selectedIds = collect($validated['work_center_ids'] ?? [])
            ->map(fn ($id) => (int)$id)
            ->filter(fn ($id) =>$id > 0)
            ->unique()
            ->values();

        $recordSet = collect($validated['can_record_wip_ids'] ?? [])
            ->map(fn ($id) => (int)$id)
            ->intersect($selectedIds)
            ->flip();

        if (Schema::hasTable('role_work_centers')) {
            DB::transaction(function () use ($role, $selectedIds,$recordSet) {
                DB::table('role_work_centers')
                    ->where('role_id', $role->id)
                    ->when($selectedIds->isNotEmpty(), fn ($q) => $q->whereNotIn('work_center_id',$selectedIds))
                    ->delete();

                $now = now();
                foreach ($selectedIds as$wcId) {
                    DB::table('role_work_centers')->updateOrInsert(
                        ['role_id' => $role->id, 'work_center_id' =>$wcId],
                        [
                            'can_record_wip' => $recordSet->has($wcId) ? 1 : 0,
                            'updated_at'     =>$now,
                            'created_at'     => $now,
                        ]
                    );
                }
            });
        }

        if (method_exists(PermissionGate::class, 'flush')) {
            PermissionGate::flush();
        }

        $allRoles = $this->loadAllRoles();$updated = $allRoles->firstWhere('id',$role->id) ?? $this->loadRoleRelations($role);

        return response()->json([
            'message' => "Akses lini / work center untuk role {$role->code} berhasil disimpan.",
            'role'    => $updated,
            'roles'   => $allRoles,
        ]);
    }

    private function normalizePermissionIds(array $ids): array
    {
        $idSet = array_flip(array_map('intval',$ids));
        if (empty($idSet)) {
            return [];
        }

        $allPerms = Permission::query()
            ->whereIn('id', array_keys($idSet))
            ->get(['id', 'module', 'action', 'code']);

        $byCode = [];
        foreach ($allPerms as$perm) {
            $key = strtolower(trim((string)$perm->code));
            if ($key !== '' && isset($byCode[$key])) {
                unset($idSet[(int)$perm->id]);
                continue;
            }
            $byCode[$key] = (int)$perm->id;
        }

        $grouped = [];
        foreach ($allPerms as$perm) {
            $pid = (int)$perm->id;
            if (! isset($idSet[$pid])) {
                continue;
            }
            $code = strtolower((string)$perm->code);
            $mod = strtolower((string)$perm->module);
            if (str_starts_with($mod, 'menu_') || str_starts_with($code, 'menu.')) {
                continue;
            }$modKey = ($mod === 'master' && str_contains($code, '.'))
                ? explode('.', $code)[0]
                :$mod;

            $grouped[$modKey][] =$perm;
        }

        $standardActions = ['VIEW', 'CREATE', 'UPDATE', 'DELETE', 'APPROVE', 'APPROVAL', 'CREATE_APPROVE'];
        foreach ($grouped as $perms) {$hasAll = collect($perms)->contains(function ($p) {
                $act = strtoupper(trim((string)$p->action));
                $code = strtolower((string)$p->code);

                return $act === 'ALL' || str_ends_with($code, '.all');
            });

            if (! $hasAll) {
                continue;
            }

            foreach ($perms as $p) {$act = strtoupper(trim((string) $p->action));$code = strtolower((string) $p->code);$isAll = $act === 'ALL' || str_ends_with($code, '.all');

                if (! $isAll && in_array($act,$standardActions, true)) {
                    unset($idSet[(int)$p->id]);
                }
            }
        }

        return array_values(array_map('intval', array_keys($idSet)));
    }

    private function loadAllDepartments()
    {
        return Department::query()
            ->with([
                'jobLevels' => fn ($q) =>$q
                    ->withCount('employees')
                    ->orderBy('tier_rank')
                    ->orderBy('code'),
            ])
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'is_active']);
    }

    private function attachWorkCentersToRoles($roles)
    {
        $roleList = collect($roles);
        if ($roleList->isEmpty()) {
            return $roleList;
        }

        if (! Schema::hasTable('role_work_centers') || ! Schema::hasTable('work_centers')) {
            return $roleList->map(function ($role) {$role->setAttribute('work_centers', []);
                return $role;
            });
        }

        $roleIds = $roleList->pluck('id')->map(fn ($id) => (int) $id)->all();$rows = DB::table('role_work_centers as rwc')
            ->join('work_centers as wc', 'wc.id', '=', 'rwc.work_center_id')
            ->whereIn('rwc.role_id', $roleIds)
            ->orderBy('wc.code')
            ->select([
                'rwc.role_id',
                'wc.id',
                'wc.code',
                'wc.name',
                'rwc.can_record_wip',
            ])
            ->get()
            ->groupBy('role_id');

        return $roleList->map(function ($role) use ($rows) {$items = collect($rows->get($role->id, []))
                ->map(fn ($row) => [
                    'id'             => (int) $row->id,
                    'code'           => (string) $row->code,
                    'name'           => (string) $row->name,
                    'can_record_wip' => (bool) $row->can_record_wip,
                ])
                ->values()
                ->all();

            $role->setAttribute('work_centers',$items);
            return $role;
        });
    }

    private function loadAllRoles()
    {
        $roles = Role::query()
            ->with([
                'permissions' => fn ($q) =>$q
                    ->select('permissions.id', 'module', 'action', 'code', 'name')
                    ->orderBy('module')
                    ->orderBy('action'),
                'jobLevels' => fn ($q) =>$q
                    ->with('department:id,code,name')
                    ->withCount('employees')
                    ->orderBy('department_id')
                    ->orderBy('tier_rank'),
                'warehouses' => fn ($q) =>$q
                    ->select('warehouses.id', 'code', 'name', 'is_mrp_included')
                    ->orderBy('code'),
            ])
            ->orderBy('code')
            ->get();

        return $this->attachWorkCentersToRoles($roles)->values();
    }

    private function loadRoleRelations(Role $role): Role
    {
        $role->load([
            'permissions' => fn ($q) =>$q
                ->select('permissions.id', 'module', 'action', 'code', 'name')
                ->orderBy('module')
                ->orderBy('action'),
            'jobLevels' => fn ($q) =>$q
                ->with('department:id,code,name')
                ->withCount('employees')
                ->orderBy('department_id')
                ->orderBy('tier_rank'),
            'warehouses' => fn ($q) =>$q
                ->select('warehouses.id', 'code', 'name', 'is_mrp_included')
                ->orderBy('code'),
        ]);

        return $this->attachWorkCentersToRoles(collect([$role]))->first();
    }
}