<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\AlertRoutingRule;
use App\Models\Employee;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class AlertRoutingController extends Controller
{
    public const EVENT_CATALOG = [
        'SALES_ORDER' => [
            'SO_SUBMITTED',
            'SO_APPROVED',
            'SO_REJECTED',
        ],
        'PPIC' => [
            'SO_STOCK_RESERVED',
            'SO_SHORTAGE_PR_CREATED',
            'WO_SCHEDULED',
        ],
        'WAREHOUSE' => [
            'MATERIAL_ISSUE_REQUESTED',
            'MATERIAL_ISSUE_APPROVED',
        ],
        'PRODUCTION' => [
            'WO_COMPLETED_FOR_QC',
            'WIP_HIGH_SCRAP',
        ],
        'QC' => [
            'QC_PASSED_READY_FG',
            'QC_PARTIAL_RELEASE',
            'QC_BATCH_HOLD',
            'QC_BATCH_REJECT',
        ],
    ];

    public function index(Request $request): View|JsonResponse
    {
        $this->authorizeAccess();

        $module     = strtoupper(trim((string) $request->query('module', '')));
        $eventType  = strtoupper(trim((string) $request->query('event_type', '')));
        $targetType = strtoupper(trim((string) $request->query('target_type', '')));
        $status     = trim((string) $request->query('status', ''));
        $search     = trim((string) $request->query('q', ''));

        $allowedPerPage = [10, 20, 50, 100];
        $perPage = (int) $request->query('per_page', 20);
        if (! in_array($perPage, $allowedPerPage, true)) {
            $perPage = 20;
        }

        $rules = AlertRoutingRule::query()
            ->with(['role', 'employee', 'workCenter'])
            ->when($module !== '', fn ($q) => $q->where('module', $module))
            ->when($eventType !== '', fn ($q) => $q->where('event_type', $eventType))
            ->when(in_array($targetType, ['ROLE', 'PERMISSION', 'EMPLOYEE'], true), fn ($q) => $q->where('target_type', $targetType))
            ->when($status === 'active', fn ($q) => $q->where('is_active', 1))
            ->when($status === 'inactive', fn ($q) => $q->where('is_active', 0))
            ->when($search !== '', fn ($q) => $q->where(function ($sub) use ($search) {
                $sub->where('event_type', 'like', "%{$search}%")
                    ->orWhere('permission_code', 'like', "%{$search}%")
                    ->orWhere('notes', 'like', "%{$search}%");
            }))
            ->orderBy('module')
            ->orderBy('event_type')
            ->orderBy('id')
            ->paginate($perPage)
            ->onEachSide(1)
            ->withQueryString();

        $roles = Schema::hasTable('roles')
            ? DB::table('roles')->orderBy('code')->get(['id', 'code', 'name'])
            : collect();

        $permissions = Schema::hasTable('permissions')
            ? DB::table('permissions')->orderBy('code')->get(['code'])
            : collect();

        $employees = Schema::hasTable('employees')
            ? DB::table('employees')->orderBy('name')->get(['id', 'name', 'email'])
            : collect();

        $workCenters = Schema::hasTable('work_centers')
            ? DB::table('work_centers')->orderBy('code')->get(['id', 'code', 'name'])
            : collect();

        $eventCatalog = self::EVENT_CATALOG;

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'html_table'   => view('pages.master.alert-routing._table', compact('rules', 'allowedPerPage', 'perPage'))->render(),
                'current_page' => $rules->currentPage(),
                'last_page'    => $rules->lastPage(),
                'total'        => $rules->total(),
            ]);
        }

        return view('pages.master.alert-routing.index', compact(
            'rules',
            'roles',
            'permissions',
            'employees',
            'workCenters',
            'eventCatalog',
            'module',
            'eventType',
            'targetType',
            'status',
            'search',
            'allowedPerPage',
            'perPage'
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeAccess();

        $validated = $request->validate([
            'module'          => ['required', 'string', 'max:50'],
            'event_type'      => ['required', 'string', 'max:80'],
            'target_type'     => ['required', 'in:ROLE,PERMISSION,EMPLOYEE'],
            'role_id'         => ['nullable', 'integer', 'required_if:target_type,ROLE'],
            'permission_code' => ['nullable', 'string', 'max:100', 'required_if:target_type,PERMISSION'],
            'employee_id'     => ['nullable', 'integer', 'required_if:target_type,EMPLOYEE'],
            'work_center_id'  => ['nullable', 'integer'],
            'notify_actor'    => ['nullable', 'boolean'],
            'is_active'       => ['nullable', 'boolean'],
            'notes'           => ['nullable', 'string', 'max:1000'],
        ]);

        $targetType = strtoupper(trim($validated['target_type']));

        AlertRoutingRule::create([
            'module'          => strtoupper(trim($validated['module'])),
            'event_type'      => strtoupper(trim($validated['event_type'])),
            'target_type'     => $targetType,
            'role_id'         => $targetType === 'ROLE' ? (int) ($validated['role_id'] ?? 0) : null,
            'permission_code' => $targetType === 'PERMISSION' ? strtolower(trim((string) ($validated['permission_code'] ?? ''))) : null,
            'employee_id'     => $targetType === 'EMPLOYEE' ? (int) ($validated['employee_id'] ?? 0) : null,
            'work_center_id'  => ! empty($validated['work_center_id']) ? (int) $validated['work_center_id'] : null,
            'notify_actor'    => $request->boolean('notify_actor'),
            'is_active'       => $request->has('is_active') ? $request->boolean('is_active') : true,
            'notes'           => isset($validated['notes']) ? trim($validated['notes']) : null,
        ]);

        return back()->with('toast', [
            'title'    => 'Aturan Tersimpan',
            'message'  => 'Aturan routing notifikasi berhasil ditambahkan.',
            'severity' => 'success',
        ]);
    }

    public function update(Request $request, AlertRoutingRule $alertRouting): RedirectResponse
    {
        $this->authorizeAccess();

        $validated = $request->validate([
            'module'          => ['required', 'string', 'max:50'],
            'event_type'      => ['required', 'string', 'max:80'],
            'target_type'     => ['required', 'in:ROLE,PERMISSION,EMPLOYEE'],
            'role_id'         => ['nullable', 'integer', 'required_if:target_type,ROLE'],
            'permission_code' => ['nullable', 'string', 'max:100', 'required_if:target_type,PERMISSION'],
            'employee_id'     => ['nullable', 'integer', 'required_if:target_type,EMPLOYEE'],
            'work_center_id'  => ['nullable', 'integer'],
            'notify_actor'    => ['nullable', 'boolean'],
            'is_active'       => ['nullable', 'boolean'],
            'notes'           => ['nullable', 'string', 'max:1000'],
        ]);

        $targetType = strtoupper(trim($validated['target_type']));

        $alertRouting->update([
            'module'          => strtoupper(trim($validated['module'])),
            'event_type'      => strtoupper(trim($validated['event_type'])),
            'target_type'     => $targetType,
            'role_id'         => $targetType === 'ROLE' ? (int) ($validated['role_id'] ?? 0) : null,
            'permission_code' => $targetType === 'PERMISSION' ? strtolower(trim((string) ($validated['permission_code'] ?? ''))) : null,
            'employee_id'     => $targetType === 'EMPLOYEE' ? (int) ($validated['employee_id'] ?? 0) : null,
            'work_center_id'  => ! empty($validated['work_center_id']) ? (int) $validated['work_center_id'] : null,
            'notify_actor'    => $request->boolean('notify_actor'),
            'is_active'       => $request->has('is_active') ? $request->boolean('is_active') : false,
            'notes'           => isset($validated['notes']) ? trim($validated['notes']) : null,
        ]);

        return back()->with('toast', [
            'title'    => 'Aturan Diperbarui',
            'message'  => 'Perubahan aturan routing notifikasi berhasil disimpan.',
            'severity' => 'success',
        ]);
    }

    public function toggle(AlertRoutingRule $alertRouting): RedirectResponse
    {
        $this->authorizeAccess();

        $alertRouting->update([
            'is_active' => ! $alertRouting->is_active,
        ]);

        return back()->with('toast', [
            'title'    => 'Status Diperbarui',
            'message'  => 'Status aturan routing notifikasi berhasil diubah.',
            'severity' => 'info',
        ]);
    }

    public function destroy(AlertRoutingRule $alertRouting): RedirectResponse
    {
        $this->authorizeAccess();

        $alertRouting->delete();

        return back()->with('toast', [
            'title'    => 'Aturan Dihapus',
            'message'  => 'Aturan routing notifikasi telah dihapus.',
            'severity' => 'warning',
        ]);
    }

    private function authorizeAccess(): void
    {
        $user = auth()->user();
        $emp = $user instanceof Employee ? $user : ($user?->employee ?? $user);

        if ($emp && method_exists($emp, 'hasRole') && $emp->hasRole('SUPER_ADMIN')) {
            return;
        }

        if ($emp && method_exists($emp, 'hasPermission')) {
            foreach (['menu.alert_routing.view', 'alert_routing.view', 'alert_routing.manage'] as $perm) {
                if ($emp->hasPermission($perm)) {
                    return;
                }
            }
        }

        abort(403, 'Anda tidak memiliki akses ke Pengaturan Notifikasi.');
    }
}