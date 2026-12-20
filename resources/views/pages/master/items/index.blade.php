@extends('layouts.app')

@section('title', 'Master Item / SKU')
@section('page_title', 'Master Item / SKU')
@section('page_subtitle', 'HS Code, kategori, satuan dasar, min stock, reorder point & standard cost')

@section('content')
@php
    $authUser = auth()->user();
    $authEmp = $authUser instanceof \App\Models\Employee
        ? $authUser
        : ($authUser?->employee ?? $authUser);

    if ($authEmp && method_exists($authEmp, 'loadMissing')) {
        $authEmp->loadMissing('jobLevel.roles.permissions');
    }

    $hasItemPerm = function (string $action) use ($authEmp): bool {
        if (
            \App\Support\PermissionGate::allows('item', $action)
            || \App\Support\PermissionGate::allows('items', $action)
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
            'view'   => ['menu.items.view', 'items.view', 'item.view', 'items.all', 'item.all', 'menu.master.view', 'menu.ppic.view'],
            'create' => ['items.create', 'item.create', 'items.all', 'item.all'],
            'update' => ['items.update', 'item.update', 'items.all', 'item.all'],
            'delete' => ['items.delete', 'item.delete', 'items.all', 'item.all'],
            default  => ["items.{$action}", "item.{$action}", 'items.all', 'item.all'],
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

    $canCreateItem = $hasItemPerm('create');
    $canUpdateItem = $hasItemPerm('update');
    $canDeleteItem = $hasItemPerm('delete');
@endphp

<div x-data="{ open: false, isEdit: false, action: @js(route('master.items.store')), form: { sku: '', name: '', hs_code: '', category_id: '{{ $categories->first()?->id }}', unit_id: '{{ $units->first()?->id }}', item_type: 'RAW_MATERIAL', min_stock: 0, reorder_point: 0, standard_cost: 0, is_active: true } }" class="space-y-5">
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-2xl border p-4 shadow-sm border-t-4 border-t-slate-900"><p class="text-[11px] font-bold text-slate-500">TOTAL SKU</p><p class="text-2xl font-extrabold mt-1">{{ $stats['total'] }}</p></div>
        <div class="bg-white rounded-2xl border p-4 shadow-sm border-t-4 border-t-indigo-600"><p class="text-[11px] font-bold text-indigo-700">FINISHED GOOD</p><p class="text-2xl font-extrabold mt-1">{{ $stats['fg'] }}</p></div>
        <div class="bg-white rounded-2xl border p-4 shadow-sm border-t-4 border-t-emerald-500"><p class="text-[11px] font-bold text-emerald-700">RAW MATERIAL</p><p class="text-2xl font-extrabold mt-1">{{ $stats['rm'] }}</p></div>
        <div class="bg-white rounded-2xl border p-4 shadow-sm border-t-4 border-t-cyan-500"><p class="text-[11px] font-bold text-cyan-700">AKTIF</p><p class="text-2xl font-extrabold mt-1">{{ $stats['active'] }}</p></div>
    </div>

    <div class="bg-white rounded-2xl border p-4 shadow-sm flex flex-wrap justify-between gap-3">
        <form method="GET" class="flex flex-wrap gap-2">
            <select name="type" onchange="this.form.submit()" class="text-xs rounded-xl border px-3 py-2 bg-white">
                @foreach (['ALL'=>'Semua Tipe','RAW_MATERIAL'=>'RAW_MATERIAL','WIP'=>'WIP','FINISHED_GOOD'=>'FINISHED_GOOD','PACKAGING'=>'PACKAGING','AUXILIARY'=>'AUXILIARY'] as $k=>$v)
                    <option value="{{ $k }}" @selected($type === $k)>{{ $v }}</option>
                @endforeach
            </select>
            <input type="text" name="q" value="{{ $search }}" placeholder="Cari SKU / HS Code / nama..." class="text-xs rounded-xl border px-3 py-2 w-56">
            <button type="submit" class="px-3.5 py-2 rounded-xl border text-xs font-semibold hover:bg-slate-50">Filter</button>
        </form>

        @if ($canCreateItem)
            <button
                type="button"
                @click="isEdit=false; action=@js(route('master.items.store')); form={sku:'',name:'',hs_code:'',category_id:'{{ $categories->first()?->id }}',unit_id:'{{ $units->first()?->id }}',item_type:'RAW_MATERIAL',min_stock:0,reorder_point:0,standard_cost:0,is_active:true}; open=true"
                class="px-4 py-2 rounded-xl bg-gradient-to-r from-indigo-600 to-cyan-600 text-white text-xs font-semibold hover:opacity-95 transition"
            >+ Tambah SKU</button>
        @endif
    </div>

    <div class="bg-white rounded-2xl border shadow-sm overflow-hidden">
        <table class="w-full text-left text-xs">
            <thead class="bg-slate-950 text-slate-200 uppercase text-[10px]">
                <tr>
                    <th class="px-4 py-3">SKU & HS Code</th>
                    <th class="px-4 py-3">Nama</th>
                    <th class="px-4 py-3">Tipe & Kategori</th>
                    <th class="px-4 py-3">UOM</th>
                    <th class="px-4 py-3 text-right">Min / ROP</th>
                    <th class="px-4 py-3 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach ($items as $item)
                    <tr class="hover:bg-indigo-50/40">
                        <td class="px-4 py-3"><p class="font-mono font-bold">{{ $item->sku }}</p><p class="font-mono text-[10px] text-slate-500">HS: {{ $item->hs_code ?: '-' }}</p></td>
                        <td class="px-4 py-3 font-semibold">{{ $item->name }}</td>
                        <td class="px-4 py-3"><span class="px-2 py-0.5 rounded bg-indigo-50 text-indigo-700 font-semibold text-[10px]">{{ $item->item_type }}</span><span class="block text-slate-500 text-[11px]">{{ $item->category?->name }}</span></td>
                        <td class="px-4 py-3 font-mono">{{ $item->unit?->code }}</td>
                        <td class="px-4 py-3 text-right font-mono">{{ number_format($item->min_stock, 0) }} / {{ number_format($item->reorder_point, 0) }}</td>
                        <td class="px-4 py-3 text-right space-x-2 whitespace-nowrap">
                            @if ($canUpdateItem)
                                <button
                                    type="button"
                                    @click='isEdit=true; action="{{ route('master.items.update', $item) }}"; form=@json($item); open=true'
                                    class="text-indigo-600 font-semibold hover:underline"
                                >Edit</button>
                            @endif

                            @if ($canDeleteItem)
                                <form action="{{ route('master.items.destroy', $item) }}" method="POST" class="inline" onsubmit="return confirm('Hapus SKU?')">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="text-rose-600 font-semibold hover:underline">Hapus</button>
                                </form>
                            @endif

                            @unless ($canUpdateItem || $canDeleteItem)
                                <span class="text-slate-400">—</span>
                            @endunless
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
           @include('partials.pagination', ['paginator' => $items, 'showPerPage' => true])
    </div>

    @if ($canCreateItem || $canUpdateItem)
        <template x-teleport="body">
            <div x-cloak x-show="open" @keydown.escape.window="open=false" class="inv-modal-backdrop flex items-center justify-center p-4">
                <div @click.outside="open=false" class="bg-white rounded-2xl max-w-lg w-full overflow-hidden shadow-2xl text-xs">
                    <div class="px-5 py-4 bg-slate-950 text-white font-bold flex justify-between"><span x-text="isEdit ? 'Edit SKU' : 'Tambah SKU'"></span><button type="button" @click="open=false" class="text-slate-400 hover:text-white">✕</button></div>
                    <form :action="action" method="POST" class="p-5 space-y-3">
                        @csrf
                        <template x-if="isEdit"><input type="hidden" name="_method" value="PUT"></template>
                        <div class="grid grid-cols-2 gap-3">
                            <div><label class="font-semibold">SKU</label><input type="text" name="sku" x-model="form.sku" required class="mt-1 w-full rounded-xl border px-3 py-2 uppercase"></div>
                            <div><label class="font-semibold">HS Code</label><input type="text" name="hs_code" x-model="form.hs_code" class="mt-1 w-full rounded-xl border px-3 py-2 font-mono"></div>
                        </div>
                        <div><label class="font-semibold">Nama Item</label><input type="text" name="name" x-model="form.name" required class="mt-1 w-full rounded-xl border px-3 py-2"></div>
                        <div class="grid grid-cols-3 gap-3">
                            <div><label class="font-semibold">Tipe</label><select name="item_type" x-model="form.item_type" class="mt-1 w-full rounded-xl border px-2 py-2 bg-white">@foreach(['RAW_MATERIAL','WIP','FINISHED_GOOD','PACKAGING','AUXILIARY'] as $t)<option value="{{ $t }}">{{ $t }}</option>@endforeach</select></div>
                            <div><label class="font-semibold">Kategori</label><select name="category_id" x-model="form.category_id" class="mt-1 w-full rounded-xl border px-2 py-2 bg-white">@foreach($categories as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></div>
                            <div><label class="font-semibold">UOM</label><select name="unit_id" x-model="form.unit_id" class="mt-1 w-full rounded-xl border px-2 py-2 bg-white">@foreach($units as $u)<option value="{{ $u->id }}">{{ $u->code }}</option>@endforeach</select></div>
                        </div>
                        <div class="grid grid-cols-3 gap-3">
                            <div><label class="font-semibold">Min Stock</label><input type="number" step="0.01" name="min_stock" x-model="form.min_stock" class="mt-1 w-full rounded-xl border px-3 py-2"></div>
                            <div><label class="font-semibold">ROP</label><input type="number" step="0.01" name="reorder_point" x-model="form.reorder_point" class="mt-1 w-full rounded-xl border px-3 py-2"></div>
                            <div><label class="font-semibold">Std Cost</label><input type="number" step="0.01" name="standard_cost" x-model="form.standard_cost" class="mt-1 w-full rounded-xl border px-3 py-2"></div>
                        </div>
                        <label class="flex items-center gap-2"><input type="checkbox" name="is_active" value="1" :checked="form.is_active"> <span>Aktif</span></label>
                        <div class="flex justify-end gap-2 pt-2"><button type="button" @click="open=false" class="px-4 py-2 rounded-xl border">Batal</button><button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 text-white font-semibold">Simpan</button></div>
                    </form>
                </div>
            </div>
        </template>
    @endif
</div>
@endsection