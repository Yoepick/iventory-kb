@extends('layouts.app')

@section('title', 'Purchase Requisition (PR)')
@section('page_title', 'Purchase Requisition (PR)')
@section('page_subtitle', 'Ambil shortage dari Cek Stok PPIC atau isi PR manual, lalu ajukan ke Purchasing')

@section('content')
@php
    $catalogPayload = ($masterItems ?? collect())->map(fn ($mi) => [
        'id'            => (int) $mi->id,
        'sku'           => (string) $mi->sku,
        'name'          => (string) $mi->name,
        'category_name' => (string) ($mi->category_name ?? ''),
    ])->values();

    $selectedPrPayload = ($selectedPr ?? null) ? [
        'id'         => (int) $selectedPr->id,
        'pr_number'  => (string) $selectedPr->pr_number,
        'status'     => (string) $selectedPr->status,
        'notes'      => (string) ($selectedPr->notes ?? ''),
        'update_url' => route('purchasing.purchase-requisitions.update', $selectedPr),
        'items'      => $selectedPr->items->map(fn ($row) => [
            'item_id'       => (int) $row->item_id,
            'qty_requested' => (float) $row->qty_requested,
            'notes'         => (string) ($row->notes ?? ''),
        ])->values(),
    ] : null;
@endphp

