@extends('layouts.app')

@section('title', 'Master Satuan (UOM)')
@section('page_title', 'Master Satuan (UOM)')
@section('page_subtitle', 'Kode satuan dasar dan faktor konversi bahan baku / produk jadi')

@section('content')
@php
    $authUser = auth()->user();
    $authEmp = $authUser instanceof \App\Models\Employee
        ? $authUser
        : ($authUser?->employee ?? $authUser);

    if ($authEmp && method_exists($authEmp, 'loadMissing')) {
        $authEmp->loadMissing('jobLevel.roles.permissions');
    }

    $hasUnitPerm = function (string $action) use ($authEmp): bool {
        if (\App\Support\PermissionGate::allows('unit', $action) || \App\Support\PermissionGate::allows('units', $action)) {
            return true;
        }
        if (! $authEmp) {
            return false;
        }
        if (method_exists($authEmp, 'hasRole') && $authEmp->hasRole('SUPER_ADMIN')) {
            return true;
        }

        $codes = match ($action) {
            'view'   => ['menu.units.view', 'units.view', 'unit.view', 'units.all', 'unit.all', 'menu.master.view'],
            'create' => ['units.create', 'unit.create', 'units.all', 'unit.all'],
            'update' => ['units.update', 'unit.update', 'units.all', 'unit.all'],
            'delete' => ['units.delete', 'unit.delete', 'units.all', 'unit.all'],
            default  => ["units.{$action}", "unit.{$action}", 'units.all', 'unit.all'],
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

    $canCreateUnit = $hasUnitPerm('create');
    $canUpdateUnit = $hasUnitPerm('update');
    $canDeleteUnit = $hasUnitPerm('delete');
@endphp

<div x-data="{ open: false, isEdit: false, action: @js(route('master.units.store')), form: { code: '', name: '', base_unit_code: '', conversion_factor: 1, is_active: true } }" class="space-y-5">
    <div class="grid grid-cols-3 gap-4">
        <div class="bg-white rounded-2xl border p-4 shadow-sm border-t-4 border-t-slate-900">
            <p class="text-[11px] font-bold text-slate-500 uppercase">Total UOM</p>
            <p class="text-2xl font-extrabold mt-1">{{ $stats['total'] }}</p>
        </div>
        <div class="bg-white rounded-2xl border p-4 shadow-sm border-t-4 border-t-emerald-500">
            <p class="text-[11px] font-bold text-emerald-700 uppercase">Aktif</p>
            <p class="text-2xl font-extrabold mt-1">{{ $stats['active'] }}</p>
        </div>
        <div class="bg-white rounded-2xl border p-4 shadow-sm border-t-4 border-t-indigo-600">
            <p class="text-[11px] font-bold text-indigo-700 uppercase">Konversi ≠ 1</p>
            <p class="text-2xl font-extrabold mt-1">{{ $stats['converted'] }}</p>
        </div>
    </div>

    <div class="bg-white rounded-2xl border p-4 shadow-sm flex flex-wrap justify-between gap-3">
        <form method="GET" class="flex gap-2">
            <input type="text" name="q" value="{{ $search }}" placeholder="Cari kode / nama UOM..." class="text-xs rounded-xl border px-3 py-2 w-60">
            <button type="submit" class="px-3.5 py-2 rounded-xl border text-xs font-semibold hover:bg-slate-50">Cari</button>
        </form>

        @if ($canCreateUnit)
            <button
                type="button"
                @click="isEdit=false; action=@js(route('master.units.store')); form={code:'',name:'',base_unit_code:'',conversion_factor:1,is_active:true}; open=true"
                class="px-4 py-2 rounded-xl bg-slate-950 text-white text-xs font-semibold hover:bg-slate-800 transition"
            >
                + Tambah UOM
            </button>
        @endif
    </div>

    <div class="bg-white rounded-2xl border shadow-sm overflow-hidden">
        <table class="w-full text-left text-xs">
            <thead class="bg-slate-950 text-slate-200 uppercase text-[10px]">
                <tr>
                    <th class="px-4 py-3">Kode</th>
                    <th class="px-4 py-3">Nama</th>
                    <th class="px-4 py-3">Base UOM</th>
                    <th class="px-4 py-3 text-right">Konversi</th>
                    <th class="px-4 py-3 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach ($units as $u)
                    <tr class="hover:bg-slate-50">
                        <td class="px-4 py-3 font-mono font-bold">{{ $u->code }}</td>
                        <td class="px-4 py-3">{{ $u->name }}</td>
                        <td class="px-4 py-3 font-mono text-slate-500">{{ $u->base_unit_code }}</td>
                        <td class="px-4 py-3 text-right font-mono">{{ number_format($u->conversion_factor, 4) }}</td>
                        <td class="px-4 py-3 text-right space-x-2 whitespace-nowrap">
                            @if ($canUpdateUnit)
                                <button
                                    type="button"
                                    @click="isEdit=true; action='{{ route('master.units.update', $u) }}'; form={{ json_encode($u) }}; open=true"
                                    class="text-indigo-600 font-semibold hover:underline"
                                >
                                    Edit
                                </button>
                            @endif

                            @if ($canDeleteUnit)
                                <form action="{{ route('master.units.destroy', $u) }}" method="POST" class="inline" onsubmit="return confirm('Hapus UOM ini?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-rose-600 font-semibold hover:underline">Hapus</button>
                                </form>
                            @endif

                            @unless ($canUpdateUnit || $canDeleteUnit)
                                <span class="text-slate-400">—</span>
                            @endunless
                        </td>
                    </tr>
                @endforeach
            </tbody>
            @include('partials.pagination', ['paginator' => $units, 'showPerPage' => true])
        </table>
    </div>

    @if ($canCreateUnit || $canUpdateUnit)
        <template x-teleport="body">
            <div x-cloak x-show="open" @keydown.escape.window="open=false" class="inv-modal-backdrop flex items-center justify-center p-4">
                <div @click.outside="open=false" class="bg-white rounded-2xl max-w-md w-full overflow-hidden shadow-2xl text-xs">
                    <div class="px-5 py-4 bg-slate-950 text-white font-bold flex justify-between">
                        <span x-text="isEdit ? 'Edit UOM' : 'Tambah UOM'"></span>
                        <button type="button" @click="open=false" class="text-slate-400 hover:text-white">✕</button>
                    </div>
                    <form :action="action" method="POST" class="p-5 space-y-3">
                        @csrf
                        <template x-if="isEdit"><input type="hidden" name="_method" value="PUT"></template>
                        <div class="grid grid-cols-2 gap-3">
                            <div><label class="font-semibold">Kode</label><input type="text" name="code" x-model="form.code" required class="mt-1 w-full rounded-xl border px-3 py-2 uppercase"></div>
                            <div><label class="font-semibold">Base UOM</label><input type="text" name="base_unit_code" x-model="form.base_unit_code" class="mt-1 w-full rounded-xl border px-3 py-2 uppercase"></div>
                        </div>
                        <div><label class="font-semibold">Nama Satuan</label><input type="text" name="name" x-model="form.name" required class="mt-1 w-full rounded-xl border px-3 py-2"></div>
                        <div><label class="font-semibold">Faktor Konversi</label><input type="number" step="0.000001" name="conversion_factor" x-model="form.conversion_factor" required class="mt-1 w-full rounded-xl border px-3 py-2"></div>
                        <label class="flex items-center gap-2"><input type="checkbox" name="is_active" value="1" :checked="form.is_active"> <span>Aktif</span></label>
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