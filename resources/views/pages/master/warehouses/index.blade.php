@extends('layouts.app')

@section('title', 'Master Gudang')
@section('page_title', 'Master Gudang (Multi Warehouse)')
@section('page_subtitle', 'Kelola gudang Bahan Baku, WIP, Finish Goods, IT, Non-Produksi (Listrik/Umum), Sparepart beserta admin masing-masing')

@section('content')
@php
    $payloadWarehouses = $warehouses->getCollection()->map(fn ($w) => [
        'id'               => $w->id,
        'code'             => $w->code,
        'name'             => $w->name,
        'type'             => $w->type,
        'department_id'    => $w->department_id,
        'department_name'  => $w->department?->name,
        'bc_doc_type'      => $w->bc_doc_type ?? '',
        'location'         => $w->location ?? '',
        'description'      => $w->description ?? '',
        'is_bonded'        => (bool) $w->is_bonded,
        'is_mrp_included'  => (bool) $w->is_mrp_included,
        'is_active'        => (bool) $w->is_active,
        'admin_ids'        => $w->admins->pluck('id')->map(fn ($v) => (int) $v)->values(),
        'primary_admin_id' => $w->admins->first(fn ($a) => (bool) ($a->pivot?->is_primary ?? false))?->id,
        'admins'           => $w->admins->map(fn ($a) => [
            'id'         => $a->id,
            'name'       => $a->name,
            'is_primary' => (bool) ($a->pivot?->is_primary ?? false),
        ])->values(),
    ])->values();
@endphp

<div
    x-data="warehousePage({
        warehouses: @js($payloadWarehouses),
        types: @js($types),
        urls: {
            store: @js(route('master.warehouses.store')),
            base: @js(url('/master/warehouses')),
        },
    })"
    class="space-y-5"
