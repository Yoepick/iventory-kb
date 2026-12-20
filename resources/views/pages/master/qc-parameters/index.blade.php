@extends('layouts.app')

@section('title', 'Standar QC & Parameter Mutu')
@section('page_title', 'Standar QC & Parameter Mutu')
@section('page_subtitle', 'Kriteria lolos (pass), reject, scrap & toleransi per tahap')

@section('content')
@php
    $authUser = auth()->user();
    $authEmp = $authUser instanceof \App\Models\Employee
        ? $authUser
        : ($authUser?->employee ?? $authUser);

    if ($authEmp && method_exists($authEmp, 'loadMissing')) {
        $authEmp->loadMissing('jobLevel.roles.permissions');
    }

    $hasQcPerm = function (string $action) use ($authEmp): bool {
        if (
            \App\Support\PermissionGate::allows('qc_parameter', $action)
            || \App\Support\PermissionGate::allows('qc_parameters', $action)
        ) {
            return true;
        }
        if (! $authEmp) {
            return false;
        }
        if (method_exists($authEmp, 'hasRole') && $authEmp->hasRole('SUPER_ADMIN')) {
            return true;
        }

        $codes = match ($action) {
            'view'   => ['menu.qc_parameters.view', 'qc_parameters.view', 'qc_parameter.view', 'qc_parameters.all', 'qc_parameter.all', 'menu.master.view', 'menu.qc.view'],
            'create' => ['qc_parameters.create', 'qc_parameter.create', 'qc_parameters.all', 'qc_parameter.all'],
            'update' => ['qc_parameters.update', 'qc_parameter.update', 'qc_parameters.all', 'qc_parameter.all'],
            'delete' => ['qc_parameters.delete', 'qc_parameter.delete', 'qc_parameters.all', 'qc_parameter.all'],
            default  => ["qc_parameters.{$action}", "qc_parameter.{$action}", 'qc_parameters.all', 'qc_parameter.all'],
        };

        if (method_exists($authEmp, 'hasPermission')) {
            foreach ($codes as $code) {
                if ($authEmp->hasPermission($code)) {
                    return true;
                }
            }
        }

        $roleCodes = collect($authEmp->jobLevel?->roles ?? [])
            ->flatMap(fn ($r) => $r->permissions ?? collect())
            ->map(fn ($p) => strtolower((string) ($p->code ?? '')))
            ->filter();

        return $roleCodes->intersect(array_map('strtolower', $codes))->isNotEmpty();
    };

    $canCreateQc = $hasQcPerm('create');
    $canUpdateQc = $hasQcPerm('update');
    $canDeleteQc = $hasQcPerm('delete');
@endphp

