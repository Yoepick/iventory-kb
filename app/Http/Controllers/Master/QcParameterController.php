<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Models\QcParameter;
use App\Support\PermissionGate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class QcParameterController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless(PermissionGate::allows('qc_parameter', 'view'), 403, 'Anda tidak memiliki hak akses View Standar QC.');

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

        $items = Item::where('is_active', true)->orderBy('sku')->get();

        $stats = [
            'total' => QcParameter::count(),
            'incoming' => QcParameter::where('stage', 'INCOMING')->count(),
            'wip' => QcParameter::where('stage', 'WIP')->count(),
            'fg' => QcParameter::where('stage', 'FINISHED_GOOD')->count(),
        ];

        return view('pages.master.qc-parameters.index', compact('qcParameters', 'items', 'search', 'stage', 'stats'));
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(PermissionGate::allows('qc_parameter', 'create'), 403, 'Anda tidak memiliki hak akses Create Standar QC.');

        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'unique:qc_parameters,code'],
            'name' => ['required', 'string', 'max:140'],
            'item_id' => ['nullable', 'exists:items,id'],
            'stage' => ['required', Rule::in(['INCOMING', 'WIP', 'FINISHED_GOOD'])],
            'pass_criteria' => ['required', 'string', 'max:255'],
            'reject_criteria' => ['required', 'string', 'max:255'],
            'scrap_criteria' => ['required', 'string', 'max:255'],
            'tolerance_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $data['code'] = strtoupper(trim($data['code']));
        $data['is_active'] = $request->boolean('is_active', true);

        QcParameter::create($data);

        return back()->with('toast', ['title' => 'Tersimpan', 'message' => "Standar QC {$data['code']} ditambahkan."]);
    }

    public function update(Request $request, QcParameter $qcParameter): RedirectResponse
    {
        abort_unless(PermissionGate::allows('qc_parameter', 'update'), 403, 'Anda tidak memiliki hak akses Update Standar QC.');

        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', Rule::unique('qc_parameters', 'code')->ignore($qcParameter->id)],
            'name' => ['required', 'string', 'max:140'],
            'item_id' => ['nullable', 'exists:items,id'],
            'stage' => ['required', Rule::in(['INCOMING', 'WIP', 'FINISHED_GOOD'])],
            'pass_criteria' => ['required', 'string', 'max:255'],
            'reject_criteria' => ['required', 'string', 'max:255'],
            'scrap_criteria' => ['required', 'string', 'max:255'],
            'tolerance_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $data['code'] = strtoupper(trim($data['code']));
        $data['is_active'] = $request->boolean('is_active', false);

        $qcParameter->update($data);

        return back()->with('toast', ['title' => 'Diperbarui', 'message' => "Standar QC {$qcParameter->code} diperbarui."]);
    }

    public function destroy(QcParameter $qcParameter): RedirectResponse
    {
        abort_unless(PermissionGate::allows('qc_parameter', 'delete'), 403, 'Anda tidak memiliki hak akses Delete Standar QC.');

        $qcParameter->delete();

        return back()->with('toast', ['title' => 'Dihapus', 'message' => "Standar QC {$qcParameter->code} dihapus."]);
    }
}