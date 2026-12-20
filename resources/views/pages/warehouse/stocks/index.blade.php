@extends('layouts.app')

@section('title', 'Stok per Gudang & BC')
@section('page_title', 'Stok per Gudang & BC')
@section('page_subtitle', 'Saldo On-Hand, Reserved, Available, dan Stok Awal / Penyesuaian terfilter sesuai role & admin gudang')

@section('content')
@php
    $payloadStocks = $stocks->getCollection()->map(function ($s) {
        $avail = max(0, (float) $s->qty_on_hand - (float) $s->qty_reserved);
        $sku = trim((string) ($s->item?->sku ?? ''));
        return [
            'id'             => $s->id,
            'warehouse_id'   => (int) $s->warehouse_id,
            'warehouse_code' => $s->warehouse?->code ?? '',
            'warehouse_name' => $s->warehouse?->name ?? '',
            'is_mrp'         => (bool) ($s->warehouse?->is_mrp_included ?? false),
            'item_id'        => (int) $s->item_id,
            'item_code'      => $sku !== '' ? $sku : ('ITM-' . $s->item_id),
            'item_name'      => $s->item?->name ?? '',
            'bc_doc_type'    => $s->bc_doc_type,
            'qty_on_hand'    => (float) $s->qty_on_hand,
            'qty_reserved'   => (float) $s->qty_reserved,
            'qty_available'  => $avail,
            'min_stock'      => (float) $s->min_stock,
            'rack_location'  => $s->rack_location ?? '',
            'movements'      => $s->movements->map(fn ($m) => [
                'id'             => $m->id,
                'movement_type'  => $m->movement_type,
                'qty_before'     => (float) $m->qty_before,
                'qty_delta'      => (float) $m->qty_delta,
                'qty_after'      => (float) $m->qty_after,
                'reference_code' => $m->reference_code ?? '-',
                'reason'         => $m->reason ?? '-',
                'by_name'        => $m->employee?->name ?? 'Sistem',
                'created_at'     => $m->created_at?->format('d/m/Y H:i'),
            ])->values(),
        ];
    })->values();

    $currentPage = $stocks->currentPage();
    $lastPage    = $stocks->lastPage();
    $perPageVal  = $stocks->perPage();
    $totalRows   = $stocks->total();
    $fromRow     = $stocks->firstItem() ?? 0;
    $toRow       = $stocks->lastItem() ?? 0;

    $defaultWhId = $warehouses->count() === 1 ? (int) $warehouses->first()->id : null;

    $pageWindow = [];
    if ($lastPage <= 7) {
        $pageWindow = range(1, $lastPage);
    } else {
        $pageWindow[] = 1;
        $left = max(2, $currentPage - 1);
        $right = min($lastPage - 1, $currentPage + 1);
        if ($left > 2) {
            $pageWindow[] = '...';
        }
        for ($i = $left; $i <= $right; $i++) {
            $pageWindow[] = $i;
        }
        if ($right < $lastPage - 1) {
            $pageWindow[] = '...';
        }
        $pageWindow[] = $lastPage;
    }
@endphp

<div
    x-data="warehouseStockPage({
        stocks: @js($payloadStocks),
        adjustUrl: @js(route('warehouse.stocks.adjust')),
        defaultWarehouseId: @js($defaultWhId),
    })"
    class="space-y-5"
