<?php

namespace App\Http\Controllers\Qc;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\QcInspection;
use App\Models\QcParameter;
use App\Services\Alerts\UserAlertService;
use App\Support\PermissionGate;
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

        return $user instanceof Employee ? $user : ($user->employee ?? null);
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

        $roleIds = collect($emp->jobLevel?->roles ?? [])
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

        $roleCodes = collect($emp->jobLevel?->roles ?? [])
            ->map(fn ($r) => strtoupper((string) ($r->code ?? '')));

        if ($roleCodes->intersect(['QC_MANAGER', 'PPIC_MANAGER', 'PROD_MANAGER', 'PLANT_MANAGER'])->isNotEmpty()) {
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
                fn ($q) => $q->whereIn('work_center_id', $allowedWcIds ?: [0])
            );

        $query = (clone $baseQuery)
            ->with(['workOrder', 'salesOrder', 'workCenter', 'inspector', 'parameter'])
            ->latest('id');

        if ($status !== 'ALL' && in_array($status, ['PENDING', 'PARTIAL', 'HOLD', 'PASSED', 'REJECT'], true)) {
            $query->where('status', $status);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('inspection_number', 'like', "%{$search}%")
                    ->orWhereHas('workOrder', fn ($wq) => $wq->where('wo_number', 'like', "%{$search}%"));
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

        $canInspect = $this->canInspectQc($emp);

        return view('pages.qc.inspections.index', compact(
            'inspections',
            'summary',
            'status',
            'search',
            'canInspect',
            'qcParameters'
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
                    fn ($q) => $q->whereIn('work_center_id', $allowedWcIds ?: [0])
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
            $payload = [
                'qty_inspected' => $total,
                'qty_pass'      => $pass,
                'qty_reject'    => $reject,
                'qty_hold'      => $hold,
                'status'        => $status,
                'defect_reason' => $data['defect_reason'] ?? null,
                'notes'         => $data['notes'] ?? null,
                'inspected_by'  => $emp?->id ?? $request->user()?->id,
                'inspected_at'  => now(),
            ];

            if (Schema::hasColumn('qc_inspections', 'qc_parameter_id')) {
                $payload['qc_parameter_id'] = $parameter?->id;
            }

            $inspection->update($payload);
        });

        $woNumber = $inspection->workOrder?->wo_number ?? "WO#{$inspection->work_order_id}";
        $url      = route('qc.inspections.index', ['highlight' => $inspection->id]);
        $dedupe   = "qc_result:{$inspection->id}:{$status}:" . now()->format('YmdHi');
        $paramTag = $parameter ? " [Std: {$parameter->code}]" : '';

        match ($status) {
            'PASSED' => $this->alerts->notifyPermissionHolders(
                ['ppic.view', 'warehouse.view', 'menu.warehouse_stocks.view'],
                'QC',
                'QC_PASSED_READY_FG',
                "QC Lolos (PASSED): {$woNumber}",
                "Batch {$inspection->inspection_number}{$paramTag} lolos {$pass} pcs. Siap lanjut Packing & FG Putaway.",
                'success',
                $url,
                $dedupe
            ),
            'PARTIAL' => $this->alerts->notifyPermissionHolders(
                ['ppic.view', 'warehouse.view', 'menu.warehouse_stocks.view'],
                'QC',
                'QC_PARTIAL_RELEASE',
                "QC Sebagian (PARTIAL): {$woNumber}",
                "Pass {$pass}, Reject {$reject}, Hold {$hold}{$paramTag}. Hanya {$pass} pcs yang boleh ke FG Putaway.",
                'warning',
                $url,
                $dedupe
            ),
            'HOLD' => $this->alerts->notifyPermissionHolders(
                ['ppic.view', 'qc.view', 'qc.inspect'],
                'QC',
                'QC_BATCH_HOLD',
                "QC Ditahan (HOLD): {$woNumber}",
                "Batch {$inspection->inspection_number}{$paramTag} menahan {$hold} pcs. Menunggu investigasi/re-check.",
                'warning',
                $url,
                $dedupe
            ),
            'REJECT' => $this->alerts->notifyPermissionHolders(
                ['ppic.view', 'qc.view', 'qc.inspect'],
                'QC',
                'QC_BATCH_REJECT',
                "QC Ditolak (REJECT): {$woNumber}",
                "Batch {$inspection->inspection_number}{$paramTag} ditolak ({$reject} pcs). Perlu keputusan scrap atau WO rework.",
                'danger',
                $url,
                $dedupe
            ),
        };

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