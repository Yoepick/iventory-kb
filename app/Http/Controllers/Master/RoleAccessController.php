<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\JobLevel;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RoleAccessController extends Controller
{
    public function index(): View
    {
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

        return view('pages.master.roles.index', compact('roles', 'permissions', 'departments', 'stats'));
    }

    public function store(Request $request): RedirectResponse
    {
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
        $code = $role->code;
        $role->delete();

        return back()->with('toast', ['title' => 'Terhapus', 'message' => "Role {$code} berhasil dihapus."]);
    }

    public function syncPermissions(Request $request, Role $role): JsonResponse
    {
        $validated = $request->validate([
            'permission_ids' => ['nullable', 'array'],
            'permission_ids.*' => ['integer', 'exists:permissions,id'],
        ]);

        $role->permissions()->sync($validated['permission_ids'] ?? []);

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