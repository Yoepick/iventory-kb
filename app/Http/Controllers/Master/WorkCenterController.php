<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Employee;
use App\Models\WorkCenter;
use App\Support\PermissionGate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class WorkCenterController extends Controller
{
    private function canWorkCenter(string $action): bool
    {
        if (
            PermissionGate::allows('work_center', $action)
            || PermissionGate::allows('work_centers', $action)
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
            'view'   => ['menu.work_centers.view', 'work_centers.view', 'work_center.view', 'work_centers.all', 'work_center.all', 'menu.master.view'],
            'create' => ['work_centers.create', 'work_center.create', 'work_centers.all', 'work_center.all'],
            'update' => ['work_centers.update', 'work_center.update', 'work_centers.all', 'work_center.all'],
            'delete' => ['work_centers.delete', 'work_center.delete', 'work_centers.all', 'work_center.all'],
            default  => ["work_centers.{$action}", "work_center.{$action}", 'work_centers.all', 'work_center.all'],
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
        abort_unless($this->canWorkCenter('view'), 403, 'Anda tidak memiliki hak akses View Work Center.');

        $search = trim((string) $request->get('q', ''));

        $workCenters = WorkCenter::query()
            ->with('department')
            ->when($search !== '', function ($q) use ($search) {
                $q->where('code', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%");
            })
            ->orderBy('code')
            ->paginate(20)
            ->withQueryString();

        $departments = Department::orderBy('name')->get();

        $stats = [
            'total' => WorkCenter::count(),
            'active' => WorkCenter::where('is_active', true)->count(),
            'capacity_hour' => (float) WorkCenter::where('is_active', true)->sum('capacity_per_hour'),
        ];

        $abilities = [
            'view'   => true,
            'create' => $this->canWorkCenter('create'),
            'update' => $this->canWorkCenter('update'),
            'delete' => $this->canWorkCenter('delete'),
        ];

        return view('pages.master.work-centers.index', compact('workCenters', 'departments', 'search', 'stats', 'abilities'));
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->canWorkCenter('create'), 403, 'Anda tidak memiliki hak akses Create Work Center.');

        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'unique:work_centers,code'],
            'name' => ['required', 'string', 'max:120'],
            'department_id' => ['nullable', 'exists:departments,id'],
            'capacity_per_hour' => ['required', 'numeric', 'min:0'],
            'capacity_unit' => ['required', 'string', 'max:20'],
            'shift_hours' => ['required', 'numeric', 'min:1', 'max:24'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $data['code'] = strtoupper(trim($data['code']));
        $data['capacity_unit'] = strtoupper(trim($data['capacity_unit']));
        $data['is_active'] = $request->boolean('is_active', true);

        WorkCenter::create($data);

        return back()->with('toast', ['title' => 'Tersimpan', 'message' => "Work Center {$data['code']} ditambahkan."]);
    }

    public function update(Request $request, WorkCenter $workCenter): RedirectResponse
    {
        abort_unless($this->canWorkCenter('update'), 403, 'Anda tidak memiliki hak akses Update Work Center.');

        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', Rule::unique('work_centers', 'code')->ignore($workCenter->id)],
            'name' => ['required', 'string', 'max:120'],
            'department_id' => ['nullable', 'exists:departments,id'],
            'capacity_per_hour' => ['required', 'numeric', 'min:0'],
            'capacity_unit' => ['required', 'string', 'max:20'],
            'shift_hours' => ['required', 'numeric', 'min:1', 'max:24'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $data['code'] = strtoupper(trim($data['code']));
        $data['capacity_unit'] = strtoupper(trim($data['capacity_unit']));
        $data['is_active'] = $request->boolean('is_active', false);

        $workCenter->update($data);

        return back()->with('toast', ['title' => 'Diperbarui', 'message' => "Work Center {$workCenter->code} diperbarui."]);
    }

    public function destroy(WorkCenter $workCenter): RedirectResponse
    {
        abort_unless($this->canWorkCenter('delete'), 403, 'Anda tidak memiliki hak akses Delete Work Center.');

        $workCenter->delete();

        return back()->with('toast', ['title' => 'Dihapus', 'message' => "Work Center {$workCenter->code} dihapus."]);
    }
}