@extends('layouts.app')

@section('title', 'FG Putaway & Penerimaan Gudang Jadi')
@section('page_title', 'FG Putaway')
@section('page_subtitle', 'Penerimaan hasil QC (PASSED / PARTIAL) ke stok Gudang Finished Goods & notifikasi ke tahap berikutnya')

@section('content')
<div class="space-y-5" x-data="fgPutawayBoard()">
    @if ($errors->any())
        <div class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs text-rose-800">
            <p class="font-bold mb-1">Validasi gagal:</p>
            <ul class="list-disc list-inside space-y-0.5">
                @foreach ($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if (is_array($allowedWhIds) && count($allowedWhIds) === 0)
        <div class="rounded-2xl bg-amber-50 border border-amber-200 px-4 py-3 text-xs text-amber-900">
            Akun Anda belum ditugaskan sebagai admin pada gudang manapun. Hubungi SUPER_ADMIN untuk mapping di <code>role_warehouses</code> atau <code>warehouse_admins</code>.
        </div>
    @endif

    {{-- Banner Notifikasi Masuk dari QC --}}
    <div
        x-show="incomingAlerts.length > 0"
        x-cloak
        class="rounded-2xl border border-emerald-200 bg-emerald-50/80 p-4 shadow-sm space-y-2.5"
    >
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2">
                <span class="inline-flex h-2.5 w-2.5 rounded-full bg-emerald-600 animate-pulse"></span>
                <h2 class="text-xs font-bold text-emerald-950 uppercase tracking-wide">
                    Notifikasi Masuk dari QC (Siap FG Putaway)
                </h2>
                <span
                    class="px-2 py-0.5 rounded-full bg-emerald-600 text-white text-[10px] font-bold"
                    x-text="incomingAlerts.length"
                ></span>
            </div>
            <div class="flex items-center gap-2 text-[11px]">
                <button
                    type="button"
                    @click="syncAlerts()"
                    class="px-2.5 py-1 rounded-lg bg-white border border-emerald-200 text-emerald-700 font-semibold hover:bg-emerald-100 transition"
                >
                    Refresh
                </button>
                <button
                    type="button"
                    @click="markAllRead()"
                    class="px-2.5 py-1 rounded-lg bg-emerald-600 text-white font-semibold hover:bg-emerald-500 transition"
                >
                    Tandai Dibaca
                </button>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-2.5">
            <template x-for="alert in incomingAlerts.slice(0, 4)" :key="alert.id">
                <div class="rounded-xl bg-white border border-emerald-100 p-3 flex items-start justify-between gap-3 text-xs">
                    <div class="min-w-0">
                        <div class="flex items-center gap-1.5">
                            <span
                                class="px-1.5 py-0.5 rounded text-[10px] font-bold uppercase"
                                :class="alert.severity === 'warning' ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-800'"
                                x-text="alert.event_type || 'QC'"
                            ></span>
                            <span class="text-[10px] text-slate-400" x-text="alert.created_human || ''"></span>
                        </div>
                        <p class="font-bold text-slate-900 mt-1 truncate" x-text="alert.title"></p>
                        <p class="text-[11px] text-slate-600 line-clamp-2" x-text="alert.message"></p>
                    </div>
                    <div class="flex flex-col items-end gap-1 shrink-0">
                        <button
                            type="button"
                            @click="markAlertRead(alert.id)"
                            class="text-[10px] text-slate-400 hover:text-slate-700"
                        >
                            Tutup
                        </button>
                    </div>
                </div>
            </template>
        </div>
    </div>

    {{-- KPI Summary --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-2xl border p-4 shadow-sm">
            <p class="text-[11px] font-bold text-amber-700 uppercase">Antrean Batch QC</p>
            <p class="text-2xl font-extrabold mt-1 text-slate-900">{{ number_format($summary['queue_batches']) }}</p>
        </div>
        <div class="bg-white rounded-2xl border p-4 shadow-sm">
            <p class="text-[11px] font-bold text-indigo-700 uppercase">Sisa Qty Siap Putaway</p>
            <p class="text-2xl font-extrabold mt-1 text-indigo-700">{{ number_format($summary['queue_qty']) }}</p>
        </div>
        <div class="bg-white rounded-2xl border p-4 shadow-sm">
            <p class="text-[11px] font-bold text-emerald-700 uppercase">Putaway Hari Ini</p>
            <p class="text-2xl font-extrabold mt-1 text-emerald-700">{{ number_format($summary['posted_today']) }}</p>
        </div>
        <div class="bg-white rounded-2xl border p-4 shadow-sm">
            <p class="text-[11px] font-bold text-slate-600 uppercase">Qty Masuk Hari Ini</p>
            <p class="text-2xl font-extrabold mt-1 text-slate-900">{{ number_format($summary['posted_qty_today'], 2) }}</p>
        </div>
    </div>

    {{-- Tabs & Search --}}
    <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm flex flex-col md:flex-row md:items-center md:justify-between gap-3">
        <div class="flex items-center gap-1.5">
            <a
                href="{{ route('warehouse.fg-putaway.index', ['tab' => 'queue', 'q' => $search]) }}"
                class="px-3.5 py-2 rounded-xl text-xs font-semibold transition {{ $tab !== 'history' ? 'bg-indigo-600 text-white shadow-sm' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' }}"
            >
                Antrean Siap Putaway ({{ $summary['queue_batches'] }})
            </a>
            <a
                href="{{ route('warehouse.fg-putaway.index', ['tab' => 'history', 'q' => $search]) }}"
                class="px-3.5 py-2 rounded-xl text-xs font-semibold transition {{ $tab === 'history' ? 'bg-indigo-600 text-white shadow-sm' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' }}"
            >
                Riwayat Putaway
            </a>
        </div>

        <form method="GET" action="{{ route('warehouse.fg-putaway.index') }}" class="flex items-center gap-2">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <input
                type="text"
                name="q"
                value="{{ $search }}"
                placeholder="Cari No. QC / WO / FGP / SKU..."
                class="w-60 rounded-xl border border-slate-300 px-3 py-2 text-xs focus:border-indigo-500 focus:outline-none"
            >
            <button type="submit" class="px-4 py-2 rounded-xl bg-slate-900 text-white text-xs font-semibold hover:bg-slate-800 transition">
                Cari
            </button>
        </form>
    </div>

    {{-- Tab 1: Antrean Siap Putaway --}}
    @if ($tab !== 'history')
        <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-sm">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-xs">
                    <thead class="bg-slate-950 text-slate-200 uppercase text-[10px]">
                        <tr>
                            <th class="px-4 py-3 text-left">No. QC / WO / SO</th>
                            <th class="px-4 py-3 text-left">Item Barang Jadi (FG)</th>
                            <th class="px-4 py-3 text-left">Status QC</th>
                            <th class="px-4 py-3 text-right">Qty Pass</th>
                            <th class="px-4 py-3 text-right">Sudah Putaway</th>
                            <th class="px-4 py-3 text-right">Sisa Siap</th>
                            <th class="px-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($queue as $row)
                            @php
                                $woNumber = $row->workOrder?->wo_number ?? ('WO#' . $row->work_order_id);
                                $soNumber = $row->salesOrder?->so_number ?? ($row->sales_order_id ? 'SO#' . $row->sales_order_id : '-');
                                $itemSku = $row->workOrder?->item?->sku ?? ('ITM-' . ($row->workOrder?->item_id ?? 0));
                                $itemName = $row->workOrder?->item?->name ?? '-';
                                $qtyAlready = (int) ($row->qty_putaway ?? 0);
                                $qtyReady = max(0, (int) $row->qty_pass - $qtyAlready);
                                $payload = [
                                    'id'        => $row->id,
                                    'qcNumber'  => $row->inspection_number,
                                    'woNumber'  => $woNumber,
                                    'soNumber'  => $soNumber,
                                    'itemLabel' => "{$itemSku} — {$itemName}",
                                    'qtyReady'  => $qtyReady,
                                    'action'    => route('warehouse.fg-putaway.store', $row),
                                ];
                            @endphp
                            <tr class="hover:bg-indigo-50/40">
                                <td class="px-4 py-3">
                                    <p class="font-mono font-bold text-slate-900">{{ $row->inspection_number }}</p>
                                    <p class="text-[11px] text-slate-500">{{ $woNumber }} · SO: {{ $soNumber }}</p>
                                </td>
                                <td class="px-4 py-3">
                                    <p class="font-mono font-semibold text-indigo-700">{{ $itemSku }}</p>
                                    <p class="text-slate-700">{{ $itemName }}</p>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $row->status === 'PASSED' ? 'bg-emerald-100 text-emerald-800' : 'bg-sky-100 text-sky-800' }}">
                                        {{ $row->status }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right font-mono font-semibold">{{ number_format((int) $row->qty_pass) }}</td>
                                <td class="px-4 py-3 text-right font-mono text-slate-500">{{ number_format($qtyAlready) }}</td>
                                <td class="px-4 py-3 text-right font-mono font-extrabold text-emerald-700">{{ number_format($qtyReady) }}</td>
                                <td class="px-4 py-3 text-right">
                                    @if ($canPost && $qtyReady > 0)
                                        <button
                                            type="button"
                                            @click='openModal(@json($payload))'
                                            class="px-3 py-1.5 rounded-lg bg-indigo-600 text-white font-semibold hover:bg-indigo-500 transition cursor-pointer"
                                        >
                                            Post Putaway
                                        </button>
                                    @elseif ($qtyReady <= 0)
                                        <span class="px-2.5 py-1 rounded-lg bg-emerald-50 text-emerald-700 border border-emerald-200 text-[11px] font-semibold">
                                            Selesai
                                        </span>
                                    @else
                                        <span class="text-slate-400">Read-only</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-4 py-8 text-center text-slate-400">
                                    Tidak ada antrean QC yang menunggu FG Putaway.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="px-4 py-3 border-t border-slate-100">
                {{ $queue->links() }}
            </div>
        </div>
    @else
        {{-- Tab 2: Riwayat Putaway --}}
        <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-sm">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-xs">
                    <thead class="bg-slate-950 text-slate-200 uppercase text-[10px]">
                        <tr>
                            <th class="px-4 py-3 text-left">No. Putaway / QC</th>
                            <th class="px-4 py-3 text-left">WO / SO</th>
                            <th class="px-4 py-3 text-left">Item</th>
                            <th class="px-4 py-3 text-left">Gudang FG / BC</th>
                            <th class="px-4 py-3 text-right">Qty Masuk</th>
                            <th class="px-4 py-3 text-left">Operator / Waktu</th>
                            <th class="px-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($history as $h)
                            <tr class="{{ (string) request('highlight') === (string) $h->id ? 'bg-emerald-50/70 ring-1 ring-inset ring-emerald-300' : 'hover:bg-slate-50/70' }}">
                                <td class="px-4 py-3">
                                    <p class="font-mono font-bold text-slate-900">{{ $h->putaway_number }}</p>
                                    <p class="text-[11px] text-slate-500">{{ $h->qcInspection?->inspection_number ?? '-' }}</p>
                                </td>
                                <td class="px-4 py-3 text-[11px]">
                                    <p class="font-mono font-semibold text-slate-700">{{ $h->workOrder?->wo_number ?? '-' }}</p>
                                    <p class="text-slate-500">SO: {{ $h->salesOrder?->so_number ?? '-' }}</p>
                                </td>
                                <td class="px-4 py-3">
                                    <p class="font-mono font-semibold text-indigo-700">{{ $h->item?->sku ?? ('ITM-' . $h->item_id) }}</p>
                                    <p class="text-slate-700">{{ $h->item?->name ?? '-' }}</p>
                                </td>
                                <td class="px-4 py-3 text-[11px]">
                                    <p class="font-semibold text-slate-800">{{ $h->warehouse?->code }} — {{ $h->warehouse?->name }}</p>
                                    <p class="text-slate-500">{{ $h->bc_doc_type }} · Rak: {{ $h->rack_location ?: '-' }}</p>
                                </td>
                                <td class="px-4 py-3 text-right font-mono font-bold text-emerald-700">{{ number_format((float) $h->qty_putaway, 2) }}</td>
                                <td class="px-4 py-3 text-[11px] text-slate-500">
                                    <p class="font-medium text-slate-700">{{ $h->operator?->name ?? '-' }}</p>
                                    <p>{{ $h->putaway_at?->format('d/m/Y H:i') ?? '-' }}</p>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <a
                                        href="{{ route('warehouse.fg-putaway.pdf', $h) }}"
                                        target="_blank"
                                        rel="noopener"
                                        class="px-2.5 py-1.5 rounded-lg border border-slate-300 text-slate-700 font-semibold hover:bg-slate-100 transition"
                                    >
                                        PDF
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-4 py-8 text-center text-slate-400">
                                    Belum ada riwayat FG Putaway.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="px-4 py-3 border-t border-slate-100">
                {{ $history->links() }}
            </div>
        </div>
    @endif

    {{-- Modal Posting FG Putaway --}}
    <template x-teleport="body">
        <div
            x-cloak
            x-show="modalOpen"
            @keydown.escape.window="closeModal()"
            class="inv-modal-backdrop flex items-center justify-center p-4"
        >
            <div @click.outside="closeModal()" class="bg-white rounded-2xl max-w-lg w-full overflow-hidden shadow-2xl text-xs">
                <div class="px-5 py-4 bg-slate-950 text-white flex items-start justify-between gap-3">
                    <div>
                        <h2 class="text-sm font-bold" x-text="'Post FG Putaway — ' + active.qcNumber"></h2>
                        <p class="text-[11px] text-slate-400" x-text="active.woNumber + ' • SO: ' + active.soNumber"></p>
                    </div>
                    <button type="button" @click="closeModal()" class="text-slate-400 hover:text-white">✕</button>
                </div>

                <form :action="active.action" method="POST" class="p-5 space-y-3.5">
                    @csrf

                    <div class="rounded-xl bg-slate-50 border border-slate-200 p-3">
                        <p class="text-[10px] font-bold uppercase text-slate-400">Item Barang Jadi</p>
                        <p class="font-semibold text-slate-900 mt-0.5" x-text="active.itemLabel"></p>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Gudang FG Tujuan</label>
                            <select name="warehouse_id" x-model="form.warehouse_id" required class="w-full rounded-xl border border-slate-300 px-3 py-2 bg-white">
                                <option value="">-- Pilih Gudang --</option>
                                @foreach ($warehouses as $wh)
                                    <option value="{{ $wh->id }}">{{ $wh->code }} — {{ $wh->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Dokumen BC</label>
                            <select name="bc_doc_type" x-model="form.bc_doc_type" required class="w-full rounded-xl border border-slate-300 px-3 py-2 bg-white">
                                @foreach (\App\Models\WarehouseStock::BC_TYPES as $k => $lbl)
                                    <option value="{{ $k }}">{{ $lbl }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Qty Putaway (Maks: <span x-text="active.qtyReady"></span>)</label>
                            <input type="number" name="qty_putaway" step="0.0001" min="0.0001" :max="active.qtyReady" x-model.number="form.qty_putaway" required class="w-full rounded-xl border border-slate-300 px-3 py-2 font-mono">
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Lokasi Rak (Opsional)</label>
                            <input type="text" name="rack_location" x-model="form.rack_location" placeholder="Contoh: FG-A01" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                        </div>
                    </div>

                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Catatan</label>
                        <textarea name="notes" rows="2" x-model="form.notes" placeholder="Catatan penerimaan gudang FG..." class="w-full rounded-xl border border-slate-300 px-3 py-2"></textarea>
                    </div>

                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="closeModal()" class="px-4 py-2 rounded-xl border border-slate-300 font-medium text-slate-700">Batal</button>
                        <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 text-white font-semibold hover:bg-indigo-500">
                            Simpan &amp; Tambah Stok FG
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </template>
</div>

<script>
function fgPutawayBoard() {
    return {
        modalOpen: false,
        incomingAlerts: @js($incomingAlerts ?? []),
        feedUrl: @js(\Illuminate\Support\Facades\Route::has('warehouse.fg-putaway.feed') ? route('warehouse.fg-putaway.feed') : ''),
        alertsFeedUrl: @js(\Illuminate\Support\Facades\Route::has('alerts.feed') ? route('alerts.feed') : ''),
        readAllUrl: @js(\Illuminate\Support\Facades\Route::has('alerts.read-all') ? route('alerts.read-all') : ''),
        readBaseUrl: @js(url('/alerts')),
        lastQueueCount: Number(@js($summary['queue_batches'] ?? 0)),
        defaultWarehouseId: @js($defaultWarehouseId ? (string) $defaultWarehouseId : ''),
        active: { id: null, qcNumber: '', woNumber: '', soNumber: '', itemLabel: '', qtyReady: 0, action: '' },
        form: { warehouse_id: '', bc_doc_type: 'NON_BC', qty_putaway: 0, rack_location: '', notes: '' },

        init() {
            window.addEventListener('inv-alerts-refresh', () => this.syncAlerts());
            setInterval(() => this.syncAlerts(), 25000);
        },

        csrfToken() {
            return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        },

        async syncAlerts() {
            try {
                if (this.alertsFeedUrl) {
                    const res = await fetch(this.alertsFeedUrl, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                    if (res.ok) {
                        const data = await res.json();
                        const list = Array.isArray(data.items) ? data.items : (Array.isArray(data.alerts) ? data.alerts : []);
                        this.incomingAlerts = list.filter((item) => {
                            const mod = String(item.module || '').toUpperCase();
                            const evt = String(item.event_type || '').toUpperCase();
                            return mod === 'QC' || evt.includes('QC_PASSED') || evt.includes('QC_PARTIAL') || evt.includes('FG_PUTAWAY_POSTED');
                        });
                    }
                }

                if (this.feedUrl) {
                    const fRes = await fetch(this.feedUrl, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                    if (fRes.ok) {
                        const fData = await fRes.json();
                        const nextCount = Number(fData.queue_count ?? this.lastQueueCount);
                        if (nextCount !== this.lastQueueCount && !this.modalOpen) {
                            this.lastQueueCount = nextCount;
                            window.location.reload();
                            return;
                        }
                        this.lastQueueCount = nextCount;
                    }
                }
            } catch (_) {}
        },

        async markAlertRead(alertId) {
            this.incomingAlerts = this.incomingAlerts.filter((a) => Number(a.id) !== Number(alertId));
            if (!alertId) return;
            try {
                await fetch(`${this.readBaseUrl}/${alertId}/read`, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': this.csrfToken(),
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });
                window.dispatchEvent(new CustomEvent('inv-alerts-refresh'));
            } catch (_) {}
        },

        async markAllRead() {
            this.incomingAlerts = [];
            if (!this.readAllUrl) return;
            try {
                await fetch(this.readAllUrl, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': this.csrfToken(),
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });
                window.dispatchEvent(new CustomEvent('inv-alerts-refresh'));
            } catch (_) {}
        },

        openModal(item) {
            const ready = Math.max(0, Number(item.qtyReady || 0));
            this.active = { ...item, qtyReady: ready };
            this.form = {
                warehouse_id: this.defaultWarehouseId || '',
                bc_doc_type: 'NON_BC',
                qty_putaway: ready,
                rack_location: '',
                notes: '',
            };
            this.modalOpen = true;
            window.dispatchEvent(new CustomEvent('inv-modal-toggle', { detail: { open: true } }));
        },

        closeModal() {
            this.modalOpen = false;
            window.dispatchEvent(new CustomEvent('inv-modal-toggle', { detail: { open: false } }));
        },
    };
}
</script>
@endsection
