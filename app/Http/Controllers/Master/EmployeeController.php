<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Employee;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class EmployeeController extends Controller
{
    public function index(Request $request): View
    {
        $status = strtoupper((string) $request->query('status', 'ALL'));
        $departmentId = $request->query('department_id');
        $search = trim((string) $request->query('q', ''));
        $perPage = (int) $request->query('per_page', 10);
        $perPage = in_array($perPage, [10, 25, 50, 100], true) ? $perPage : 10;

        $query = Employee::query()
            ->with([
                'department:id,code,name,is_active',
                'jobLevel:id,department_id,code,name,tier_rank,is_active',
            ])
            ->when($status === 'ACTIVE', fn ($q) => $q->where('is_active', true))
            ->when($status === 'INACTIVE', fn ($q) => $q->where('is_active', false))
            ->when($departmentId, fn ($q) => $q->where('department_id', $departmentId))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('nik', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%")
                        ->orWhere('username', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhereHas('department', fn ($d) => $d->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%"))
                        ->orWhereHas('jobLevel', fn ($l) => $l->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%"));
                });
            })
            ->orderByDesc('id');

        $employees = $query->paginate($perPage)->withQueryString();

        $departments = Department::query()
            ->with(['jobLevels' => fn ($q) => $q->orderBy('tier_rank')->orderBy('code')])
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'is_active']);

        $stats = [
            'total' => Employee::count(),
            'active' => Employee::where('is_active', true)->count(),
            'inactive' => Employee::where('is_active', false)->count(),
            'with_photo' => Employee::whereNotNull('photo_path')->count(),
        ];

        return view('pages.master.employees.index', compact(
            'employees', 'departments', 'stats', 'status', 'departmentId', 'search', 'perPage'
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatePayload($request, null, true);

        if ($request->hasFile('photo')) {
            $data['photo_path'] = $request->file('photo')->store('employees', 'public');
        }

        $data['password'] = Hash::make($data['password']);
        $data['is_active'] = $request->boolean('is_active');
        unset($data['photo']);

        Employee::create($data);

        return redirect()
            ->route('master.employees.index')
            ->with('toast', ['title' => 'Berhasil', 'message' => 'Data karyawan berhasil ditambahkan.']);
    }

    public function update(Request $request, Employee $employee): RedirectResponse
    {
        $data = $this->validatePayload($request, $employee, false);

        if ($request->hasFile('photo')) {
            if ($employee->photo_path) {
                Storage::disk('public')->delete($employee->photo_path);
            }
            $data['photo_path'] = $request->file('photo')->store('employees', 'public');
        }

        if (!empty($data['password'])) {
            $data['password'] = Hash::make($data['password']);
        } else {
            unset($data['password']);
        }

        $data['is_active'] = $request->boolean('is_active');
        unset($data['photo']);

        $employee->update($data);

        return back()->with('toast', ['title' => 'Berhasil', 'message' => 'Data karyawan berhasil diperbarui.']);
    }

    public function resetPassword(Employee $employee): RedirectResponse
    {
        $defaultPlain = $employee->defaultPasswordPlain();

        $employee->update([
            'password' => Hash::make($defaultPlain),
            'password_reset_at' => now(),
        ]);

        return back()->with('toast', [
            'title' => 'Password Direset',
            'message' => "Password {$employee->username} direset ke default {$defaultPlain} (DDMMYYYY).",
        ]);
    }

    public function destroy(Employee $employee): RedirectResponse
    {
        if ($employee->photo_path) {
            Storage::disk('public')->delete($employee->photo_path);
        }

        $employee->delete();

        return back()->with('toast', ['title' => 'Dihapus', 'message' => 'Data karyawan berhasil dihapus.']);
    }

    private function validatePayload(Request $request, ?Employee $employee, bool $requirePassword): array
    {
        $rules = [
            'nik' => ['required', 'string', 'max:32', Rule::unique('employees', 'nik')->ignore($employee?->id)],
            'name' => ['required', 'string', 'max:120'],
            'username' => ['required', 'string', 'max:64', 'alpha_dash', Rule::unique('employees', 'username')->ignore($employee?->id)],
            'password' => [$requirePassword ? 'required' : 'nullable', 'string', 'min:6', 'max:100'],
            'email' => ['nullable', 'email', 'max:120'],
            'phone' => ['nullable', 'string', 'max:32'],
            'birth_date' => ['nullable', 'date'],
            'joined_at' => ['nullable', 'date'],
            'department_id' => ['required', 'integer', 'exists:departments,id'],
            'job_level_id' => [
                'required',
                'integer',
                Rule::exists('job_levels', 'id')->where(fn ($q) => $q->where('department_id', $request->input('department_id'))),
            ],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'is_active' => ['nullable', 'boolean'],
        ];

        $validated = $request->validate($rules, [
            'job_level_id.exists' => 'Level jabatan tidak sesuai dengan departemen yang dipilih.',
        ]);

        if (!empty($validated['birth_date'])) {
            $validated['birth_date'] = Carbon::parse($validated['birth_date'])->format('Y-m-d');
        }

        return $validated;
    }
}