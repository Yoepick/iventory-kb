@extends('layouts.app')

@section('title', 'Packing Karton & Packing List')
@section('page_title', 'Packing Karton')
@section('page_subtitle', 'Pengemasan hasil FG Putaway ke dalam karton, seal karton & notifikasi siap pengiriman')

@section('content')
<div class="space-y-5" x-data="packingBoard()">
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

    {{-- Banner Notifikasi Masuk dari FG Putaway --}}
    <div
        x-show="incomingAlerts.length > 0"
        x-cloak
        class="rounded-2xl border border-sky-200 bg-sky-50/80 p-4 shadow-sm space-y-2.5"
    >
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2">
                <span class="inline-flex h-2.5 w-2.5 rounded-full bg-sky-600 animate-pulse"></span>
                <h2 class="text-xs font-bold text-sky-950 uppercase tracking-wide">
                    Notifikasi FG Putaway &amp; Packing
                </h2>
                <span class="px-2 py-0.5 rounded-full bg-sky-600 text-white text-[10px] font-bold" x-text="incomingAlerts.length"></span>
            </div>
            <div class="flex items-center gap-2 text-[11px]">
                <button type="button" @click="syncAlerts()" class="px-2.5 py-1 rounded-lg bg-white border border-sky-200 text-sky-700 font-semibold hover:bg-sky-100">Refresh</button>
                <button type="button" @click="markAllRead()" class="px-2.5 py-1 rounded-lg bg-sky-600 text-white font-semibold hover:bg-sky-500">Tandai Dibaca</button>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-2.5">
            <template x-for="alert in incomingAlerts.slice(0, 4)" :key="alert.id">
                <div class="rounded-xl bg-white border border-sky-100 p-3 flex items-start justify-between gap-3 text-xs">
                    <div class="min-w-0">
                        <div class="flex items-center gap-1.5">
                            <span class="px-1.5 py-0.5 rounded text-[10px] font-bold uppercase bg-sky-100 text-sky-800" x-text="alert.event_type"></span>
                            <span class="text-[10px] text-slate-400" x-text="alert.created_human || ''"></span>
                        </div>
                        <p class="font-bold text-slate-900 mt-1 truncate" x-text="alert.title"></p>
                        <p class="text-[11px] text-slate-600 line-clamp-2" x-text="alert.message"></p>
                    </div>
                    <button type="button" @click="markAlertRead(alert.id)" class="text-[10px] text-slate-400 hover:text-slate-700 shrink-0">Tutup</button>
                </div>
            </template>
        </div>
    </div>

    {{-- KPI Summary --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-2xl border p-4 shadow-sm">
            <p class="text-[11px] font-bold text-amber-700 uppercase">Antrean FG Putaway</p>
            <p class="text-2xl font-extrabold mt-1 text-slate-900">{{ number_format($summary['queue_batches']) }}</p>
        </div>
        <div class="bg-white rounded-2xl border p-4 shadow-sm">
            <p class="text-[11px] font-bold text-indigo-700 uppercase">Sisa Qty Siap Packing</p>
            <p class="text-2xl font-extrabold mt-1 text-indigo-700">{{ number_format($summary['queue_qty'], 2) }}</p>
        </div>
        <div class="bg-white rounded-2xl border p-4 shadow-sm">
            <p class="text-[11px] font-bold text-sky-700 uppercase">Karton Hari Ini</p>
            <p class="text-2xl font-extrabold mt-1 text-sky-700">{{ number_format($summary['cartons_today']) }}</p>
        </div>
        <div class="bg-white rounded-2xl border p-4 shadow-sm">
            <p class="text-[11px] font-bold text-emerald-700 uppercase">Sealed Hari Ini</p>
            <p class="text-2xl font-extrabold mt-1 text-emerald-700">{{ number_format($summary['sealed_today']) }}</p>
        </div>
    </div>

    {{-- Tabs & Search --}}
    <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm flex flex-col md:flex-row md:items-center md:justify-between gap-3">
        <div class="flex items-center gap-1.5">
            <a href="{{ route('warehouse.packing.index', ['tab' => 'queue', 'q' => $search]) }}"
               class="px-3.5 py-2 rounded-xl text-xs font-semibold transition {{ $tab !== 'history' ? 'bg-indigo-600 text-white shadow-sm' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' }}">
                Antrean Siap Packing ({{ $summary['queue_batches'] }})
            </a>
            <a href="{{ route('warehouse.packing.index', ['tab' => 'history', 'q' => $search]) }}"
               class="px-3.5 py-2 rounded-xl text-xs font-semibold transition {{ $tab === 'history' ? 'bg-indigo-600 text-white shadow-sm' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' }}">
                Riwayat Packing List
            </a>
        </div>

        <form method="GET" action="{{ route('warehouse.packing.index') }}" class="flex items-center gap-2">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <input type="text" name="q" value="{{ $search }}" placeholder="Cari FGP / PKL / SO / SKU..."
                   class="w-60 rounded-xl border border-slate-300 px-3 py-2 text-xs focus:border-indigo-500 focus:outline-none">
            <button type="submit" class="px-4 py-2 rounded-xl bg-slate-900 text-white text-xs font-semibold hover:bg-slate-800">Cari</button>
        </form>
    </div>

    {{-- Tab 1: Antrean Siap Packing --}}
    @if ($tab !== 'history')
        <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-sm">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-xs">
                    <thead class="bg-slate-950 text-slate-200 uppercase text-[10px]">
                        <tr>
                            <th class="px-4 py-3 text-left">No. FG Putaway / SO</th>
                            <th class="px-4 py-3 text-left">Item Barang Jadi</th>
                            <th class="px-4 py-3 text-left">Gudang / BC</th>
                            <th class="px-4 py-3 text-right">Qty FG</th>
                            <th class="px-4 py-3 text-right">Sudah Packed</th>
                            <th class="px-4 py-3 text-right">Sisa Siap</th>
                            <th class="px-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($queue as $row)
                            @php
                                $qtyPacked = (float) ($row->qty_packed ?? 0);
                                $qtyReady  = max(0.0, (float) $row->qty_putaway - $qtyPacked);
                                $payload = [
                                    'id'        => $row->id,
                                    'fgpNumber' => $row->putaway_number,
                                    'soNumber'  => $row->salesOrder?->so_number ?? '-',
                                    'itemLabel' => ($row->item?->sku ?? 'ITM-'.$row->item_id) . ' — ' . ($row->item?->name ?? '-'),
                                    'qtyReady'  => $qtyReady,
                                    'rack'      => $row->rack_location ?? '',
                                    'action'    => route('warehouse.packing.store', $row),
                                ];
                            @endphp
                            <tr class="hover:bg-indigo-50/40">
                                <td class="px-4 py-3">
                                    <p class="font-mono font-bold text-slate-900">{{ $row->putaway_number }}</p>
                                    <p class="text-[11px] text-slate-500">SO: {{ $row->salesOrder?->so_number ?? '-' }}</p>
                                </td>
                                <td class="px-4 py-3">
                                    <p class="font-mono font-semibold text-indigo-700">{{ $row->item?->sku ?? '-' }}</p>
                                    <p class="text-slate-700">{{ $row->item?->name ?? '-' }}</p>
                                </td>
                                <td class="px-4 py-3 text-[11px]">
                                    <p class="font-semibold text-slate-800">{{ $row->warehouse?->code }} — {{ $row->warehouse?->name }}</p>
                                    <p class="text-slate-500">{{ $row->bc_doc_type }} · Rak: {{ $row->rack_location ?: '-' }}</p>
                                </td>
                                <td class="px-4 py-3 text-right font-mono">{{ number_format((float) $row->qty_putaway, 2) }}</td>
                                <td class="px-4 py-3 text-right font-mono text-slate-500">{{ number_format($qtyPacked, 2) }}</td>
                                <td class="px-4 py-3 text-right font-mono font-extrabold text-emerald-700">{{ number_format($qtyReady, 2) }}</td>
                                <td class="px-4 py-3 text-right">
                                    @if ($canCreate && $qtyReady > 0)
                                        <button
                                            type="button"
                                            data-payload='@json($payload)'
                                            @click="openModal(JSON.parse($el.dataset.payload))"
                                            class="px-3 py-1.5 rounded-lg bg-indigo-600 text-white font-semibold hover:bg-indigo-500 cursor-pointer"
                                        >
                                            Buat Karton
                                        </button>
                                    @else
                                        <span class="text-slate-400">Read-only</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-4 py-8 text-center text-slate-400">Tidak ada batch FG Putaway yang menunggu packing.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="px-4 py-3 border-t border-slate-100">{{ $queue->links() }}</div>
        </div>
    @else
        {{-- Tab 2: Riwayat Packing List --}}
        <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-sm">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-xs">
                    <thead class="bg-slate-950 text-slate-200 uppercase text-[10px]">
                        <tr>
                            <th class="px-4 py-3 text-left">No. Packing / FGP</th>
                            <th class="px-4 py-3 text-left">SO / Gudang</th>
                            <th class="px-4 py-3 text-center">Karton</th>
                            <th class="px-4 py-3 text-right">Total Qty</th>
                            <th class="px-4 py-3 text-left">Status</th>
                            <th class="px-4 py-3 text-left">Operator</th>
                            <th class="px-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($history as $h)
                            <tr class="{{ (string) request('highlight') === (string) $h->id ? 'bg-emerald-50/70 ring-1 ring-inset ring-emerald-300' : 'hover:bg-slate-50/70' }}">
                                <td class="px-4 py-3">
                                    <p class="font-mono font-bold text-slate-900">{{ $h->packing_number }}</p>
                                    <p class="text-[11px] text-slate-500">{{ $h->fgPutaway?->putaway_number ?? '-' }}</p>
                                </td>
                                <td class="px-4 py-3 text-[11px]">
                                    <p class="font-semibold text-slate-800">SO: {{ $h->salesOrder?->so_number ?? '-' }}</p>
                                    <p class="text-slate-500">{{ $h->warehouse?->code }} · {{ $h->bc_doc_type }}</p>
                                </td>
                                <td class="px-4 py-3 text-center font-mono font-bold">{{ $h->total_cartons }} CTN</td>
                                <td class="px-4 py-3 text-right font-mono font-bold text-emerald-700">{{ number_format((float) $h->total_qty, 2) }}</td>
                                <td class="px-4 py-3">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $h->status === 'SEALED' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                                        {{ $h->status }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-[11px] text-slate-500">
                                    <p class="font-medium text-slate-700">{{ $h->packer?->name ?? '-' }}</p>
                                    <p>{{ ($h->sealed_at ?? $h->created_at)?->format('d/m/Y H:i') }}</p>
                                </td>
                                <td class="px-4 py-3 text-right whitespace-nowrap space-x-1">
                                    @if ($h->status !== 'SEALED' && $canSeal)
                                        <form action="{{ route('warehouse.packing.seal', $h) }}" method="POST" class="inline" onsubmit="return confirm('Seal packing ini dan kurangi stok FG?')">
                                            @csrf
                                            <button type="submit" class="px-2.5 py-1.5 rounded-lg bg-emerald-600 text-white font-semibold hover:bg-emerald-500">Seal</button>
                                        </form>
                                    @endif
                                    <a href="{{ route('warehouse.packing.pdf', $h) }}" target="_blank" rel="noopener"
                                       class="inline-block px-2.5 py-1.5 rounded-lg border border-slate-300 text-slate-700 font-semibold hover:bg-slate-100">PDF</a>
                                    <a href="{{ route('warehouse.packing.pdf', [$h, 'mode' => 'labels']) }}" target="_blank" rel="noopener"
                                       class="inline-block px-2.5 py-1.5 rounded-lg border border-sky-300 bg-sky-50 text-sky-700 font-semibold hover:bg-sky-100">Label</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-4 py-8 text-center text-slate-400">Belum ada riwayat Packing List.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="px-4 py-3 border-t border-slate-100">{{ $history->links() }}</div>
        </div>
    @endif

    {{-- Modal Buat Karton Packing (Teleported ke body agar bebas dari blur layout) --}}
    <template x-teleport="body">
        <div
            x-cloak
            x-show="modalOpen"
            x-transition.opacity.duration.150ms
            @keydown.escape.window="closeModal()"
            class="inv-modal-backdrop flex items-center justify-center p-4"
            role="dialog"
            aria-modal="true"
        >
            <div @click.outside="closeModal()" class="bg-white rounded-2xl max-w-lg w-full overflow-hidden shadow-2xl text-xs">
                <div class="px-5 py-4 bg-slate-950 text-white flex items-start justify-between gap-3">
                    <div>
                        <h2 class="text-sm font-bold" x-text="'Packing Karton — ' + active.fgpNumber"></h2>
                        <p class="text-[11px] text-slate-400" x-text="'SO: ' + active.soNumber"></p>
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
                            <label class="block font-semibold text-slate-700 mb-1">Total Qty Dipacking (Maks: <span x-text="active.qtyReady"></span>)</label>
                            <input type="number" name="total_qty" step="0.0001" min="0.0001" :max="active.qtyReady" x-model.number="form.total_qty" required class="w-full rounded-xl border border-slate-300 px-3 py-2 font-mono">
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Qty per Karton</label>
                            <input type="number" name="qty_per_carton" step="1" min="1" x-model.number="form.qty_per_carton" required class="w-full rounded-xl border border-slate-300 px-3 py-2 font-mono">
                            <p class="text-[10px] text-indigo-600 mt-1" x-text="'Estimasi: ' + Math.ceil((form.total_qty || 0) / Math.max(1, form.qty_per_carton || 1)) + ' karton'"></p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Lokasi Rak</label>
                            <input type="text" name="rack_location" x-model="form.rack_location" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Net Weight (kg)</label>
                            <input type="number" name="net_weight" step="0.001" min="0" x-model.number="form.net_weight" class="w-full rounded-xl border border-slate-300 px-3 py-2 font-mono">
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Gross Weight (kg)</label>
                            <input type="number" name="gross_weight" step="0.001" min="0" x-model.number="form.gross_weight" class="w-full rounded-xl border border-slate-300 px-3 py-2 font-mono">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Dimensi (cm)</label>
                            <input type="text" name="dimension_cm" x-model="form.dimension_cm" placeholder="Contoh: 60x40x35" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                        </div>
                        @if ($canSeal)
                            <div class="flex items-end pb-2">
                                <label class="inline-flex items-center gap-2 cursor-pointer">
                                    <input type="checkbox" name="seal_now" value="1" x-model="form.seal_now" class="rounded border-slate-300 text-emerald-600">
                                    <span class="font-semibold text-emerald-700">Langsung SEAL &amp; kurangi stok FG</span>
                                </label>
                            </div>
                        @endif
                    </div>

                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Catatan</label>
                        <textarea name="notes" rows="2" x-model="form.notes" placeholder="Catatan packing karton..." class="w-full rounded-xl border border-slate-300 px-3 py-2"></textarea>
                    </div>

                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="closeModal()" class="px-4 py-2 rounded-xl border border-slate-300 font-medium text-slate-700">Batal</button>
                        <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 text-white font-semibold hover:bg-indigo-500">Simpan Packing Karton</button>
                    </div>
                </form>
            </div>
        </div>
    </template>
</div>
@endsection

@push('scripts')
<script>
(() => {
    const createPackingBoard = () => ({
        modalOpen: false,
        incomingAlerts: @js($incomingAlerts ?? []),
        feedUrl: @js(\Illuminate\Support\Facades\Route::has('warehouse.packing.feed') ? route('warehouse.packing.feed', [], false) : ''),
        alertsFeedUrl: @js(\Illuminate\Support\Facades\Route::has('alerts.feed') ? route('alerts.feed', [], false) : ''),
        readAllUrl: @js(\Illuminate\Support\Facades\Route::has('alerts.read-all') ? route('alerts.read-all', [], false) : ''),
        readBaseUrl: @js(url('/alerts')),
        lastQueueCount: Number(@js($summary['queue_batches'] ?? 0)),
        pollTimer: null,
        active: { id: null, fgpNumber: '', soNumber: '', itemLabel: '', qtyReady: 0, rack: '', action: '' },
        form: { total_qty: 0, qty_per_carton: 10, rack_location: '', net_weight: 0, gross_weight: 0, dimension_cm: '', notes: '', seal_now: false },

        init() {
            window.addEventListener('inv-alerts-refresh', () => this.syncAlerts());
            this.pollTimer = setInterval(() => this.syncAlerts(), 25000);
            window.addEventListener('beforeunload', () => {
                if (this.pollTimer) clearInterval(this.pollTimer);
            });
        },

        csrfToken() {
            return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        },

        jsonHeaders() {
            return {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            };
        },

        async syncAlerts() {
            try {
                if (this.alertsFeedUrl) {
                    const res = await fetch(this.alertsFeedUrl, { headers: this.jsonHeaders(), credentials: 'same-origin' });
                    if (res.ok) {
                        const data = await res.json();
                        const list = Array.isArray(data.items) ? data.items : (Array.isArray(data.alerts) ? data.alerts : []);
                        this.incomingAlerts = list.filter((item) => {
                            const evt = String(item.event_type || '').toUpperCase();
                            return ['FG_PUTAWAY_POSTED', 'PACKING_STARTED', 'PACKING_SEALED'].includes(evt);
                        });
                    }
                }
                if (this.feedUrl) {
                    const fRes = await fetch(this.feedUrl, { headers: this.jsonHeaders(), credentials: 'same-origin' });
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
                await fetch(`${this.readBaseUrl}/${encodeURIComponent(alertId)}/read`, {
                    method: 'POST',
                    headers: { ...this.jsonHeaders(), 'X-CSRF-TOKEN': this.csrfToken() },
                    credentials: 'same-origin',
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
                    headers: { ...this.jsonHeaders(), 'X-CSRF-TOKEN': this.csrfToken() },
                    credentials: 'same-origin',
                });
                window.dispatchEvent(new CustomEvent('inv-alerts-refresh'));
            } catch (_) {}
        },

        openModal(item) {
            const ready = Math.max(0, Number(item?.qtyReady || 0));
            this.active = { ...item, qtyReady: ready };
            this.form = {
                total_qty: ready,
                qty_per_carton: Math.min(10, Math.max(1, Math.floor(ready || 1))),
                rack_location: item?.rack || '',
                net_weight: 0,
                gross_weight: 0,
                dimension_cm: '',
                notes: '',
                seal_now: false,
            };
            this.modalOpen = true;
            window.dispatchEvent(new CustomEvent('inv-modal-toggle', { detail: { open: true } }));
        },

        closeModal() {
            this.modalOpen = false;
            window.dispatchEvent(new CustomEvent('inv-modal-toggle', { detail: { open: false } }));
        },
    });

    window.packingBoard = createPackingBoard;
    if (window.Alpine?.data) {
        window.Alpine.data('packingBoard', createPackingBoard);
    } else {
        document.addEventListener('alpine:init', () => {
            window.Alpine.data('packingBoard', createPackingBoard);
        });
    }
})();
</script>
@endpush