<?php

namespace App\Http\Controllers\Qc;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\QcInspection;
use App\Models\QcParameter;
use App\Models\User;
use App\Services\Alerts\UserAlertService;
use App\Support\PermissionGate;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class QcInspectionController extends Controller
{
    public function __construct(
        private readonly UserAlertService $alerts,
    ) {}

    private function currentEmployee(): ?Employee
    {
        $user = auth()->user();
        if (! $user) {
            return null;
        }

        if ($user instanceof Employee) {
            return $user;
        }

        if (isset($user->employee) && $user->employee instanceof Employee) {
            return $user->employee;
        }

        if (Schema::hasTable('employees')) {
            if (Schema::hasColumn('employees', 'user_id')) {
                $emp = Employee::where('user_id', $user->id)->first();
                if ($emp) {
                    return $emp;
                }
            }

            if (isset($user->employee_id) && (int) $user->employee_id > 0) {
                return Employee::find((int) $user->employee_id);
            }
        }

        return null;
    }

    private function isSuperAdmin(?Employee $emp): bool
    {
        if (! $emp) {
            return false;
        }

        if (method_exists($emp, 'hasRole') && $emp->hasRole('SUPER_ADMIN')) {
            return true;
        }

        if (method_exists($emp, 'loadMissing')) {
            $emp->loadMissing('jobLevel.roles');
        }

        return collect($emp->jobLevel?->roles ?? [])
            ->contains(fn ($r) => strtoupper((string) ($r->code ?? '')) === 'SUPER_ADMIN');
    }

    private function hasPermissionCodes(?Employee $emp, array $codes): bool
    {
        if (! $emp) {
            return false;
        }

        if ($this->isSuperAdmin($emp)) {
            return true;
        }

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

    private function canViewQc(?Employee $emp): bool
    {
        return PermissionGate::allows('qc', 'view')
            || $this->hasPermissionCodes($emp, ['menu.qc.view', 'qc.view', 'qc.inspect', 'menu.qc_parameters.view']);
    }

    private function canInspectQc(?Employee $emp): bool
    {
        return PermissionGate::allows('qc', 'inspect')
            || $this->hasPermissionCodes($emp, ['qc.inspect']);
    }

    private function resolveInspectorName(QcInspection $inspection): string
    {
        $relationInspector = $inspection->getRelationValue('inspector');
        if (is_object($relationInspector)) {
            $name = $relationInspector->name ?? $relationInspector->full_name ?? null;
            if (! empty($name)) {
                return (string) $name;
            }
        }

        $actorId = $inspection->inspected_by
            ?? ($inspection->inspector_id ?? null);

        if ($actorId && Schema::hasTable('employees')) {
            $empName = DB::table('employees')
                ->where('id', $actorId)
                ->value(Schema::hasColumn('employees', 'name') ? 'name' : 'full_name');
            if (! empty($empName)) {
                return (string) $empName;
            }
        }

        if ($actorId && class_exists(User::class) && Schema::hasTable('users')) {
            $user = User::find($actorId);
            if ($user) {
                if (! empty($user->name)) {
                    return (string) $user->name;
                }
                if (Schema::hasColumn('users', 'employee_id') && $user->employee_id && Schema::hasTable('employees')) {
                    $empName = DB::table('employees')->where('id', $user->employee_id)->value('name');
                    if (! empty($empName)) {
                        return (string) $empName;
                    }
                }
            }
        }

        return '-';
    }

    /**
     * @return array<int, int>|null null = semua work center
     */
    private function allowedWorkCenterIds(?Employee $emp): ?array
    {
        if ($this->isSuperAdmin($emp)) {
            return null;
        }

        if (! $emp) {
            return [];
        }

        if (method_exists($emp, 'loadMissing')) {
            $emp->loadMissing('jobLevel.roles');
        }

        $roles = collect($emp->jobLevel?->roles ?? []);
        $roleIds = $roles
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();

        if ($roleIds->isNotEmpty() && Schema::hasTable('role_work_centers')) {
            $ids = DB::table('role_work_centers')
                ->whereIn('role_id', $roleIds)
                ->pluck('work_center_id')
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->all();

            if (! empty($ids)) {
                return $ids;
            }
        }

        $roleCodes = $roles->map(fn ($r) => strtoupper((string) ($r->code ?? '')));

        if ($roleCodes->intersect([
            'QC_MANAGER', 'QC_INSPECTOR', 'QC_STAFF', 'QC_ADMIN',
            'PPIC_MANAGER', 'PROD_MANAGER', 'PLANT_MANAGER',
        ])->isNotEmpty()) {
            return null;
        }

        return [];
    }

    public function index(Request $request): View
    {
        $emp = $this->currentEmployee();
        abort_unless($this->canViewQc($emp), 403, 'Anda tidak memiliki akses ke menu Quality Control.');

        $allowedWcIds = $this->allowedWorkCenterIds($emp);
        $status = strtoupper((string) $request->query('status', 'ALL'));
        $search = trim((string) $request->query('q', ''));

        $baseQuery = QcInspection::query()
            ->when(
                is_array($allowedWcIds) && Schema::hasColumn('qc_inspections', 'work_center_id'),
                fn ($q) => $q->where(function ($sub) use ($allowedWcIds) {
                    $sub->whereIn('work_center_id', $allowedWcIds ?: [0])
                        ->orWhereNull('work_center_id');
                })
            );

        $relations = ['salesOrder', 'workCenter', 'inspector', 'parameter'];
        if (class_exists(\App\Models\WorkOrder::class)) {
            $relations[] = 'workOrder';
        }

        $query = (clone $baseQuery)
            ->with($relations)
            ->latest('id');

        if ($status !== 'ALL' && in_array($status, ['PENDING', 'PARTIAL', 'HOLD', 'PASSED', 'REJECT'], true)) {
            $query->where('status', $status);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('inspection_number', 'like', "%{$search}%");
                if (class_exists(\App\Models\WorkOrder::class)) {
                    $q->orWhereHas('workOrder', fn ($wq) => $wq->where('wo_number', 'like', "%{$search}%"));
                }
            });
        }

        $inspections = $query->paginate(15)->withQueryString();

        $summary = [
            'pending' => (clone $baseQuery)->where('status', 'PENDING')->count(),
            'hold'    => (clone $baseQuery)->where('status', 'HOLD')->count(),
            'partial' => (clone $baseQuery)->where('status', 'PARTIAL')->count(),
            'passed'  => (clone $baseQuery)->where('status', 'PASSED')->count(),
            'reject'  => (clone $baseQuery)->where('status', 'REJECT')->count(),
        ];

        $qcParameters = Schema::hasTable('qc_parameters')
            ? QcParameter::query()
                ->where('is_active', true)
                ->whereIn('stage', ['WIP', 'FINISHED_GOOD'])
                ->orderBy('code')
                ->get([
                    'id',
                    'code',
                    'name',
                    'item_id',
                    'stage',
                    'pass_criteria',
                    'reject_criteria',
                    'scrap_criteria',
                    'tolerance_percent',
                ])
            : collect();

        $productionAlerts = collect();
        if ($emp && Schema::hasTable('user_alerts')) {
            $recipientCol = Schema::hasColumn('user_alerts', 'recipient_employee_id')
                ? 'recipient_employee_id'
                : (Schema::hasColumn('user_alerts', 'employee_id') ? 'employee_id' : null);

            if ($recipientCol) {
                $alertQuery = DB::table('user_alerts')
                    ->where($recipientCol, $emp->id)
                    ->where(function ($q) {
                        $q->where('module', 'PRODUCTION')
                            ->orWhereIn('event_type', ['WO_COMPLETED_FOR_QC', 'WIP_HIGH_SCRAP']);
                    });

                if (Schema::hasColumn('user_alerts', 'read_at')) {
                    $alertQuery->whereNull('read_at');
                } elseif (Schema::hasColumn('user_alerts', 'is_read')) {
                    $alertQuery->where('is_read', 0);
                }

                $productionAlerts = $alertQuery
                    ->orderByDesc('id')
                    ->limit(10)
                    ->get()
                    ->map(fn ($row) => [
                        'id'            => (int) $row->id,
                        'module'        => (string) ($row->module ?? 'PRODUCTION'),
                        'event_type'    => (string) ($row->event_type ?? ''),
                        'title'         => (string) ($row->title ?? ''),
                        'message'       => (string) ($row->message ?? ''),
                        'severity'      => (string) ($row->severity ?? 'info'),
                        'action_url'    => $row->action_url ?? null,
                        'created_human' => ! empty($row->created_at) ? Carbon::parse($row->created_at)->diffForHumans() : '',
                    ])
                    ->values();
            }
        }

        $canInspect = $this->canInspectQc($emp);
        $canReinspect = $this->isSuperAdmin($emp);

        return view('pages.qc.inspections.index', compact(
            'inspections',
            'summary',
            'status',
            'search',
            'canInspect',
            'canReinspect',
            'qcParameters',
            'productionAlerts'
        ));
    }

    public function pdf(QcInspection $inspection): View
    {
        $emp = $this->currentEmployee();
        abort_unless($this->canViewQc($emp), 403, 'Anda tidak memiliki akses ke menu Quality Control.');

        $allowedWcIds = $this->allowedWorkCenterIds($emp);
        if (
            is_array($allowedWcIds)
            && $inspection->work_center_id
            && ! in_array((int) $inspection->work_center_id, $allowedWcIds, true)
        ) {
            abort(403, 'Batch QC ini berada di luar Work Center yang diizinkan.');
        }

        $relations = ['salesOrder', 'workCenter', 'inspector', 'parameter'];
        if (class_exists(\App\Models\WorkOrder::class)) {
            $relations[] = 'workOrder';
        }
        $inspection->load($relations);

        $inspectorName = $this->resolveInspectorName($inspection);
        $printedBy = $emp?->name ?? auth()->user()?->name ?? '-';

        return view('pages.qc.inspections.pdf', compact(
            'inspection',
            'inspectorName',
            'printedBy'
        ));
    }

    public function feed(Request $request): JsonResponse
    {
        $emp = $this->currentEmployee();
        abort_unless($this->canViewQc($emp), 403);

        $allowedWcIds = $this->allowedWorkCenterIds($emp);

        $count = Schema::hasTable('qc_inspections')
            ? QcInspection::query()
                ->whereIn('status', ['PENDING', 'HOLD'])
                ->when(
                    is_array($allowedWcIds) && Schema::hasColumn('qc_inspections', 'work_center_id'),
                    fn ($q) => $q->where(function ($sub) use ($allowedWcIds) {
                        $sub->whereIn('work_center_id', $allowedWcIds ?: [0])
                            ->orWhereNull('work_center_id');
                    })
                )
                ->count()
            : 0;

        return response()->json([
            'pending_qc_count' => (int) $count,
            'queue_count'      => (int) $count,
            'checked_at'       => now()->toIso8601String(),
        ]);
    }

    public function inspect(Request $request, QcInspection $inspection): RedirectResponse
    {
        $emp = $this->currentEmployee();
        abort_unless($this->canInspectQc($emp), 403, 'Anda tidak memiliki hak akses inspeksi QC (qc.inspect).');

        $allowedWcIds = $this->allowedWorkCenterIds($emp);
        if (
            is_array($allowedWcIds)
            && $inspection->work_center_id
            && ! in_array((int) $inspection->work_center_id, $allowedWcIds, true)
        ) {
            abort(403, 'Batch QC ini berada di luar Work Center yang diizinkan.');
        }

        $isSuperAdmin = $this->isSuperAdmin($emp);
        $allowReinspect = $request->boolean('force_reinspect') && $isSuperAdmin;
        $currentStatus = strtoupper((string) $inspection->status);
        $qtyPutaway = (float) ($inspection->qty_putaway ?? 0);

        if ($currentStatus === 'PASSED' && ! $allowReinspect) {
            return back()->with('toast', [
                'title'    => $qtyPutaway > 0 ? 'Batch Terkunci' : 'Sudah PASSED',
                'message'  => $qtyPutaway > 0
                    ? 'Batch QC yang sudah PASSED dan masuk FG Putaway tidak dapat di-inspect ulang.'
                    : 'Batch ini sudah berstatus PASSED. Silakan lanjut ke menu FG Putaway.',
                'severity' => $qtyPutaway > 0 ? 'warning' : 'info',
            ]);
        }

        $data = $request->validate([
            'qc_parameter_id' => ['nullable', 'integer', 'exists:qc_parameters,id'],
            'qty_pass'        => ['required', 'integer', 'min:0'],
            'qty_reject'      => ['required', 'integer', 'min:0'],
            'qty_hold'        => ['required', 'integer', 'min:0'],
            'defect_reason'   => ['nullable', 'string', 'max:255'],
            'notes'           => ['nullable', 'string', 'max:1000'],
        ]);

        $pass   = (int) $data['qty_pass'];
        $reject = (int) $data['qty_reject'];
        $hold   = (int) $data['qty_hold'];
        $total  = $pass + $reject + $hold;
        $wipQty = (int) $inspection->qty_from_wip;

        if ($total === 0) {
            return back()
                ->withInput()
                ->withErrors(['qty_pass' => 'Isi minimal satu kuantitas inspeksi (Pass, Reject, atau Hold).']);
        }

        if ($total > $wipQty) {
            return back()
                ->withInput()
                ->withErrors(['qty_pass' => "Total inspeksi ({$total}) melebihi hasil WIP ({$wipQty})."]);
        }

        if ($allowReinspect && $qtyPutaway > 0 && $pass < $qtyPutaway) {
            return back()
                ->withInput()
                ->withErrors(['qty_pass' => "Qty Pass tidak boleh lebih kecil dari qty yang sudah di-putaway ({$qtyPutaway})."]);
        }

        $status = match (true) {
            $pass === $wipQty && $reject === 0 && $hold === 0 => 'PASSED',
            $pass === 0 && $hold > 0 && $reject === 0 => 'HOLD',
            $pass === 0 && $reject > 0 && $hold === 0 => 'REJECT',
            default => 'PARTIAL',
        };

        $parameter = ! empty($data['qc_parameter_id'])
            ? QcParameter::find((int) $data['qc_parameter_id'])
            : null;

        $defectRate = $wipQty > 0 ? (($reject + $hold) / $wipQty) * 100 : 0.0;
        $overTolerance = $parameter !== null && $defectRate > (float) $parameter->tolerance_percent;

        DB::transaction(function () use ($inspection, $parameter, $pass, $reject, $hold, $total, $status, $data, $request, $emp) {
            $actorId = $emp?->id ?? $request->user()?->id;
            $payload = [
                'qty_inspected' => $total,
                'qty_pass'      => $pass,
                'qty_reject'    => $reject,
                'qty_hold'      => $hold,
                'status'        => $status,
                'defect_reason' => $data['defect_reason'] ?? null,
                'notes'         => $data['notes'] ?? null,
                'inspected_at'  => now(),
            ];

            if (Schema::hasColumn('qc_inspections', 'inspected_by')) {
                $payload['inspected_by'] = $actorId;
            }
            if (Schema::hasColumn('qc_inspections', 'inspector_id')) {
                $payload['inspector_id'] = $emp?->id ?? $actorId;
            }
            if (Schema::hasColumn('qc_inspections', 'qc_parameter_id')) {
                $payload['qc_parameter_id'] = $parameter?->id;
            }

            $inspection->update($payload);
        });

        $woNumber = (class_exists(\App\Models\WorkOrder::class) ? $inspection->workOrder?->wo_number : null)
            ?? "WO#{$inspection->work_order_id}";
        $url      = route('qc.inspections.index', ['highlight' => $inspection->id]);
        $dedupe   = "qc_result:{$inspection->id}:{$status}:" . now()->format('YmdHi');
        $paramTag = $parameter ? " [Std: {$parameter->code}]" : '';

        $meta = [
            'inspection_id'     => $inspection->id,
            'inspection_number' => $inspection->inspection_number,
            'work_order_id'     => $inspection->work_order_id,
            'wo_number'         => $woNumber,
            'qc_parameter_id'   => $parameter?->id,
            'qty_pass'          => $pass,
            'qty_reject'        => $reject,
            'qty_hold'          => $hold,
            'status'            => $status,
        ];

        match ($status) {
            'PASSED' => $this->alerts->notifyPermissionHolders(
                ['ppic.view', 'warehouse.view', 'menu.warehouse_stocks.view'],
                'QC',
                'QC_PASSED_READY_FG',
                "QC Lolos (PASSED): {$woNumber}",
                "Batch {$inspection->inspection_number}{$paramTag} lolos {$pass} pcs. Siap lanjut Packing & FG Putaway.",
                'success',
                $url,
                $dedupe,
                $meta
            ),
            'PARTIAL' => $this->alerts->notifyPermissionHolders(
                ['ppic.view', 'warehouse.view', 'menu.warehouse_stocks.view'],
                'QC',
                'QC_PARTIAL_RELEASE',
                "QC Sebagian (PARTIAL): {$woNumber}",
                "Pass {$pass}, Reject {$reject}, Hold {$hold}{$paramTag}. Hanya {$pass} pcs yang boleh ke FG Putaway.",
                'warning',
                $url,
                $dedupe,
                $meta
            ),
            'HOLD' => $this->alerts->notifyPermissionHolders(
                ['ppic.view', 'qc.view', 'qc.inspect'],
                'QC',
                'QC_BATCH_HOLD',
                "QC Ditahan (HOLD): {$woNumber}",
                "Batch {$inspection->inspection_number}{$paramTag} menahan {$hold} pcs. Menunggu investigasi/re-check.",
                'warning',
                $url,
                $dedupe,
                $meta
            ),
            'REJECT' => $this->alerts->notifyPermissionHolders(
                ['ppic.view', 'qc.view', 'qc.inspect'],
                'QC',
                'QC_BATCH_REJECT',
                "QC Ditolak (REJECT): {$woNumber}",
                "Batch {$inspection->inspection_number}{$paramTag} ditolak ({$reject} pcs). Perlu keputusan scrap atau WO rework.",
                'danger',
                $url,
                $dedupe,
                $meta
            ),
        };

        if ($emp?->id) {
            $this->alerts->notifyEmployee(
                employeeId: (int) $emp->id,
                module: 'QC',
                eventType: "QC_INSPECTED_{$status}",
                title: "Hasil QC {$status}: {$woNumber}",
                message: "Batch {$inspection->inspection_number}{$paramTag} disimpan (Pass: {$pass}, Reject: {$reject}, Hold: {$hold}).",
                severity: in_array($status, ['REJECT', 'HOLD'], true) ? 'warning' : 'success',
                actionUrl: $url,
                dedupeKey: "qc_actor:{$inspection->id}:{$status}:" . now()->format('YmdHi'),
                meta: $meta
            );
        }

        $tolNote = $overTolerance
            ? ' (Melewati toleransi ' . number_format((float) $parameter->tolerance_percent, 2) . '%)'
            : '';

        return redirect()
            ->route('qc.inspections.index', ['status' => $status, 'highlight' => $inspection->id])
            ->with('toast', [
                'title'    => "QC {$status}",
                'message'  => "{$inspection->inspection_number} tersimpan (Pass: {$pass}, Reject: {$reject}, Hold: {$hold}){$tolNote}.",
                'severity' => $overTolerance || in_array($status, ['REJECT', 'HOLD'], true) ? 'warning' : 'success',
            ]);
    }
}