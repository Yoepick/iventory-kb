<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Employee;
use App\Models\JobLevel;
use App\Support\PermissionGate;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\JsonResponse;

class DepartmentController extends Controller
{
    private function canDepartment(string $action): bool
    {
        if (
            PermissionGate::allows('department', $action)
            || PermissionGate::allows('departments', $action)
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
            'view'   => ['menu.departments.view', 'departments.view', 'department.view', 'departments.all', 'department.all', 'menu.master.view'],
            'create' => ['departments.create', 'department.create', 'departments.all', 'department.all'],
            'update' => ['departments.update', 'department.update', 'departments.all', 'department.all'],
            'delete' => ['departments.delete', 'department.delete', 'departments.all', 'department.all'],
            default  => ["departments.{$action}", "department.{$action}", 'departments.all', 'department.all'],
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
        abort_unless($this->canDepartment('view'), 403, 'Anda tidak memiliki hak akses View Departemen.');

        $departments = Department::query()
            ->with([
                'jobLevels' => fn ($q) => $q
                    ->withCount('employees')
                    ->with(['employees:id,nik,name,username,department_id,job_level_id,is_active'])
                    ->orderBy('tier_rank')
                    ->orderBy('code'),
            ])
            ->orderBy('code')
            ->get();

        $employees = Employee::query()
            ->with(['department:id,code,name', 'jobLevel:id,code,name,tier_rank'])
            ->orderBy('name')
            ->get(['id', 'nik', 'name', 'username', 'department_id', 'job_level_id', 'is_active']);

        $stats = [
            'dept_total' => $departments->count(),
            'dept_active' => $departments->where('is_active', true)->count(),
            'level_total' => $departments->sum(fn ($d) => $d->jobLevels->count()),
            'level_active' => $departments->sum(fn ($d) => $d->jobLevels->where('is_active', true)->count()),
        ];

        $abilities = [
            'view'   => true,
            'create' => $this->canDepartment('create'),
            'update' => $this->canDepartment('update'),
            'delete' => $this->canDepartment('delete'),
        ];

        return view('pages.master.departments.index', compact('departments', 'employees', 'stats', 'abilities'));
    }

    public function storeDepartment(Request $request): RedirectResponse
    {
        abort_unless($this->canDepartment('create'), 403, 'Anda tidak memiliki hak akses Create Departemen.');

        $data = $request->validate([
            'code' => ['required', 'string', 'max:32', 'alpha_dash', 'unique:departments,code'],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        Department::create([
            'code' => strtoupper($data['code']),
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()
            ->route('master.departments.index', ['tab' => 'departments'])
            ->with('toast', ['title' => 'Departemen Tersimpan', 'message' => 'Data departemen baru berhasil ditambahkan.']);
    }

    public function updateDepartment(Request $request, Department $department): RedirectResponse
    {
        abort_unless($this->canDepartment('update'), 403, 'Anda tidak memiliki hak akses Update Departemen.');

        $data = $request->validate([
            'code' => ['required', 'string', 'max:32', 'alpha_dash', Rule::unique('departments', 'code')->ignore($department->id)],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $department->update([
            'code' => strtoupper($data['code']),
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'is_active' => $request->boolean('is_active'),
        ]);

        return redirect()
            ->route('master.departments.index', ['tab' => 'departments'])
            ->with('toast', ['title' => 'Departemen Diperbarui', 'message' => "Departemen {$department->code} berhasil diupdate."]);
    }

    public function destroyDepartment(Department $department): RedirectResponse
    {
        abort_unless($this->canDepartment('delete'), 403, 'Anda tidak memiliki hak akses Delete Departemen.');

        try {
            $code = $department->code;
            $department->delete();

            return redirect()
                ->route('master.departments.index', ['tab' => 'departments'])
                ->with('toast', ['title' => 'Departemen Dihapus', 'message' => "Departemen {$code} telah dihapus."]);
        } catch (QueryException) {
            return redirect()
                ->route('master.departments.index', ['tab' => 'departments'])
                ->withErrors(['department' => "Departemen {$department->code} masih memiliki level jabatan terkait."]);
        }
    }

    public function storeJobLevel(Request $request): RedirectResponse
    {
        abort_unless($this->canDepartment('create'), 403, 'Anda tidak memiliki hak akses Create Level Jabatan.');

        $data = $request->validate([
            'department_id' => ['required', 'exists:departments,id'],
            'code' => [
                'required',
                'string',
                'max:32',
                'alpha_dash',
                Rule::unique('job_levels', 'code')->where(fn ($q) => $q->where('department_id', $request->input('department_id'))),
            ],
            'name' => ['required', 'string', 'max:120'],
            'tier_rank' => ['required', 'integer', 'min:1', 'max:999'],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        JobLevel::create([
            'department_id' => (int) $data['department_id'],
            'code' => strtoupper($data['code']),
            'name' => $data['name'],
            'tier_rank' => $data['tier_rank'],
            'description' => $data['description'] ?? null,
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()
            ->route('master.departments.index', ['tab' => 'levels'])
            ->with('toast', ['title' => 'Level Jabatan Tersimpan', 'message' => 'Level jabatan baru berhasil ditautkan ke departemen.']);
    }

    public function updateJobLevel(Request $request, JobLevel $jobLevel): RedirectResponse
    {
        abort_unless($this->canDepartment('update'), 403, 'Anda tidak memiliki hak akses Update Level Jabatan.');

        $data = $request->validate([
            'department_id' => ['required', 'exists:departments,id'],
            'code' => [
                'required',
                'string',
                'max:32',
                'alpha_dash',
                Rule::unique('job_levels', 'code')
                    ->where(fn ($q) => $q->where('department_id', $request->input('department_id')))
                    ->ignore($jobLevel->id),
            ],
            'name' => ['required', 'string', 'max:120'],
            'tier_rank' => ['required', 'integer', 'min:1', 'max:999'],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $jobLevel->update([
            'department_id' => (int) $data['department_id'],
            'code' => strtoupper($data['code']),
            'name' => $data['name'],
            'tier_rank' => $data['tier_rank'],
            'description' => $data['description'] ?? null,
            'is_active' => $request->boolean('is_active'),
        ]);

        return redirect()
            ->route('master.departments.index', ['tab' => 'levels'])
            ->with('toast', ['title' => 'Level Jabatan Diperbarui', 'message' => "Level {$jobLevel->code} berhasil diupdate."]);
    }

    public function destroyJobLevel(JobLevel $jobLevel): RedirectResponse
    {
        abort_unless($this->canDepartment('delete'), 403, 'Anda tidak memiliki hak akses Delete Level Jabatan.');

        $code = $jobLevel->code;
        $jobLevel->delete();

        return redirect()
            ->route('master.departments.index', ['tab' => 'levels'])
            ->with('toast', ['title' => 'Level Jabatan Dihapus', 'message' => "Level {$code} telah dihapus."]);
    }

    public function syncLevelEmployees(Request $request, JobLevel $level): JsonResponse
    {
        abort_unless($this->canDepartment('update'), 403, 'Anda tidak memiliki hak akses Update Karyawan Level.');

        $validated = $request->validate([
            'employee_ids' => ['nullable', 'array'],
            'employee_ids.*' => ['integer', 'exists:employees,id'],
            'detached_ids' => ['nullable', 'array'],
            'detached_ids.*' => ['integer', 'exists:employees,id'],
            'mode' => ['nullable', 'in:replace,add'],
        ]);

        $selectedIds = collect($validated['employee_ids'] ?? [])
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        $detachedIds = collect($validated['detached_ids'] ?? [])
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->diff($selectedIds)
            ->values();

        $mode = $validated['mode'] ?? 'replace';

        DB::transaction(function () use ($level, $selectedIds, $detachedIds, $mode) {
            if ($mode === 'replace') {
                Employee::where('job_level_id', $level->id)
                    ->when($selectedIds->isNotEmpty(), fn ($q) => $q->whereNotIn('id', $selectedIds))
                    ->update(['job_level_id' => null]);
            } elseif ($detachedIds->isNotEmpty()) {
                Employee::where('job_level_id', $level->id)
                    ->whereIn('id', $detachedIds)
                    ->update(['job_level_id' => null]);
            }

            if ($selectedIds->isNotEmpty()) {
                Employee::whereIn('id', $selectedIds)->update([
                    'department_id' => $level->department_id,
                    'job_level_id' => $level->id,
                ]);
            }
        });

        $departments = Department::query()
            ->with([
                'jobLevels' => fn ($q) => $q
                    ->withCount('employees')
                    ->with(['employees:id,nik,name,username,department_id,job_level_id,is_active'])
                    ->orderBy('tier_rank')
                    ->orderBy('code'),
            ])
            ->orderBy('code')
            ->get();

        $employees = Employee::query()
            ->with(['department:id,code,name', 'jobLevel:id,code,name,tier_rank'])
            ->orderBy('name')
            ->get(['id', 'nik', 'name', 'username', 'department_id', 'job_level_id', 'is_active']);

        return response()->json([
            'message' => "Tautan karyawan pada {$level->code} diperbarui (assign lama otomatis terlepas).",
            'departments' => $departments,
            'employees' => $employees,
        ]);
    }
}