>
    {{-- KPI Cards --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-2xl border p-4 shadow-sm">
            <p class="text-[11px] font-bold text-slate-500 uppercase">Total Gudang</p>
            <p class="text-2xl font-extrabold mt-1">{{ $stats['total'] }}</p>
        </div>
        <div class="bg-white rounded-2xl border p-4 shadow-sm">
            <p class="text-[11px] font-bold text-emerald-700 uppercase">Gudang Aktif</p>
            <p class="text-2xl font-extrabold mt-1 text-emerald-700">{{ $stats['active'] }}</p>
        </div>
        <div class="bg-white rounded-2xl border p-4 shadow-sm">
            <p class="text-[11px] font-bold text-indigo-700 uppercase">Kawasan Berikat</p>
            <p class="text-2xl font-extrabold mt-1 text-indigo-700">{{ $stats['bonded'] }}</p>
        </div>
        <div class="bg-white rounded-2xl border p-4 shadow-sm">
            <p class="text-[11px] font-bold text-cyan-700 uppercase">Ikut Cek Stok MRP</p>
            <p class="text-2xl font-extrabold mt-1 text-cyan-700">{{ $stats['mrp'] }}</p>
        </div>
    </div>

    {{-- Filter & CTA --}}
    <form method="GET" class="bg-white rounded-2xl border p-4 shadow-sm flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap gap-1.5">
            <button type="submit" name="type" value="ALL" class="px-3 py-1.5 rounded-xl text-xs font-semibold {{ $type === 'ALL' ? 'bg-slate-950 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}">
                Semua
            </button>
            @foreach ($types as $k => $lbl)
                <button type="submit" name="type" value="{{ $k }}" class="px-3 py-1.5 rounded-xl text-xs font-semibold {{ $type === $k ? 'bg-slate-950 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}">
                    {{ $lbl }}
                </button>
            @endforeach
        </div>
        <div class="flex gap-2">
            <input type="text" name="q" value="{{ $search }}" placeholder="Cari kode / nama / lokasi..." class="text-xs rounded-xl border px-3 py-2 w-60">
            <button class="px-3.5 py-2 rounded-xl border text-xs font-semibold">Cari</button>
            @if ($abilities['create'] ?? false)
                <button type="button" @click="openForm()" class="px-4 py-2 rounded-xl bg-gradient-to-r from-indigo-600 to-cyan-600 text-white text-xs font-semibold shadow-sm">
                    + Tambah Gudang
                </button>
            @endif
        </div>
    </form>

    {{-- Table --}}
    <div class="bg-white rounded-2xl border shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-950 text-slate-200 uppercase text-[10px]">
                    <tr>
                        <th class="px-4 py-3">Kode / Nama Gudang</th>
                        <th class="px-4 py-3">Tipe</th>
                        <th class="px-4 py-3">BC / Atribut</th>
                        <th class="px-4 py-3">Admin Gudang</th>
                        <th class="px-4 py-3 text-center">Status</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($warehouses as $w)
                        <tr class="hover:bg-indigo-50/40">
                            <td class="px-4 py-3">
                                <p class="font-mono font-bold text-slate-900">{{ $w->code }}</p>
                                <p class="font-semibold text-slate-700">{{ $w->name }}</p>
                                @if ($w->location)
                                    <p class="text-[11px] text-slate-500">{{ $w->location }}</p>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <span class="px-2 py-0.5 rounded-lg bg-slate-100 text-slate-700 font-semibold text-[11px]">
                                    {{ $types[$w->type] ?? $w->type }}
                                </span>
                                @if ($w->department)
                                    <p class="text-[10px] text-slate-400 mt-1">Dept: {{ $w->department->name }}</p>
                                @endif
                            </td>
                            <td class="px-4 py-3 space-x-1 whitespace-nowrap">
                                @if ($w->bc_doc_type)
                                    <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 font-mono text-[10px] font-bold">{{ $w->bc_doc_type }}</span>
                                @endif
                                @if ($w->is_bonded)
                                    <span class="px-2 py-0.5 rounded bg-indigo-100 text-indigo-800 text-[10px] font-bold">BONDED</span>
                                @endif
                                @if ($w->is_mrp_included)
                                    <span class="px-2 py-0.5 rounded bg-cyan-100 text-cyan-800 text-[10px] font-bold">MRP</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                @forelse ($w->admins as $adm)
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 mr-1 mb-1 rounded-full text-[10px] font-semibold {{ ($adm->pivot?->is_primary ?? false) ? 'bg-amber-100 text-amber-900 border border-amber-200' : 'bg-slate-100 text-slate-700' }}">
                                        {{ $adm->name }}
                                        @if ($adm->pivot?->is_primary ?? false)
                                            <span class="text-[9px] uppercase font-bold">PIC</span>
                                        @endif
                                    </span>
                                @empty
                                    <span class="text-[11px] text-slate-400 italic">Belum diatur</span>
                                @endforelse
                            </td>
                            <td class="px-4 py-3 text-center">
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold {{ $w->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' }}">
                                    {{ $w->is_active ? 'AKTIF' : 'NONAKTIF' }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1.5">
                                    <button
                                        type="button"
                                        @click="openDetail({{ $w->id }})"
                                        class="inline-flex items-center gap-1 px-2 py-1 rounded-lg text-cyan-700 bg-cyan-50/80 border border-cyan-200/80 hover:bg-cyan-100 font-semibold transition"
                                    >
                                        <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                        </svg>
                                        <span>Detail</span>
                                    </button>
                                    @if ($abilities['update'] ?? false)
                                        <button
                                            type="button"
                                            @click="openForm({{ $w->id }})"
                                            class="inline-flex items-center gap-1 px-2 py-1 rounded-lg text-indigo-600 hover:bg-indigo-50 font-semibold transition"
                                        >
                                            <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                            </svg>
                                            <span>Edit</span>
                                        </button>
                                    @endif
                                    @if ($abilities['delete'] ?? false)
                                        <form action="{{ route('master.warehouses.destroy', $w) }}" method="POST" class="inline" onsubmit="return confirm('Hapus gudang {{ $w->code }}?')">
                                            @csrf
                                            @method('DELETE')
                                            <button
                                                type="submit"
                                                class="inline-flex items-center gap-1 px-2 py-1 rounded-lg text-rose-600 hover:bg-rose-50 font-semibold transition"
                                            >
                                                <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                                </svg>
                                                <span>Hapus</span>
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-8 text-center text-slate-400">Belum ada data gudang.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('partials.pagination', ['paginator' => $warehouses, 'showPerPage' => false])
    </div>

    {{-- Modal Create / Edit --}}
    <template x-teleport="body">
        <div x-cloak x-show="formModal.open" class="inv-modal-backdrop flex items-center justify-center p-4 overflow-y-auto">
            <div @click.outside="closeAllModals()" class="bg-white rounded-2xl max-w-2xl w-full overflow-hidden shadow-2xl text-xs my-auto">
                <div class="px-6 py-4 bg-slate-950 text-white font-bold flex justify-between">
                    <span x-text="formModal.isEdit ? `Edit Gudang · ${form.code}` : 'Tambah Gudang Baru'"></span>
                    <button type="button" @click="closeAllModals()">✕</button>
                </div>
                <form :action="formModal.action" method="POST" class="p-6 space-y-4">
                    @csrf
                    <template x-if="formModal.isEdit"><input type="hidden" name="_method" value="PUT"></template>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label class="font-semibold">Kode Gudang</label>
                            <input type="text" name="code" x-model="form.code" required placeholder="WH-IT" class="mt-1 w-full rounded-xl border px-3 py-2 uppercase font-mono">
                        </div>
                        <div class="sm:col-span-2">
                            <label class="font-semibold">Nama Gudang</label>
                            <input type="text" name="name" x-model="form.name" required placeholder="Gudang IT & Perangkat" class="mt-1 w-full rounded-xl border px-3 py-2">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label class="font-semibold">Tipe Gudang</label>
                            <select name="type" x-model="form.type" required class="mt-1 w-full rounded-xl border px-3 py-2 bg-white">
                                @foreach ($types as $k => $lbl)
                                    <option value="{{ $k }}">{{ $lbl }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="font-semibold">Departemen Terkait</label>
                            <select name="department_id" x-model="form.department_id" class="mt-1 w-full rounded-xl border px-3 py-2 bg-white">
                                <option value="">— Opsional —</option>
                                @foreach ($departments as $d)
                                    <option value="{{ $d->id }}">{{ $d->code }} — {{ $d->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="font-semibold">Kategori Dokumen BC</label>
                            <select name="bc_doc_type" x-model="form.bc_doc_type" class="mt-1 w-full rounded-xl border px-3 py-2 bg-white">
                                <option value="">— Campuran / Tidak Ada —</option>
                                <option value="BC_27">BC_27</option>
                                <option value="BC_30">BC_30</option>
                                <option value="BC_41">BC_41</option>
                                <option value="NON_BC">NON_BC</option>
                            </select>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="font-semibold">Lokasi / Area</label>
                            <input type="text" name="location" x-model="form.location" placeholder="Contoh: Ruang IT Lt. 2" class="mt-1 w-full rounded-xl border px-3 py-2">
                        </div>
                        <div>
                            <label class="font-semibold">PIC / Admin Utama</label>
                            <select name="primary_admin_id" x-model="form.primary_admin_id" class="mt-1 w-full rounded-xl border px-3 py-2 bg-white">
                                <option value="">— Pilih PIC —</option>
                                @foreach ($employees as $emp)
                                    <option value="{{ $emp->id }}">{{ $emp->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div>
                        <label class="font-semibold">Admin Gudang (boleh pilih lebih dari 1)</label>
                        <div class="mt-1 max-h-36 overflow-y-auto border rounded-xl p-3 bg-slate-50 grid grid-cols-1 sm:grid-cols-2 gap-1.5">
                            @foreach ($employees as $emp)
                                <label class="flex items-center gap-2 text-xs text-slate-700">
                                    <input
                                        type="checkbox"
                                        name="admin_ids[]"
                                        value="{{ $emp->id }}"
                                        :checked="form.admin_ids.includes({{ $emp->id }})"
                                        @change="toggleAdmin({{ $emp->id }}, $event.target.checked)"
                                        class="rounded"
                                    >
                                    <span>{{ $emp->name }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>

                    <div>
                        <label class="font-semibold">Deskripsi</label>
                        <textarea name="description" rows="2" x-model="form.description" class="mt-1 w-full rounded-xl border px-3 py-2" placeholder="Keterangan fungsi gudang..."></textarea>
                    </div>

                    <div class="flex flex-wrap items-center gap-5 bg-slate-50 border rounded-xl p-3">
                        <label class="flex items-center gap-2 font-semibold text-indigo-700">
                            <input type="checkbox" name="is_bonded" value="1" x-model="form.is_bonded" class="rounded">
                            <span>Gudang Kawasan Berikat (Bonded)</span>
                        </label>
                        <label class="flex items-center gap-2 font-semibold text-cyan-700">
                            <input type="checkbox" name="is_mrp_included" value="1" x-model="form.is_mrp_included" class="rounded">
                            <span>Ikut Cek Stok MRP / SO</span>
                        </label>
                        <label class="flex items-center gap-2 font-semibold text-emerald-700">
                            <input type="checkbox" name="is_active" value="1" x-model="form.is_active" class="rounded">
                            <span>Aktif</span>
                        </label>
                    </div>

                    <div class="flex justify-end gap-2 pt-1">
                        <button type="button" @click="closeAllModals()" class="px-4 py-2 rounded-xl border">Batal</button>
                        <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-semibold">Simpan Gudang</button>
                    </div>
                </form>
            </div>
        </div>
    </template>

    {{-- Modal Detail --}}
    <template x-teleport="body">
        <div x-cloak x-show="detailModal.open" class="inv-modal-backdrop flex items-center justify-center p-4">
            <div @click.outside="closeAllModals()" class="bg-white rounded-2xl max-w-lg w-full overflow-hidden shadow-2xl text-xs">
                <div class="px-6 py-4 bg-slate-950 text-white font-bold flex justify-between">
                    <span x-text="`${detailModal.data?.code || ''} · ${detailModal.data?.name || ''}`"></span>
                    <button type="button" @click="closeAllModals()">✕</button>
                </div>
                <div class="p-6 space-y-3" x-if="detailModal.data">
                    <div class="grid grid-cols-2 gap-3">
                        <div class="bg-slate-50 rounded-xl p-3 border">
                            <p class="text-[10px] uppercase font-bold text-slate-400">Tipe</p>
                            <p class="font-semibold text-slate-800 mt-0.5" x-text="types[detailModal.data.type] || detailModal.data.type"></p>
                        </div>
                        <div class="bg-slate-50 rounded-xl p-3 border">
                            <p class="text-[10px] uppercase font-bold text-slate-400">Lokasi</p>
                            <p class="font-semibold text-slate-800 mt-0.5" x-text="detailModal.data.location || '-'"></p>
                        </div>
                    </div>
                    <div class="bg-slate-50 rounded-xl p-3 border">
                        <p class="text-[10px] uppercase font-bold text-slate-400 mb-1.5">Admin Gudang</p>
                        <div class="flex flex-wrap gap-1.5">
                            <template x-for="adm in detailModal.data.admins" :key="adm.id">
                                <span
                                    class="px-2 py-0.5 rounded-full text-[10px] font-semibold"
                                    :class="adm.is_primary ? 'bg-amber-100 text-amber-900 border border-amber-200' : 'bg-white border text-slate-700'"
                                    x-text="adm.is_primary ? `${adm.name} (PIC)` : adm.name"
                                ></span>
                            </template>
                            <template x-if="!detailModal.data.admins || detailModal.data.admins.length === 0">
                                <span class="text-slate-400 italic">Belum ada admin ditugaskan.</span>
                            </template>
                        </div>
                    </div>
                    <div class="bg-slate-50 rounded-xl p-3 border">
                        <p class="text-[10px] uppercase font-bold text-slate-400">Deskripsi</p>
                        <p class="text-slate-700 mt-0.5" x-text="detailModal.data.description || '-'"></p>
                    </div>
                </div>
            </div>
        </div>
    </template>
</div>

<script>
function warehousePage(cfg) {
    const emptyForm = () => ({
        code: '',
        name: '',
        type: 'RAW_MATERIAL',
        department_id: '',
        bc_doc_type: 'NON_BC',
        location: '',
        description: '',
        is_bonded: false,
        is_mrp_included: false,
        is_active: true,
        admin_ids: [],
        primary_admin_id: '',
    });

    return {
        warehouses: cfg.warehouses || [],
        types: cfg.types || {},
        urls: cfg.urls,
        form: emptyForm(),
        formModal: { open: false, isEdit: false, action: '' },
        detailModal: { open: false, data: null },

        syncModalLock() {
            const anyOpen = this.formModal.open || this.detailModal.open;
            window.dispatchEvent(new CustomEvent('inv-modal-toggle', { detail: { open: anyOpen } }));
        },
        closeAllModals() {
            this.formModal.open = false;
            this.detailModal.open = false;
            this.syncModalLock();
        },
        toggleAdmin(empId, checked) {
            const id = Number(empId);
            if (checked) {
                if (!this.form.admin_ids.includes(id)) this.form.admin_ids.push(id);
            } else {
                this.form.admin_ids = this.form.admin_ids.filter((x) => x !== id);
                if (Number(this.form.primary_admin_id) === id) this.form.primary_admin_id = '';
            }
        },
        openForm(id = null) {
            this.closeAllModals();
            if (id) {
                const w = this.warehouses.find((x) => Number(x.id) === Number(id));
                if (!w) return;
                this.formModal = { open: true, isEdit: true, action: `${this.urls.base}/${w.id}` };
                this.form = {
                    ...emptyForm(),
                    ...w,
                    department_id: w.department_id ?? '',
                    primary_admin_id: w.primary_admin_id ?? '',
                    admin_ids: Array.isArray(w.admin_ids) ? [...w.admin_ids] : [],
                };
            } else {
                this.formModal = { open: true, isEdit: false, action: this.urls.store };
                this.form = emptyForm();
            }
            this.syncModalLock();
        },
        openDetail(id) {
            const w = this.warehouses.find((x) => Number(x.id) === Number(id));
            if (!w) return;
            this.closeAllModals();
            this.detailModal = { open: true, data: w };
            this.syncModalLock();
        },
    };
}
</script>
@endsection