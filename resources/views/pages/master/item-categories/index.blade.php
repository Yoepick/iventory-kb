@extends('layouts.app')

@section('title', 'Kategori Item')
@section('page_title', 'Kategori Item')
@section('page_subtitle', 'Klasifikasi RAW_MATERIAL, WIP, FINISHED_GOOD, PACKAGING & AUXILIARY')

@section('content')
@php
    $authUser = auth()->user();
    $authEmp = $authUser instanceof \App\Models\Employee
        ? $authUser
        : ($authUser?->employee ?? $authUser);

    if ($authEmp && method_exists($authEmp, 'loadMissing')) {
        $authEmp->loadMissing('jobLevel.roles.permissions');
    }

    $hasCategoryPerm = function (string $action) use ($authEmp): bool {
        if (
            \App\Support\PermissionGate::allows('item_category', $action)
            || \App\Support\PermissionGate::allows('item_categories', $action)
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
            'view'   => ['menu.item_categories.view', 'item_categories.view', 'item_category.view', 'item_categories.all', 'item_category.all', 'menu.master.view', 'menu.items.view'],
            'create' => ['item_categories.create', 'item_category.create', 'item_categories.all', 'item_category.all'],
            'update' => ['item_categories.update', 'item_category.update', 'item_categories.all', 'item_category.all'],
            'delete' => ['item_categories.delete', 'item_category.delete', 'item_categories.all', 'item_category.all'],
            default  => ["item_categories.{$action}", "item_category.{$action}", 'item_categories.all', 'item_category.all'],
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

    $canCreateCategory = $hasCategoryPerm('create');
    $canUpdateCategory = $hasCategoryPerm('update');
    $canDeleteCategory = $hasCategoryPerm('delete');
@endphp

<div x-data="{ open: false, isEdit: false, action: @js(route('master.item-categories.store')), form: { code: '', name: '', description: '', is_active: true } }" class="space-y-5">
    <div class="bg-white rounded-2xl border p-4 shadow-sm flex flex-wrap justify-between gap-3">
        <form method="GET" class="flex gap-2">
            <input type="text" name="q" value="{{ $search }}" placeholder="Cari kategori..." class="text-xs rounded-xl border px-3 py-2 w-60">
            <button type="submit" class="px-3.5 py-2 rounded-xl border text-xs font-semibold hover:bg-slate-50">Cari</button>
        </form>

        @if ($canCreateCategory)
            <button
                type="button"
                @click="isEdit=false; action=@js(route('master.item-categories.store')); form={code:'',name:'',description:'',is_active:true}; open=true"
                class="px-4 py-2 rounded-xl bg-slate-950 text-white text-xs font-semibold hover:bg-slate-800 transition"
            >+ Kategori</button>
        @endif
    </div>

    <div class="bg-white rounded-2xl border shadow-sm overflow-hidden">
        <table class="w-full text-left text-xs">
            <thead class="bg-slate-950 text-slate-200 uppercase text-[10px]">
                <tr>
                    <th class="px-4 py-3">Kode</th>
                    <th class="px-4 py-3">Nama Kategori</th>
                    <th class="px-4 py-3">Deskripsi</th>
                    <th class="px-4 py-3 text-right">Jumlah SKU</th>
                    <th class="px-4 py-3 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach ($categories as $cat)
                    <tr class="hover:bg-slate-50">
                        <td class="px-4 py-3 font-mono font-bold">{{ $cat->code }}</td>
                        <td class="px-4 py-3 font-semibold">{{ $cat->name }}</td>
                        <td class="px-4 py-3 text-slate-500">{{ $cat->description ?: '-' }}</td>
                        <td class="px-4 py-3 text-right font-mono">{{ $cat->items_count }}</td>
                        <td class="px-4 py-3 text-right space-x-2 whitespace-nowrap">
                            @if ($canUpdateCategory)
                                <button
                                    type="button"
                                    @click='isEdit=true; action="{{ route('master.item-categories.update', $cat) }}"; form=@json($cat); open=true'
                                    class="text-indigo-600 font-semibold hover:underline"
                                >Edit</button>
                            @endif

                            @if ($canDeleteCategory)
                                <form action="{{ route('master.item-categories.destroy', $cat) }}" method="POST" class="inline" onsubmit="return confirm('Hapus kategori?')">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="text-rose-600 font-semibold hover:underline">Hapus</button>
                                </form>
                            @endif

                            @unless ($canUpdateCategory || $canDeleteCategory)
                                <span class="text-slate-400">—</span>
                            @endunless
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        @include('partials.pagination', ['paginator' => $categories, 'showPerPage' => true])
    </div>

    @if ($canCreateCategory || $canUpdateCategory)
        <template x-teleport="body">
            <div x-cloak x-show="open" @keydown.escape.window="open=false" class="inv-modal-backdrop flex items-center justify-center p-4">
                <div @click.outside="open=false" class="bg-white rounded-2xl max-w-md w-full overflow-hidden shadow-2xl text-xs">
                    <div class="px-5 py-4 bg-slate-950 text-white font-bold flex justify-between">
                        <span x-text="isEdit ? 'Edit Kategori' : 'Tambah Kategori'"></span>
                        <button type="button" @click="open=false" class="text-slate-400 hover:text-white">✕</button>
                    </div>
                    <form :action="action" method="POST" class="p-5 space-y-3">
                        @csrf
                        <template x-if="isEdit"><input type="hidden" name="_method" value="PUT"></template>
                        <div><label class="font-semibold">Kode</label><input type="text" name="code" x-model="form.code" required class="mt-1 w-full rounded-xl border px-3 py-2 uppercase"></div>
                        <div><label class="font-semibold">Nama</label><input type="text" name="name" x-model="form.name" required class="mt-1 w-full rounded-xl border px-3 py-2"></div>
                        <div><label class="font-semibold">Deskripsi</label><input type="text" name="description" x-model="form.description" class="mt-1 w-full rounded-xl border px-3 py-2"></div>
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