<div class="space-y-5" x-data="manualPrForm({ items: @js($catalogPayload), selectedPr: @js($selectedPrPayload) })">
    @if ($errors->any())
        <div class="rounded-2xl bg-rose-50 border border-rose-200 px-4 py-3 text-xs text-rose-700">
            <ul class="list-disc list-inside space-y-0.5">
                @foreach ($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Header Filter & Tombol PR Manual --}}
    <div class="bg-white rounded-2xl border p-4 shadow-sm flex flex-wrap items-center justify-between gap-3 text-xs">
        <form method="GET" class="flex flex-wrap items-center gap-2">
            <select name="status" class="rounded-xl border px-3 py-2 bg-white font-semibold">
                <option value="ALL" @selected(($status ?? 'ALL') === 'ALL')>Semua Status</option>
                <option value="DRAFT" @selected(($status ?? '') === 'DRAFT')>DRAFT</option>
                <option value="SUBMITTED" @selected(($status ?? '') === 'SUBMITTED')>SUBMITTED (Di Purchasing)</option>
                <option value="APPROVED" @selected(($status ?? '') === 'APPROVED')>APPROVED</option>
            </select>
            <input type="text" name="q" value="{{ $search ?? '' }}" placeholder="Cari No. PR / No. SO..." class="rounded-xl border px-3 py-2 w-56">
            <button type="submit" class="px-4 py-2 rounded-xl bg-slate-900 text-white font-semibold hover:bg-slate-800">Filter</button>
        </form>

        @if ($abilities['create'] ?? false)
            <button
                type="button"
                @click="openCreate()"
                class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold shadow-sm transition"
            >
                + Buat PR Manual
            </button>
        @endif
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        {{-- Daftar PR --}}
        <div class="lg:col-span-5 bg-white rounded-2xl border shadow-sm overflow-hidden">
            <div class="px-4 py-3 bg-slate-950 text-white text-xs font-bold flex items-center justify-between">
                <span>Daftar Purchase Requisition</span>
                <span class="px-2 py-0.5 rounded-full bg-indigo-500/30 text-indigo-200 text-[10px]">{{ $requisitions->total() }}</span>
            </div>
            <div class="divide-y divide-slate-100">
                @forelse ($requisitions as $pr)
                    @php $active = ($selectedPr ?? null) && (int) $selectedPr->id === (int) $pr->id; @endphp
                    <a
                        href="{{ route('purchasing.purchase-requisitions.index', array_merge(request()->except('page'), ['pr_id' => $pr->id])) }}"
                        class="block px-4 py-3 text-xs transition {{ $active ? 'bg-indigo-50/80 border-l-4 border-indigo-600' : 'hover:bg-slate-50' }}"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-mono font-bold text-slate-900">{{ $pr->pr_number }}</span>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold
                                {{ $pr->status === 'APPROVED' ? 'bg-emerald-100 text-emerald-800' : ($pr->status === 'SUBMITTED' ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-700') }}">
                                {{ $pr->status }}
                            </span>
                        </div>
                        <div class="mt-1 flex items-center justify-between text-[11px] text-slate-500">
                            <span>{{ $pr->source_type }} · {{ $pr->items_count }} item</span>
                            <span>{{ $pr->salesOrder?->so_number ?? 'Non-SO' }}</span>
                        </div>
                    </a>
                @empty
                    <div class="p-6 text-center text-xs text-slate-400">Belum ada Purchase Requisition.</div>
                @endforelse
            </div>
            <div class="p-3 border-t border-slate-100">{{ $requisitions->links() }}</div>
        </div>

        {{-- Detail PR & Tombol Aksi --}}
        <div class="lg:col-span-7">
            @if ($selectedPr ?? null)
                @php
                    $canModify = ! in_array(strtoupper((string) $selectedPr->status), ['APPROVED', 'REJECTED', 'CANCELLED', 'CLOSED'], true);
                @endphp
                <div class="bg-white rounded-2xl border p-5 shadow-sm space-y-4 text-xs">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <p class="text-[11px] font-bold uppercase text-indigo-600">{{ $selectedPr->source_type }}</p>
                            <h2 class="text-lg font-extrabold text-slate-900 font-mono">{{ $selectedPr->pr_number }}</h2>
                            <p class="text-slate-500">
                                SO: <strong>{{ $selectedPr->salesOrder?->so_number ?? '-' }}</strong>
                                · Dibuat oleh: {{ $selectedPr->requestedBy?->name ?? 'Sistem' }}
                            </p>
                            @if ($selectedPr->notes)
                                <p class="text-slate-600 mt-1">{{ $selectedPr->notes }}</p>
                            @endif
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            @if ($canModify && ($abilities['update'] ?? false))
                                <button
                                    type="button"
                                    @click="openEdit()"
                                    class="px-3.5 py-2 rounded-xl border border-indigo-200 bg-indigo-50 hover:bg-indigo-100 text-indigo-700 font-bold transition"
                                >
                                    Edit PR
                                </button>
                            @endif

                            @if ($canModify && ($abilities['delete'] ?? false))
                                <form
                                    action="{{ route('purchasing.purchase-requisitions.destroy', $selectedPr) }}"
                                    method="POST"
                                    onsubmit="return confirm('Hapus PR {{ $selectedPr->pr_number }} sebelum approval? Tindakan ini tidak dapat dibatalkan.');"
                                >
                                    @csrf
                                    @method('DELETE')
                                    <button
                                        type="submit"
                                        class="px-3.5 py-2 rounded-xl border border-rose-200 bg-rose-50 hover:bg-rose-100 text-rose-700 font-bold transition"
                                    >
                                        Hapus
                                    </button>
                                </form>
                            @endif

                            @if ($selectedPr->status === 'DRAFT' && ($abilities['submit'] ?? false))
                                <form action="{{ route('purchasing.purchase-requisitions.submit', $selectedPr) }}" method="POST">
                                    @csrf
                                    <button type="submit" class="px-4 py-2 rounded-xl bg-amber-500 hover:bg-amber-600 text-slate-950 font-bold shadow-sm transition">
                                        Ajukan ke Purchasing
                                    </button>
                                </form>
                            @endif

                            @if ($selectedPr->status === 'SUBMITTED' && ($abilities['approve'] ?? false))
                                <form action="{{ route('purchasing.purchase-requisitions.approve', $selectedPr) }}" method="POST">
                                    @csrf
                                    <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold shadow-sm transition">
                                        Approve PR
                                    </button>
                                </form>
                            @endif
                        </div>
                    </div>

                    <div class="overflow-x-auto rounded-xl border">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-slate-900 text-slate-200 uppercase text-[10px]">
                                <tr>
                                    <th class="px-3 py-2.5">Item / SKU</th>
                                    <th class="px-3 py-2.5 text-right">Butuh</th>
                                    <th class="px-3 py-2.5 text-right">Avail</th>
                                    <th class="px-3 py-2.5 text-right">Qty PR</th>
                                    <th class="px-3 py-2.5">Catatan</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach ($selectedPr->items as $row)
                                    <tr>
                                        <td class="px-3 py-2.5">
                                            <span class="font-mono font-bold text-indigo-700">{{ $row->item?->sku ?? '-' }}</span>
                                            <span class="text-slate-800"> — {{ $row->item?->name ?? '-' }}</span>
                                        </td>
                                        <td class="px-3 py-2.5 text-right font-mono tabular-nums">{{ number_format((float) $row->qty_required, 2) }}</td>
                                        <td class="px-3 py-2.5 text-right font-mono tabular-nums">{{ number_format((float) $row->qty_available, 2) }}</td>
                                        <td class="px-3 py-2.5 text-right font-mono tabular-nums font-bold text-indigo-700">{{ number_format((float) $row->qty_requested, 2) }}</td>
                                        <td class="px-3 py-2.5 text-slate-500">{{ $row->notes }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @else
                <div class="bg-white rounded-2xl border p-8 text-center text-xs text-slate-400">
                    Pilih Purchase Requisition di sebelah kiri atau buat PR manual.
                </div>
            @endif
        </div>
    </div>

    {{-- Modal Buat / Edit PR --}}
    @if (($abilities['create'] ?? false) || ($abilities['update'] ?? false))
        <template x-teleport="body">
            <div x-cloak x-show="manualOpen" @keydown.escape.window="manualOpen = false" class="fixed inset-0 z-50 bg-slate-950/60 flex items-center justify-center p-4 overflow-y-auto">
                <div @click.outside="manualOpen = false" class="bg-white rounded-2xl border max-w-3xl w-full max-h-[90dvh] flex flex-col overflow-hidden shadow-2xl">
                    <div class="px-5 py-3.5 bg-slate-950 text-white flex items-center justify-between text-xs font-bold shrink-0">
                        <div>
                            <span x-text="mode === 'edit' ? ('Edit Purchase Requisition · ' + (selectedPr?.pr_number || '')) : 'Buat Purchase Requisition Manual'"></span>
                            <span class="ml-2 px-2 py-0.5 rounded-full bg-indigo-500/30 text-indigo-200 text-[10px]">{{ $categoryScopeLabel ?? '' }}</span>
                        </div>
                        <button type="button" @click="manualOpen = false" class="text-slate-400 hover:text-white">✕</button>
                    </div>

                    <form :action="formAction" method="POST" class="p-5 space-y-4 text-xs overflow-y-auto flex-1">
                        @csrf
                        <template x-if="mode === 'edit'">
                            <input type="hidden" name="_method" value="PUT">
                        </template>

                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Catatan PR</label>
                            <input type="text" name="notes" x-model="notes" class="w-full rounded-xl border px-3 py-2">
                        </div>

                        <div class="space-y-2">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="font-semibold text-slate-700">
                                    Pilih Item (Checkbox) · <span class="text-indigo-700 font-mono" x-text="selectedIds.length + ' dipilih'"></span>
                                </span>
                                <div class="flex items-center gap-1.5 text-[11px]">
                                    <button type="button" @click="selectFiltered()" class="px-2.5 py-1 rounded-lg border bg-slate-50 hover:bg-slate-100 font-semibold">Pilih Hasil Filter</button>
                                    <button type="button" @click="clearSelection()" class="px-2.5 py-1 rounded-lg border text-slate-600 hover:bg-slate-50">Kosongkan</button>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-12 gap-2">
                                <input type="text" x-model="search" placeholder="Cari SKU / nama item..." class="sm:col-span-8 rounded-xl border px-3 py-2">
                                <select x-model="categoryFilter" class="sm:col-span-4 rounded-xl border px-3 py-2 bg-white">
                                    <option value="">Semua Kategori</option>
                                    <template x-for="cat in categories" :key="cat">
                                        <option :value="cat" x-text="cat"></option>
                                    </template>
                                </select>
                            </div>

                            <div class="max-h-52 overflow-y-auto rounded-xl border divide-y divide-slate-100 bg-slate-50/40">
                                <template x-for="item in filteredCatalog" :key="item.id">
                                    <label class="flex items-center justify-between gap-3 px-3.5 py-2 cursor-pointer transition" :class="isSelected(item.id) ? 'bg-indigo-50/90' : 'bg-white hover:bg-slate-50'">
                                        <div class="flex items-center gap-2.5 min-w-0">
                                            <input type="checkbox" :checked="isSelected(item.id)" @change="toggleItem(item.id)" class="h-4 w-4 rounded border-slate-300 text-indigo-600 shrink-0">
                                            <div class="min-w-0">
                                                <span class="font-mono font-bold text-indigo-700" x-text="item.sku"></span>
                                                <span class="text-slate-800 ml-1" x-text="item.name"></span>
                                            </div>
                                        </div>
                                        <template x-if="item.category_name">
                                            <span class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-600 font-mono text-[10px] shrink-0" x-text="item.category_name"></span>
                                        </template>
                                    </label>
                                </template>
                            </div>
                        </div>

                        <div class="space-y-2" x-show="selectedIds.length > 0">
                            <span class="font-semibold text-slate-700">Qty & Catatan Item Terpilih</span>
                            <div class="rounded-xl border divide-y divide-slate-100">
                                <template x-for="(id, idx) in selectedIds" :key="id">
                                    <div class="grid grid-cols-12 gap-2 items-center p-2.5 bg-white">
                                        <input type="hidden" :name="`items[${idx}][item_id]`" :value="id">
                                        <div class="col-span-6 min-w-0">
                                            <p class="font-mono font-bold text-indigo-700 truncate" x-text="itemById(id)?.sku"></p>
                                            <p class="text-[11px] text-slate-600 truncate" x-text="itemById(id)?.name"></p>
                                        </div>
                                        <input type="number" step="0.0001" min="0.0001" :name="`items[${idx}][qty_requested]`" x-model.number="meta[id].qty_requested" required class="col-span-3 rounded-xl border px-2.5 py-1.5 font-mono">
                                        <input type="text" :name="`items[${idx}][notes]`" x-model="meta[id].notes" placeholder="Catatan" class="col-span-3 rounded-xl border px-2.5 py-1.5">
                                    </div>
                                </template>
                            </div>
                        </div>

                        <label class="inline-flex items-center gap-2 font-semibold text-slate-700" x-show="mode === 'create' || (selectedPr && selectedPr.status === 'DRAFT')">
                            <input type="checkbox" name="submit_now" value="1" class="rounded">
                            Langsung ajukan ke Purchasing setelah disimpan
                        </label>

                        <div class="flex justify-end gap-2 pt-2 border-t">
                            <button type="button" @click="manualOpen = false" class="px-4 py-2 rounded-xl border text-slate-600 font-semibold">Batal</button>
                            <button type="submit" :disabled="selectedIds.length === 0" class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-semibold disabled:opacity-50">
                                <span x-text="mode === 'edit' ? 'Simpan Perubahan' : 'Simpan PR'"></span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </template>
    @endif
</div>

<script>
    function manualPrForm(cfg) {
        const catalog = cfg.items || [];
        const selectedPr = cfg.selectedPr || null;
        const byId = Object.fromEntries(catalog.map(i => [Number(i.id), i]));
        const categories = Array.from(new Set(catalog.map(i => i.category_name).filter(Boolean))).sort();
        const createUrl = @json(route('purchasing.purchase-requisitions.manual'));

        return {
            manualOpen: false,
            mode: 'create',
            formAction: createUrl,
            selectedPr,
            catalog,
            byId,
            categories,
            search: '',
            categoryFilter: '',
            notes: '',
            selectedIds: [],
            meta: {},
            openCreate() {
                this.mode = 'create';
                this.formAction = createUrl;
                this.notes = '';
                this.selectedIds = [];
                this.meta = {};
                this.manualOpen = true;
            },
            openEdit() {
                if (!this.selectedPr) return;
                this.mode = 'edit';
                this.formAction = this.selectedPr.update_url;
                this.notes = this.selectedPr.notes || '';
                const ids = [];
                const meta = {};
                for (const row of (this.selectedPr.items || [])) {
                    const num = Number(row.item_id);
                    if (!num) continue;
                    ids.push(num);
                    meta[num] = {
                        qty_requested: Number(row.qty_requested) || 1,
                        notes: row.notes || '',
                    };
                }
                this.selectedIds = Array.from(new Set(ids));
                this.meta = meta;
                this.manualOpen = true;
            },
            get filteredCatalog() {
                const q = this.search.trim().toLowerCase();
                return this.catalog.filter(item => {
                    const matchCat = !this.categoryFilter || item.category_name === this.categoryFilter;
                    const matchQ = !q
                        || item.sku.toLowerCase().includes(q)
                        || item.name.toLowerCase().includes(q)
                        || item.category_name.toLowerCase().includes(q);
                    return matchCat && matchQ;
                });
            },
            itemById(id) {
                return this.byId[Number(id)] || null;
            },
            isSelected(id) {
                return this.selectedIds.includes(Number(id));
            },
            toggleItem(id) {
                const num = Number(id);
                if (this.isSelected(num)) {
                    this.selectedIds = this.selectedIds.filter(v => v !== num);
                } else {
                    if (!this.meta[num]) {
                        this.meta[num] = { qty_requested: 1, notes: '' };
                    }
                    this.selectedIds = [...this.selectedIds, num];
                }
            },
            selectFiltered() {
                const next = new Set(this.selectedIds);
                for (const item of this.filteredCatalog) {
                    const num = Number(item.id);
                    next.add(num);
                    if (!this.meta[num]) {
                        this.meta[num] = { qty_requested: 1, notes: '' };
                    }
                }
                this.selectedIds = Array.from(next);
            },
            clearSelection() {
                this.selectedIds = [];
            },
        };
    }
</script>
@endsection