>
    @if ($errors->any())
        <div class="rounded-2xl bg-rose-50 border border-rose-200 px-4 py-3 text-xs text-rose-700">
            <p class="font-bold mb-1">Periksa kembali input penyesuaian stok:</p>
            <ul class="list-disc list-inside space-y-0.5">
                @foreach ($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if (is_array($allowedWhIds) && count($allowedWhIds) === 0)
        <div class="rounded-2xl bg-amber-50 border border-amber-200 px-4 py-3 text-xs text-amber-900">
            Akun Anda belum ditugaskan sebagai admin pada gudang manapun di <strong>Master Gudang</strong>. Hubungi SUPER_ADMIN untuk mapping di <code>role_warehouses</code> atau <code>warehouse_admins</code>.
        </div>
    @endif

    {{-- KPI Cards --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-2xl border p-4 shadow-sm">
            <p class="text-[11px] font-bold text-slate-500 uppercase">Baris Stok (BC)</p>
            <p class="text-2xl font-extrabold mt-1">{{ number_format($stats['rows']) }}</p>
        </div>
        <div class="bg-white rounded-2xl border p-4 shadow-sm">
            <p class="text-[11px] font-bold text-slate-700 uppercase">Total On-Hand</p>
            <p class="text-2xl font-extrabold mt-1 text-slate-900">{{ number_format($stats['on_hand'], 2) }}</p>
        </div>
        <div class="bg-white rounded-2xl border p-4 shadow-sm">
            <p class="text-[11px] font-bold text-amber-700 uppercase">Total Reserved</p>
            <p class="text-2xl font-extrabold mt-1 text-amber-700">{{ number_format($stats['reserved'], 2) }}</p>
        </div>
        <div class="bg-white rounded-2xl border p-4 shadow-sm">
            <p class="text-[11px] font-bold text-rose-700 uppercase">Low / Min Stock</p>
            <p class="text-2xl font-extrabold mt-1 text-rose-700">{{ number_format($stats['low_stock']) }}</p>
        </div>
    </div>

    {{-- Filter & Action Bar --}}
    <form method="GET" class="bg-white rounded-2xl border p-4 shadow-sm grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-2.5 items-center text-xs">
        <input type="hidden" name="per_page" value="{{ $perPageVal }}">

        <select name="warehouse_id" class="rounded-xl border px-3 py-2 bg-white font-semibold">
            <option value="ALL" @selected((string) $warehouseId === 'ALL')>Semua Gudang (Akses Anda)</option>
            @foreach ($warehouses as $wh)
                <option value="{{ $wh->id }}" @selected((string) $warehouseId === (string) $wh->id)>
                    {{ $wh->code }} — {{ $wh->name }}
                </option>
            @endforeach
        </select>

        <select name="bc_doc_type" class="rounded-xl border px-3 py-2 bg-white font-semibold">
            <option value="ALL" @selected($bcType === 'ALL')>Semua Dokumen BC</option>
            @foreach (\App\Models\WarehouseStock::BC_TYPES as $k => $lbl)
                <option value="{{ $k }}" @selected($bcType === $k)>{{ $lbl }}</option>
            @endforeach
        </select>

        <select name="mrp" class="rounded-xl border px-3 py-2 bg-white font-semibold">
            <option value="ALL" @selected($mrpFilter === 'ALL')>MRP & Non-MRP</option>
            <option value="MRP" @selected($mrpFilter === 'MRP')>Hanya MRP (Produksi)</option>
            <option value="NON_MRP" @selected($mrpFilter === 'NON_MRP')>Non-MRP (IT/Listrik/SP)</option>
        </select>

        <input type="text" name="q" value="{{ $search }}" placeholder="Cari SKU / ID item / nama / rak..." class="rounded-xl border px-3 py-2">

        <button type="submit" class="px-3.5 py-2 rounded-xl border border-slate-300 bg-slate-900 text-white font-semibold hover:bg-slate-800">
            Filter
        </button>

        @if ($abilities['adjust'] ?? false)
            <button type="button" @click="openAdjust()" class="px-3.5 py-2 rounded-xl bg-gradient-to-r from-indigo-600 to-cyan-600 text-white font-semibold shadow-sm inline-flex items-center justify-center gap-1.5">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/>
                </svg>
                <span>Stok Awal / Adjust</span>
            </button>
        @endif
    </form>

    {{-- Table --}}
    <div class="bg-white rounded-2xl border shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-950 text-slate-200 uppercase text-[10px]">
                    <tr>
                        <th class="px-4 py-3">Gudang</th>
                        <th class="px-4 py-3">Item / SKU</th>
                        <th class="px-4 py-3">BC</th>
                        <th class="px-4 py-3 text-right">On-Hand</th>
                        <th class="px-4 py-3 text-right">Reserved</th>
                        <th class="px-4 py-3 text-right">Available</th>
                        <th class="px-4 py-3">Rak / Min</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($stocks as $s)
                        @php
                            $avail = max(0, (float) $s->qty_on_hand - (float) $s->qty_reserved);
                            $sku   = trim((string) ($s->item?->sku ?? ''));
                        @endphp
                        <tr class="hover:bg-indigo-50/40">
                            <td class="px-4 py-3">
                                <p class="font-mono font-bold text-slate-900">{{ $s->warehouse?->code }}</p>
                                <p class="text-[11px] text-slate-600">{{ $s->warehouse?->name }}</p>
                                <span class="inline-block mt-0.5 px-1.5 py-0.2 rounded text-[9px] font-bold {{ ($s->warehouse?->is_mrp_included ?? false) ? 'bg-cyan-100 text-cyan-800' : 'bg-slate-100 text-slate-600' }}">
                                    {{ ($s->warehouse?->is_mrp_included ?? false) ? 'MRP' : 'NON-MRP' }}
                                </span>
                            </td>
                            <td class="px-4 py-3">
                                <p class="font-mono font-semibold text-indigo-700">{{ $sku !== '' ? $sku : ('ITM-' . $s->item_id) }}</p>
                                <p class="text-slate-800 font-medium">{{ $s->item?->name }}</p>
                            </td>
                            <td class="px-4 py-3">
                                <span class="px-2 py-0.5 rounded bg-slate-100 font-mono font-bold text-[10px] text-slate-700">
                                    {{ $s->bc_doc_type }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right font-mono font-bold text-slate-900">{{ number_format((float) $s->qty_on_hand, 2) }}</td>
                            <td class="px-4 py-3 text-right font-mono font-semibold text-amber-700">{{ number_format((float) $s->qty_reserved, 2) }}</td>
                            <td class="px-4 py-3 text-right font-mono font-extrabold {{ $avail <= (float) $s->min_stock ? 'text-rose-600' : 'text-emerald-700' }}">
                                {{ number_format($avail, 2) }}
                            </td>
                            <td class="px-4 py-3 text-[11px] text-slate-500">
                                <p>{{ $s->rack_location ?: '-' }}</p>
                                <p class="text-[10px]">Min: {{ number_format((float) $s->min_stock, 2) }}</p>
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1.5">
                                    @if ($abilities['adjust'] ?? false)
                                        <button type="button" @click="openAdjust({{ $s->id }})" class="inline-flex items-center gap-1 px-2 py-1 rounded-lg bg-indigo-50 text-indigo-700 border border-indigo-200 hover:bg-indigo-100 font-semibold">
                                            <span>Adjust</span>
                                        </button>
                                    @endif
                                    <button type="button" @click="openHistory({{ $s->id }})" class="inline-flex items-center gap-1 px-2 py-1 rounded-lg bg-slate-100 text-slate-700 hover:bg-slate-200 font-semibold">
                                        <span>Mutasi</span>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="px-4 py-8 text-center text-slate-400">Belum ada data saldo stok pada gudang yang Anda kelola.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Pagination Bar --}}
        @if ($totalRows > 0)
            <div class="border-t border-slate-100 bg-slate-50/70 px-4 py-3 flex flex-wrap items-center justify-between gap-3 text-xs">
                <div class="flex flex-wrap items-center gap-3 text-slate-600">
                    <span>Menampilkan <strong>{{ $fromRow }}–{{ $toRow }}</strong> dari <strong>{{ number_format($totalRows) }}</strong> baris stok</span>

                    <form method="GET" class="inline-flex items-center gap-1.5">
                        <input type="hidden" name="warehouse_id" value="{{ $warehouseId }}">
                        <input type="hidden" name="bc_doc_type" value="{{ $bcType }}">
                        <input type="hidden" name="mrp" value="{{ $mrpFilter }}">
                        <input type="hidden" name="q" value="{{ $search }}">
                        <label for="wh_per_page" class="text-slate-500">Per halaman:</label>
                        <select
                            id="wh_per_page"
                            name="per_page"
                            onchange="this.form.submit()"
                            class="rounded-lg border border-slate-200 bg-white px-2 py-1 font-semibold text-slate-800 focus:outline-none focus:border-indigo-500"
                        >
                            @foreach ([10, 15, 25, 50] as $opt)
                                <option value="{{ $opt }}" @selected((int) $perPageVal === $opt)>{{ $opt }}</option>
                            @endforeach
                        </select>
                    </form>
                </div>

                <div class="flex items-center gap-1.5">
                    @if ($stocks->onFirstPage())
                        <span class="px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-300 font-semibold cursor-not-allowed">«</span>
                        <span class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-300 font-semibold cursor-not-allowed">Prev</span>
                    @else
                        <a href="{{ $stocks->url(1) }}" class="px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-700 hover:bg-slate-100 font-semibold transition" title="Halaman pertama">«</a>
                        <a href="{{ $stocks->previousPageUrl() }}" class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-700 hover:bg-slate-100 font-semibold transition">Prev</a>
                    @endif

                    @foreach ($pageWindow as $pg)
                        @if ($pg === '...')
                            <span class="px-2 py-1.5 text-slate-400 font-mono">...</span>
                        @elseif ((int) $pg === (int) $currentPage)
                            <span class="min-w-[2.1rem] text-center px-2.5 py-1.5 rounded-lg border border-slate-950 bg-slate-950 text-white font-mono font-semibold shadow-sm">{{ $pg }}</span>
                        @else
                            <a href="{{ $stocks->url($pg) }}" class="min-w-[2.1rem] text-center px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-700 hover:bg-slate-100 font-mono font-semibold transition">{{ $pg }}</a>
                        @endif
                    @endforeach

                    @if ($stocks->hasMorePages())
                        <a href="{{ $stocks->nextPageUrl() }}" class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-700 hover:bg-slate-100 font-semibold transition">Next</a>
                        <a href="{{ $stocks->url($lastPage) }}" class="px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-700 hover:bg-slate-100 font-semibold transition" title="Halaman terakhir">»</a>
                    @else
                        <span class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-300 font-semibold cursor-not-allowed">Next</span>
                        <span class="px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-300 font-semibold cursor-not-allowed">»</span>
                    @endif
                </div>
            </div>
        @endif
    </div>

    {{-- Modal Stok Awal / Penyesuaian --}}
    @if ($abilities['adjust'] ?? false)
    <template x-teleport="body">
        <div x-cloak x-show="adjustModal.open" class="inv-modal-backdrop flex items-center justify-center p-4 overflow-y-auto">
            <div @click.outside="closeModals()" class="bg-white rounded-2xl max-w-xl w-full overflow-hidden shadow-2xl text-xs my-auto">
                <div class="px-6 py-4 bg-slate-950 text-white font-bold flex justify-between">
                    <span>Stok Awal / Penyesuaian (Adjustment)</span>
                    <button type="button" @click="closeModals()">✕</button>
                </div>
                <form :action="adjustUrl" method="POST" class="p-6 space-y-3.5">
                    @csrf
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="font-semibold">Gudang</label>
                            <select name="warehouse_id" x-model="form.warehouse_id" required class="mt-1 w-full rounded-xl border px-3 py-2 bg-white">
                                <option value="" disabled>Pilih Gudang</option>
                                @foreach ($warehouses as $wh)
                                    <option value="{{ $wh->id }}">{{ $wh->code }} — {{ $wh->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="font-semibold">Dokumen BC</label>
                            <select name="bc_doc_type" x-model="form.bc_doc_type" required class="mt-1 w-full rounded-xl border px-3 py-2 bg-white">
                                @foreach (\App\Models\WarehouseStock::BC_TYPES as $k => $lbl)
                                    <option value="{{ $k }}">{{ $lbl }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div>
                        <label class="font-semibold">Item / SKU</label>
                        <select name="item_id" x-model="form.item_id" required class="mt-1 w-full rounded-xl border px-3 py-2 bg-white">
                            <option value="" disabled>Pilih Item</option>
                            @foreach ($items as $it)
                                @php $itSku = trim((string) ($it->sku ?? '')); @endphp
                                <option value="{{ $it->id }}">{{ $itSku !== '' ? $itSku : ('ITM-' . $it->id) }} — {{ $it->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label class="font-semibold">Jenis Transaksi</label>
                            <select name="mode" x-model="form.mode" required class="mt-1 w-full rounded-xl border px-3 py-2 bg-white">
                                <option value="OPENING_STOCK">Set Stok Awal</option>
                                <option value="ADJUSTMENT_IN">Penyesuaian (+)</option>
                                <option value="ADJUSTMENT_OUT">Penyesuaian (-)</option>
                            </select>
                        </div>
                        <div>
                            <label class="font-semibold">Qty</label>
                            <input type="number" step="0.0001" min="0.0001" name="qty" x-model="form.qty" required class="mt-1 w-full rounded-xl border px-3 py-2 font-mono">
                        </div>
                        <div>
                            <label class="font-semibold">Min Stock</label>
                            <input type="number" step="0.0001" min="0" name="min_stock" x-model="form.min_stock" class="mt-1 w-full rounded-xl border px-3 py-2 font-mono">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="font-semibold">Lokasi Rak</label>
                            <input type="text" name="rack_location" x-model="form.rack_location" placeholder="Contoh: R-A01" class="mt-1 w-full rounded-xl border px-3 py-2">
                        </div>
                        <div>
                            <label class="font-semibold">No. Referensi / BA</label>
                            <input type="text" name="reference_code" x-model="form.reference_code" placeholder="Contoh: BA-OPNAME-01" class="mt-1 w-full rounded-xl border px-3 py-2">
                        </div>
                    </div>

                    <div>
                        <label class="font-semibold">Alasan / Catatan</label>
                        <textarea name="reason" rows="2" x-model="form.reason" required placeholder="Wajib diisi untuk audit trail..." class="mt-1 w-full rounded-xl border px-3 py-2"></textarea>
                    </div>

                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="closeModals()" class="px-4 py-2 rounded-xl border">Batal</button>
                        <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-semibold">Simpan Saldo</button>
                    </div>
                </form>
            </div>
        </div>
    </template>
    @endif

    {{-- Modal Riwayat Mutasi --}}
    <template x-teleport="body">
        <div x-cloak x-show="historyModal.open" class="inv-modal-backdrop flex items-center justify-center p-4">
            <div @click.outside="closeModals()" class="bg-white rounded-2xl max-w-2xl w-full overflow-hidden shadow-2xl text-xs">
                <div class="px-6 py-4 bg-slate-950 text-white font-bold flex justify-between">
                    <span x-text="`Riwayat Mutasi · ${historyModal.data?.warehouse_code || ''} / ${historyModal.data?.item_code || ''}`"></span>
                    <button type="button" @click="closeModals()">✕</button>
                </div>
                <div class="p-5 max-h-[70vh] overflow-y-auto" x-if="historyModal.data">
                    <table class="w-full text-left text-[11px]">
                        <thead class="bg-slate-100 text-slate-600 uppercase text-[10px]">
                            <tr>
                                <th class="px-3 py-2">Waktu</th>
                                <th class="px-3 py-2">Tipe</th>
                                <th class="px-3 py-2 text-right">Delta</th>
                                <th class="px-3 py-2 text-right">Saldo Akhir</th>
                                <th class="px-3 py-2">Ref / Alasan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <template x-for="m in historyModal.data.movements" :key="m.id">
                                <tr>
                                    <td class="px-3 py-2 whitespace-nowrap text-slate-500" x-text="m.created_at"></td>
                                    <td class="px-3 py-2 font-mono font-bold" x-text="m.movement_type"></td>
                                    <td class="px-3 py-2 text-right font-mono font-bold" :class="m.qty_delta >= 0 ? 'text-emerald-700' : 'text-rose-700'" x-text="`${m.qty_delta >= 0 ? '+' : ''}${Number(m.qty_delta).toFixed(2)}`"></td>
                                    <td class="px-3 py-2 text-right font-mono" x-text="Number(m.qty_after).toFixed(2)"></td>
                                    <td class="px-3 py-2">
                                        <span class="font-semibold text-slate-700" x-text="m.reference_code"></span>
                                        <span class="text-slate-500" x-text="` — ${m.reason} (${m.by_name})`"></span>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </template>
</div>

<script>
function warehouseStockPage(cfg) {
    const emptyForm = () => ({
        warehouse_id: '',
        item_id: '',
        bc_doc_type: 'NON_BC',
        mode: 'OPENING_STOCK',
        qty: '',
        min_stock: 0,
        rack_location: '',
        reference_code: '',
        reason: '',
    });

    return {
        stocks: cfg.stocks || [],
        adjustUrl: cfg.adjustUrl,
        defaultWarehouseId: cfg.defaultWarehouseId || null,
        form: emptyForm(),
        adjustModal: { open: false },
        historyModal: { open: false, data: null },

        syncLock() {
            const open = this.adjustModal.open || this.historyModal.open;
            window.dispatchEvent(new CustomEvent('inv-modal-toggle', { detail: { open } }));
        },
        closeModals() {
            this.adjustModal.open = false;
            this.historyModal.open = false;
            this.syncLock();
        },
        openAdjust(stockId = null) {
            this.closeModals();
            if (stockId) {
                const s = this.stocks.find((x) => Number(x.id) === Number(stockId));
                if (s) {
                    this.form = {
                        ...emptyForm(),
                        warehouse_id: String(s.warehouse_id),
                        item_id: String(s.item_id),
                        bc_doc_type: s.bc_doc_type,
                        mode: 'ADJUSTMENT_IN',
                        min_stock: s.min_stock,
                        rack_location: s.rack_location,
                    };
                }
            } else {
                this.form = {
                    ...emptyForm(),
                    warehouse_id: this.defaultWarehouseId ? String(this.defaultWarehouseId) : '',
                };
            }
            this.adjustModal.open = true;
            this.syncLock();
        },
        openHistory(stockId) {
            const s = this.stocks.find((x) => Number(x.id) === Number(stockId));
            if (!s) return;
            this.closeModals();
            this.historyModal = { open: true, data: s };
            this.syncLock();
        },
    };
}
</script>
@endsection