<div x-data="{ open: false, isEdit: false, action: @js(route('master.qc-parameters.store')), form: { code: '', name: '', item_id: '', stage: 'INCOMING', pass_criteria: '', reject_criteria: '', scrap_criteria: '', tolerance_percent: 1, is_active: true } }" class="space-y-5">
    <div class="bg-white rounded-2xl border p-4 shadow-sm flex flex-wrap justify-between gap-3">
        <form method="GET" class="flex gap-2">
            <select name="stage" onchange="this.form.submit()" class="text-xs rounded-xl border px-3 py-2 bg-white">
                @foreach (['ALL'=>'Semua Stage','INCOMING'=>'INCOMING','WIP'=>'WIP','FINISHED_GOOD'=>'FINISHED_GOOD'] as $k=>$v)
                    <option value="{{ $k }}" @selected($stage === $k)>{{ $v }}</option>
                @endforeach
            </select>
            <input type="text" name="q" value="{{ $search }}" placeholder="Cari kode / parameter QC..." class="text-xs rounded-xl border px-3 py-2 w-56">
            <button type="submit" class="px-3.5 py-2 rounded-xl border text-xs font-semibold hover:bg-slate-50">Filter</button>
        </form>

        @if ($canCreateQc)
            <button
                type="button"
                @click="isEdit=false; action=@js(route('master.qc-parameters.store')); form={code:'',name:'',item_id:'',stage:'INCOMING',pass_criteria:'',reject_criteria:'',scrap_criteria:'',tolerance_percent:1,is_active:true}; open=true"
                class="px-4 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-xs font-semibold transition"
            >+ Standar QC</button>
        @endif
    </div>

    <div class="space-y-3">
        @foreach ($qcParameters as $qc)
            <div class="bg-white rounded-2xl border p-4 shadow-sm grid md:grid-cols-5 gap-3 items-start text-xs">
                <div>
                    <span class="font-mono font-bold text-slate-900">{{ $qc->code }}</span>
                    <span class="ml-1 px-2 py-0.5 rounded bg-slate-100 text-[10px] font-semibold">{{ $qc->stage }}</span>
                    <p class="font-semibold mt-1">{{ $qc->name }}</p>
                    <p class="text-[11px] text-slate-400">Tol: {{ $qc->tolerance_percent }}%</p>
                </div>
                <div class="rounded-xl bg-emerald-50 border border-emerald-200 p-2.5 text-emerald-900"><p class="text-[10px] font-bold uppercase">Pass</p><p class="mt-0.5">{{ $qc->pass_criteria }}</p></div>
                <div class="rounded-xl bg-amber-50 border border-amber-200 p-2.5 text-amber-900"><p class="text-[10px] font-bold uppercase">Reject</p><p class="mt-0.5">{{ $qc->reject_criteria }}</p></div>
                <div class="rounded-xl bg-rose-50 border border-rose-200 p-2.5 text-rose-900"><p class="text-[10px] font-bold uppercase">Scrap</p><p class="mt-0.5">{{ $qc->scrap_criteria }}</p></div>
                <div class="flex md:justify-end gap-2">
                    @if ($canUpdateQc)
                        <button
                            type="button"
                            @click='isEdit=true; action="{{ route('master.qc-parameters.update', $qc) }}"; form=@json($qc); open=true'
                            class="text-indigo-600 font-semibold hover:underline"
                        >Edit</button>
                    @endif

                    @if ($canDeleteQc)
                        <form action="{{ route('master.qc-parameters.destroy', $qc) }}" method="POST" class="inline" onsubmit="return confirm('Hapus standar QC?')">
                            @csrf @method('DELETE')
                            <button type="submit" class="text-rose-600 font-semibold hover:underline">Hapus</button>
                        </form>
                    @endif

                    @unless ($canUpdateQc || $canDeleteQc)
                        <span class="text-slate-400">—</span>
                    @endunless
                </div>
            </div>
        @endforeach
         @include('partials.pagination', ['paginator' => $qcParameters, 'showPerPage' => true])
    </div>

    @if ($canCreateQc || $canUpdateQc)
        <template x-teleport="body">
            <div x-cloak x-show="open" @keydown.escape.window="open=false" class="inv-modal-backdrop flex items-center justify-center p-4">
                <div @click.outside="open=false" class="bg-white rounded-2xl max-w-lg w-full overflow-hidden shadow-2xl text-xs">
                    <div class="px-5 py-4 bg-slate-950 text-white font-bold flex justify-between"><span x-text="isEdit ? 'Edit Standar QC' : 'Tambah Standar QC'"></span><button type="button" @click="open=false" class="text-slate-400 hover:text-white">✕</button></div>
                    <form :action="action" method="POST" class="p-5 space-y-3">
                        @csrf
                        <template x-if="isEdit"><input type="hidden" name="_method" value="PUT"></template>
                        <div class="grid grid-cols-3 gap-3">
                            <div><label class="font-semibold">Kode</label><input type="text" name="code" x-model="form.code" required class="mt-1 w-full rounded-xl border px-3 py-2 uppercase"></div>
                            <div><label class="font-semibold">Stage</label><select name="stage" x-model="form.stage" class="mt-1 w-full rounded-xl border px-2 py-2 bg-white"><option value="INCOMING">INCOMING</option><option value="WIP">WIP</option><option value="FINISHED_GOOD">FINISHED_GOOD</option></select></div>
                            <div><label class="font-semibold">Toleransi %</label><input type="number" step="0.01" name="tolerance_percent" x-model="form.tolerance_percent" class="mt-1 w-full rounded-xl border px-3 py-2"></div>
                        </div>
                        <div><label class="font-semibold">Nama Parameter</label><input type="text" name="name" x-model="form.name" required class="mt-1 w-full rounded-xl border px-3 py-2"></div>
                        <div><label class="font-semibold">Kriteria Pass</label><input type="text" name="pass_criteria" x-model="form.pass_criteria" required class="mt-1 w-full rounded-xl border px-3 py-2"></div>
                        <div><label class="font-semibold">Kriteria Reject</label><input type="text" name="reject_criteria" x-model="form.reject_criteria" required class="mt-1 w-full rounded-xl border px-3 py-2"></div>
                        <div><label class="font-semibold">Kriteria Scrap</label><input type="text" name="scrap_criteria" x-model="form.scrap_criteria" required class="mt-1 w-full rounded-xl border px-3 py-2"></div>
                        <label class="flex items-center gap-2"><input type="checkbox" name="is_active" value="1" :checked="form.is_active"> <span>Aktif</span></label>
                        <div class="flex justify-end gap-2 pt-2"><button type="button" @click="open=false" class="px-4 py-2 rounded-xl border">Batal</button><button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 text-white font-semibold">Simpan</button></div>
                    </form>
                </div>
            </div>
        </template>
    @endif
</div>
@endsection