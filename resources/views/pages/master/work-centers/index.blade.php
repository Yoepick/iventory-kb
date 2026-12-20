@extends('layouts.app')

@section('title', 'Lini / Work Center')
@section('page_title', 'Lini / Work Center')
@section('page_subtitle', 'Kapasitas per jam, jam shift & departemen penanggung jawab')

@section('content')
@php
    $authUser = auth()->user();
    $authEmp = $authUser instanceof \App\Models\Employee
        ? $authUser
        : ($authUser?->employee ?? $authUser);

    if ($authEmp && method_exists($authEmp, 'loadMissing')) {
        $authEmp->loadMissing('jobLevel.roles.permissions');
    }

    $hasWcPerm = function (string $action) use ($authEmp): bool {
        if (
            \App\Support\PermissionGate::allows('work_center', $action)
            || \App\Support\PermissionGate::allows('work_centers', $action)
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
            'view'   => ['menu.work_centers.view', 'work_centers.view', 'work_center.view', 'work_centers.all', 'work_center.all', 'menu.master.view'],
            'create' => ['work_centers.create', 'work_center.create', 'work_centers.all', 'work_center.all'],
            'update' => ['work_centers.update', 'work_center.update', 'work_centers.all', 'work_center.all'],
            'delete' => ['work_centers.delete', 'work_center.delete', 'work_centers.all', 'work_center.all'],
            default  => ["work_centers.{$action}", "work_center.{$action}", 'work_centers.all', 'work_center.all'],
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

    $canCreateWc = $hasWcPerm('create');
    $canEditWc   = $hasWcPerm('update');
    $canDeleteWc = $hasWcPerm('delete');
@endphp

<div x-data="{ open: false, isEdit: false, action: @js(route('master.work-centers.store')), form: { code: '', name: '', department_id: '', capacity_per_hour: 100, capacity_unit: 'PAIR', shift_hours: 8, is_active: true } }" class="space-y-5">
    <div class="bg-white rounded-2xl border p-4 shadow-sm flex flex-wrap justify-between gap-3">
        <form method="GET" class="flex gap-2">
            <input type="text" name="q" value="{{ $search }}" placeholder="Cari lini / work center..." class="text-xs rounded-xl border px-3 py-2 w-60">
            <button type="submit" class="px-3.5 py-2 rounded-xl border text-xs font-semibold hover:bg-slate-50">Cari</button>
        </form>

        @if ($canCreateWc)
            <button
                type="button"
                @click="isEdit=false; action=@js(route('master.work-centers.store')); form={code:'',name:'',department_id:'',capacity_per_hour:100,capacity_unit:'PAIR',shift_hours:8,is_active:true}; open=true"
                class="px-4 py-2 rounded-xl bg-slate-950 text-white text-xs font-semibold hover:bg-slate-800 transition"
            >
                + Work Center
            </button>
        @endif
    </div>

    <div class="grid md:grid-cols-2 lg:grid-cols-4 gap-4">
        @foreach ($workCenters as $wc)
            <div class="bg-white rounded-2xl border p-4 shadow-sm flex flex-col">
                <div class="flex justify-between items-center">
                    <span class="font-mono text-xs font-bold text-indigo-700">{{ $wc->code }}</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold {{ $wc->is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500' }}">
                        {{ $wc->shift_hours }}h/shift
                    </span>
                </div>
                <p class="font-bold text-slate-900 mt-1.5">{{ $wc->name }}</p>
                <p class="text-xs text-slate-500 mt-1">Dept: {{ $wc->department?->code ?: '-' }}</p>
                <p class="text-xs text-slate-700 mt-2 font-mono">{{ number_format($wc->capacity_per_hour, 0) }} {{ $wc->capacity_unit }}/jam</p>

                @if ($canEditWc || $canDeleteWc)
                    <div class="mt-auto pt-3 border-t flex justify-end gap-3 text-xs">
                        @if ($canEditWc)
                            <button
                                type="button"
                                @click='isEdit=true; action="{{ route('master.work-centers.update', $wc) }}"; form=@json($wc); open=true'
                                class="text-indigo-600 font-semibold hover:underline"
                            >
                                Edit
                            </button>
                        @endif

                        @if ($canDeleteWc)
                            <form action="{{ route('master.work-centers.destroy', $wc) }}" method="POST" class="inline" onsubmit="return confirm('Hapus work center?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="text-rose-600 font-semibold hover:underline">Hapus</button>
                            </form>
                        @endif
                    </div>
                @endif
            </div>
        @endforeach
    </div>

    @if ($canCreateWc || $canEditWc)
        <template x-teleport="body">
            <div x-cloak x-show="open" @keydown.escape.window="open=false" class="inv-modal-backdrop flex items-center justify-center p-4">
                <div @click.outside="open=false" class="bg-white rounded-2xl max-w-md w-full overflow-hidden shadow-2xl text-xs">
                    <div class="px-5 py-4 bg-slate-950 text-white font-bold flex justify-between">
                        <span x-text="isEdit ? 'Edit Work Center' : 'Tambah Work Center'"></span>
                        <button type="button" @click="open=false" class="text-slate-400 hover:text-white">✕</button>
                    </div>
                    <form :action="action" method="POST" class="p-5 space-y-3">
                        @csrf
                        <template x-if="isEdit"><input type="hidden" name="_method" value="PUT"></template>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="font-semibold">Kode</label>
                                <input type="text" name="code" x-model="form.code" required class="mt-1 w-full rounded-xl border px-3 py-2 uppercase">
                            </div>
                            <div>
                                <label class="font-semibold">Departemen</label>
                                <select name="department_id" x-model="form.department_id" class="mt-1 w-full rounded-xl border px-2 py-2 bg-white">
                                    <option value="">-</option>
                                    @foreach($departments as $d)
                                        <option value="{{ $d->id }}">{{ $d->code }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div>
                            <label class="font-semibold">Nama Lini</label>
                            <input type="text" name="name" x-model="form.name" required class="mt-1 w-full rounded-xl border px-3 py-2">
                        </div>
                        <div class="grid grid-cols-3 gap-3">
                            <div>
                                <label class="font-semibold">Kap/Jam</label>
                                <input type="number" step="0.01" name="capacity_per_hour" x-model="form.capacity_per_hour" class="mt-1 w-full rounded-xl border px-3 py-2">
                            </div>
                            <div>
                                <label class="font-semibold">Satuan</label>
                                <input type="text" name="capacity_unit" x-model="form.capacity_unit" class="mt-1 w-full rounded-xl border px-3 py-2 uppercase">
                            </div>
                            <div>
                                <label class="font-semibold">Jam Shift</label>
                                <input type="number" step="0.5" name="shift_hours" x-model="form.shift_hours" class="mt-1 w-full rounded-xl border px-3 py-2">
                            </div>
                        </div>
                        <label class="flex items-center gap-2">
                            <input type="checkbox" name="is_active" value="1" :checked="form.is_active">
                            <span>Aktif</span>
                        </label>
                        <div class="flex justify-end gap-2 pt-2">
                            <button type="button" @click="open=false" class="px-4 py-2 rounded-xl border">Batal</button>
                            <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 text-white font-semibold">Simpan</button>
                        </div>
                    </form>
                </div>
            </div>
        </template>
    @endif
</div>
@endsection