<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Employee;
use App\Models\JobLevel;
use App\Support\PermissionGate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class EmployeeController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless(PermissionGate::allows('employee', 'view'), 403, 'Anda tidak memiliki hak akses View Karyawan.');

        $search = trim((string) $request->input('q', $request->input('search', '')));
        $status = strtoupper((string) $request->input('status', 'ALL'));
        if (! in_array($status, ['ALL', 'ACTIVE', 'INACTIVE'], true)) {
            $status = 'ALL';
        }

        $departmentId = $request->input('department_id');
        $perPage = (int) $request->input('per_page', 20);
        if (! in_array($perPage, [10, 20, 50, 100], true)) {
            $perPage = 20;
        }

        $query = Employee::query()
            ->with(['department', 'jobLevel'])
            ->orderBy('name');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('nik', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%")
                    ->orWhere('username', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhereHas('jobLevel', fn ($jl) => $jl->where('name', 'like', "%{$search}%"));
            });
        }

        if ($departmentId !== null && $departmentId !== '') {
            $query->where('department_id', (int) $departmentId);
        }

        if ($request->filled('job_level_id')) {
            $query->where('job_level_id', $request->integer('job_level_id'));
        }

        if ($status === 'ACTIVE') {
            $query->where('is_active', true);
        } elseif ($status === 'INACTIVE') {
            $query->where('is_active', false);
        } elseif ($request->has('is_active') && $request->input('is_active') !== '') {
            $query->where('is_active', $request->boolean('is_active'));
        }

        $employees = $query->paginate($perPage)->withQueryString();
        $departments = Department::with(['jobLevels' => fn ($q) => $q->orderBy('tier_rank')->orderBy('name')])
            ->orderBy('name')
            ->get();
        $jobLevels = JobLevel::orderBy('tier_rank')->orderBy('name')->get();

        $stats = [
            'total' => Employee::count(),
            'active' => Employee::where('is_active', true)->count(),
            'inactive' => Employee::where('is_active', false)->count(),
            'with_login' => Employee::where(function ($q) {
                $q->whereNotNull('username')->orWhereNotNull('email');
            })->count(),
            'with_photo' => Employee::whereNotNull('photo_path')
                ->where('photo_path', '!=', '')
                ->count(),
        ];

        return view('pages.master.employees.index', compact(
            'employees',
            'departments',
            'jobLevels',
            'stats',
            'search',
            'status',
            'departmentId',
            'perPage'
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(PermissionGate::allows('employee', 'create'), 403, 'Anda tidak memiliki hak akses Create Karyawan.');

        $this->normalizeLoginInputs($request);

        $validated = $request->validate([
            'nik' => ['required', 'string', 'max:50', Rule::unique('employees', 'nik')],
            'name' => ['required', 'string', 'max:150'],
            'username' => [
                'nullable',
                'string',
                'max:120',
                'regex:/^[A-Za-z0-9._@-]+$/',
                Rule::unique('employees', 'username'),
            ],
            'email' => ['nullable', 'email', 'max:150', Rule::unique('employees', 'email')],
            'password' => ['nullable', 'string', 'min:4', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'birth_date' => ['nullable', 'date'],
            'joined_at' => ['nullable', 'date'],
            'department_id' => ['nullable', 'exists:departments,id'],
            'job_level_id' => ['nullable', 'exists:job_levels,id'],
            'photo' => ['nullable', 'image', 'max:2048'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'username.regex' => 'Username hanya boleh berisi huruf, angka, titik (.), minus (-), underscore (_), atau @.',
        ]);

        $data = $validated;
        $data['is_active'] = $request->boolean('is_active', true);

        if (blank($data['password'] ?? null)) {
            $tempEmployee = new Employee($data);
            $data['password'] = $tempEmployee->defaultPasswordPlain();
        }

        if ($request->hasFile('photo')) {
            $data['photo_path'] = $request->file('photo')->store('employees', 'public');
        }
        unset($data['photo']);

        Employee::create($data);

        return redirect()
            ->route('master.employees.index')
            ->with('toast', [
                'title' => 'Berhasil',
                'message' => 'Data karyawan berhasil ditambahkan.',
            ]);
    }

    public function update(Request $request, Employee $employee): RedirectResponse
    {
        abort_unless(PermissionGate::allows('employee', 'update'), 403, 'Anda tidak memiliki hak akses Update Karyawan.');

        $this->normalizeLoginInputs($request);

        $validated = $request->validate([
            'nik' => ['required', 'string', 'max:50', Rule::unique('employees', 'nik')->ignore($employee->id)],
            'name' => ['required', 'string', 'max:150'],
            'username' => [
                'nullable',
                'string',
                'max:120',
                'regex:/^[A-Za-z0-9._@-]+$/',
                Rule::unique('employees', 'username')->ignore($employee->id),
            ],
            'email' => ['nullable', 'email', 'max:150', Rule::unique('employees', 'email')->ignore($employee->id)],
            'password' => ['nullable', 'string', 'min:4', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'birth_date' => ['nullable', 'date'],
            'joined_at' => ['nullable', 'date'],
            'department_id' => ['nullable', 'exists:departments,id'],
            'job_level_id' => ['nullable', 'exists:job_levels,id'],
            'photo' => ['nullable', 'image', 'max:2048'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'username.regex' => 'Username hanya boleh berisi huruf, angka, titik (.), minus (-), underscore (_), atau @.',
        ]);

        $data = $validated;
        $data['is_active'] = $request->boolean('is_active', false);

        if (blank($data['password'] ?? null)) {
            unset($data['password']);
        }

        if ($request->hasFile('photo')) {
            if ($employee->photo_path && Storage::disk('public')->exists($employee->photo_path)) {
                Storage::disk('public')->delete($employee->photo_path);
            }
            $data['photo_path'] = $request->file('photo')->store('employees', 'public');
        }
        unset($data['photo']);

        $employee->update($data);

        return redirect()
            ->route('master.employees.index')
            ->with('toast', [
                'title' => 'Berhasil',
                'message' => 'Data karyawan berhasil diperbarui.',
            ]);
    }

    public function resetPassword(Employee $employee): RedirectResponse
    {
        abort_unless(PermissionGate::allows('employee', 'update'), 403, 'Anda tidak memiliki hak akses Reset Password Karyawan.');

        $plain = $employee->defaultPasswordPlain();

        $employee->update([
            'password' => $plain,
            'password_reset_at' => now(),
        ]);

        return redirect()
            ->route('master.employees.index')
            ->with('toast', [
                'title' => 'Password Direset',
                'message' => "Password {$employee->username} direset ke {$plain}.",
            ]);
    }

    public function destroy(Employee $employee): RedirectResponse
    {
        abort_unless(PermissionGate::allows('employee', 'delete'), 403, 'Anda tidak memiliki hak akses Delete Karyawan.');

        if ($employee->photo_path && Storage::disk('public')->exists($employee->photo_path)) {
            Storage::disk('public')->delete($employee->photo_path);
        }

        $employee->delete();

        return redirect()
            ->route('master.employees.index')
            ->with('toast', [
                'title' => 'Dihapus',
                'message' => 'Data karyawan berhasil dihapus.',
            ]);
    }

    private function normalizeLoginInputs(Request $request): void
    {
        $request->merge([
            'nik' => $request->filled('nik') ? trim((string) $request->input('nik')) : null,
            'username' => $request->filled('username')
                ? strtolower(trim((string) $request->input('username')))
                : null,
            'email' => $request->filled('email')
                ? strtolower(trim((string) $request->input('email')))
                : null,
        ]);
    }
}