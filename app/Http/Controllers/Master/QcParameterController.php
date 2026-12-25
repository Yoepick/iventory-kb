<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Item;
use App\Models\QcParameter;
use App\Services\Alerts\UserAlertService;
use App\Support\PermissionGate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class QcParameterController extends Controller
{
    public function __construct(
        private readonly ?UserAlertService $alerts = null,
    ) {}

    private function canQcParameter(string $action): bool
    {
        if (
            PermissionGate::allows('qc_parameter', $action)
            || PermissionGate::allows('qc_parameters', $action)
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
            'view'   => ['menu.qc_parameters.view', 'qc_parameters.view', 'qc_parameter.view', 'qc_parameters.all', 'qc_parameter.all', 'menu.master.view', 'menu.qc.view'],
            'create' => ['qc_parameters.create', 'qc_parameter.create', 'qc_parameters.all', 'qc_parameter.all'],
            'update' => ['qc_parameters.update', 'qc_parameter.update', 'qc_parameters.all', 'qc_parameter.all'],
            'delete' => ['qc_parameters.delete', 'qc_parameter.delete', 'qc_parameters.all', 'qc_parameter.all'],
            default  => ["qc_parameters.{$action}", "qc_parameter.{$action}", 'qc_parameters.all', 'qc_parameter.all'],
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
        abort_unless($this->canQcParameter('view'), 403, 'Anda tidak memiliki hak akses View Standar QC.');

        $search = trim((string) $request->get('q', ''));
        $stage = strtoupper((string) $request->get('stage', 'ALL'));

        $qcParameters = QcParameter::query()
            ->with('item')
            ->when($search !== '', function ($q) use ($search) {
                $q->where('code', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%");
            })
            ->when(in_array($stage, ['INCOMING', 'WIP', 'FINISHED_GOOD'], true), fn ($q) => $q->where('stage', $stage))
            ->orderBy('code')
            ->paginate(20)
            ->withQueryString();

        $items = Item::where('is_active', true)->orderBy('sku')->get(['id', 'sku', 'name']);

        $stats = [
            'total'    => QcParameter::count(),
            'incoming' => QcParameter::where('stage', 'INCOMING')->count(),
            'wip'      => QcParameter::where('stage', 'WIP')->count(),
            'fg'       => QcParameter::where('stage', 'FINISHED_GOOD')->count(),
        ];

        $abilities = [
            'view'   => true,
            'create' => $this->canQcParameter('create'),
            'update' => $this->canQcParameter('update'),
            'delete' => $this->canQcParameter('delete'),
        ];

        return view('pages.master.qc-parameters.index', compact('qcParameters', 'items', 'search', 'stage', 'stats', 'abilities'));
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->canQcParameter('create'), 403, 'Anda tidak memiliki hak akses Create Standar QC.');

        $data = $request->validate([
            'code'              => ['required', 'string', 'max:40', 'unique:qc_parameters,code'],
            'name'              => ['required', 'string', 'max:140'],
            'item_id'           => ['nullable', 'integer', 'exists:items,id'],
            'stage'             => ['required', Rule::in(['INCOMING', 'WIP', 'FINISHED_GOOD'])],
            'pass_criteria'     => ['required', 'string', 'max:255'],
            'reject_criteria'   => ['required', 'string', 'max:255'],
            'scrap_criteria'    => ['required', 'string', 'max:255'],
            'tolerance_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'is_active'         => ['nullable', 'boolean'],
        ]);

        $data['code'] = strtoupper(trim($data['code']));
        $data['item_id'] = ! empty($data['item_id']) ? (int) $data['item_id'] : null;
        $data['is_active'] = $request->boolean('is_active', true);

        $param = QcParameter::create($data);

        if ($param->is_active && in_array($param->stage, ['WIP', 'FINISHED_GOOD'], true)) {
            $this->alerts?->notifyPermissionHolders(
                ['qc.view', 'qc.inspect'],
                'QC',
                'QC_PARAMETER_CREATED',
                "Standar QC Baru: {$param->code}",
                "{$param->name} ({$param->stage}, tol. {$param->tolerance_percent}%) aktif untuk inspeksi.",
                'info',
                route('qc.inspections.index'),
                "qc_param:create:{$param->id}:" . now()->format('YmdHi')
            );
        }

        return back()->with('toast', [
            'title'    => 'Tersimpan',
            'message'  => "Standar QC {$param->code} ditambahkan.",
            'severity' => 'success',
        ]);
    }

    public function update(Request $request, QcParameter $qcParameter): RedirectResponse
    {
        abort_unless($this->canQcParameter('update'), 403, 'Anda tidak memiliki hak akses Update Standar QC.');

        $data = $request->validate([
            'code'              => ['required', 'string', 'max:40', Rule::unique('qc_parameters', 'code')->ignore($qcParameter->id)],
            'name'              => ['required', 'string', 'max:140'],
            'item_id'           => ['nullable', 'integer', 'exists:items,id'],
            'stage'             => ['required', Rule::in(['INCOMING', 'WIP', 'FINISHED_GOOD'])],
            'pass_criteria'     => ['required', 'string', 'max:255'],
            'reject_criteria'   => ['required', 'string', 'max:255'],
            'scrap_criteria'    => ['required', 'string', 'max:255'],
            'tolerance_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'is_active'         => ['nullable', 'boolean'],
        ]);

        $data['code'] = strtoupper(trim($data['code']));
        $data['item_id'] = ! empty($data['item_id']) ? (int) $data['item_id'] : null;
        $data['is_active'] = $request->boolean('is_active', false);

        $qcParameter->update($data);

        if ($qcParameter->is_active && in_array($qcParameter->stage, ['WIP', 'FINISHED_GOOD'], true)) {
            $this->alerts?->notifyPermissionHolders(
                ['qc.view', 'qc.inspect'],
                'QC',
                'QC_PARAMETER_UPDATED',
                "Standar QC Diperbarui: {$qcParameter->code}",
                "{$qcParameter->name} ({$qcParameter->stage}, tol. {$qcParameter->tolerance_percent}%) diperbarui.",
                'info',
                route('qc.inspections.index'),
                "qc_param:update:{$qcParameter->id}:" . now()->format('YmdHi')
            );
        }

        return back()->with('toast', [
            'title'    => 'Diperbarui',
            'message'  => "Standar QC {$qcParameter->code} diperbarui.",
            'severity' => 'success',
        ]);
    }

    public function destroy(QcParameter $qcParameter): RedirectResponse
    {
        abort_unless($this->canQcParameter('delete'), 403, 'Anda tidak memiliki hak akses Delete Standar QC.');

        $code = $qcParameter->code;
        $qcParameter->delete();

        return back()->with('toast', [
            'title'    => 'Dihapus',
            'message'  => "Standar QC {$code} dihapus.",
            'severity' => 'warning',
        ]);
    }
}