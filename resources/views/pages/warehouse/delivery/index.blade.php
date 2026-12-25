@extends('layouts.app')

@section('title', 'Delivery / Surat Jalan')
@section('page_title', 'Delivery / Surat Jalan')
@section('page_subtitle', 'Outbound shipment dari Packing List SEALED, pencatatan armada & dokumen BC keluar, serta sinkronisasi status Sales Order')

@section('content')
@php
    $highlightId = (int) request()->query('highlight', 0);
    $jsonFlags = JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP;
@endphp

<div x-data="deliveryPage()" @keydown.escape.window="closeModal()" class="space-y-5">
    {{-- Validation Errors --}}
    @if ($errors->any())
        <div class="bg-rose-50 border border-rose-200 text-rose-800 rounded-2xl p-4 text-xs space-y-1">
            <p class="font-bold">Validasi gagal, periksa input berikut:</p>
            <ul class="list-disc list-inside space-y-0.5">
                @foreach ($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Notifikasi Masuk Gudang --}}
    @if ($incomingAlerts->isNotEmpty())
        <div class="bg-emerald-50/80 border border-emerald-200 rounded-2xl p-4 space-y-2">
            <div class="flex items-center justify-between">
                <p class="text-xs font-extrabold uppercase tracking-wider text-emerald-800">Notifikasi Masuk Terkait Packing &amp; Pengiriman</p>
                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-200 text-emerald-900">{{ $incomingAlerts->count() }}</span>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
                @foreach ($incomingAlerts as $a)
                    <div class="bg-white border border-emerald-200/80 rounded-xl px-3 py-2 text-xs">
                        <div class="flex justify-between gap-2">
                            <span class="font-bold text-slate-900">{{ $a['title'] }}</span>
                            <span class="text-[10px] text-slate-400 whitespace-nowrap">{{ $a['created_human'] }}</span>
                        </div>
                        <p class="text-[11px] text-slate-600 mt-0.5">{{ $a['message'] }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    {{-- KPI Cards --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-2xl border p-4 shadow-sm">
            <p class="text-[11px] font-bold text-slate-500 uppercase">Antrean Packing Sealed</p>
            <p class="text-2xl font-extrabold mt-1 text-slate-900">{{ number_format($summary['queue_batches']) }}</p>
        </div>
        <div class="bg-white rounded-2xl border p-4 shadow-sm">
            <p class="text-[11px] font-bold text-indigo-700 uppercase">Total Qty Siap Kirim</p>
            <p class="text-2xl font-extrabold mt-1 text-indigo-700 font-mono">{{ number_format($summary['queue_qty'], 2) }}</p>
        </div>
        <div class="bg-white rounded-2xl border p-4 shadow-sm">
            <p class="text-[11px] font-bold text-amber-700 uppercase">Draft SJ Hari Ini</p>
            <p class="text-2xl font-extrabold mt-1 text-amber-700">{{ number_format($summary['draft_today']) }}</p>
        </div>
        <div class="bg-white rounded-2xl border p-4 shadow-sm">
            <p class="text-[11px] font-bold text-emerald-700 uppercase">Shipped Hari Ini</p>
            <p class="text-2xl font-extrabold mt-1 text-emerald-700">{{ number_format($summary['shipped_today']) }}</p>
        </div>
    </div>

    {{-- Tab & Search --}}
    <div class="bg-white rounded-2xl border p-4 shadow-sm flex flex-wrap items-center justify-between gap-3">
        <div class="flex gap-2">
            <a href="{{ route('warehouse.delivery.index', ['tab' => 'queue', 'q' => $search]) }}"
               class="px-4 py-2 rounded-xl text-xs font-bold transition {{ $tab !== 'history' ? 'bg-slate-950 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}">
                Antrean Siap Kirim ({{ $summary['queue_batches'] }})
            </a>
            <a href="{{ route('warehouse.delivery.index', ['tab' => 'history', 'q' => $search]) }}"
               class="px-4 py-2 rounded-xl text-xs font-bold transition {{ $tab === 'history' ? 'bg-slate-950 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}">
                Riwayat Surat Jalan
            </a>
        </div>
        <form method="GET" class="flex gap-2">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <input type="text" name="q" value="{{ $search }}" autocomplete="off" placeholder="Cari Packing / SO / SJ / Nopol..."
                   class="text-xs rounded-xl border px-3 py-2 w-64">
            <button type="submit" class="px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-semibold transition">Cari</button>
        </form>
    </div>

    {{-- Tab Queue --}}
    @if ($tab !== 'history')
        <div class="bg-white rounded-2xl border shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-950 text-slate-200 uppercase text-[10px]">
                        <tr>
                            <th class="px-4 py-3">Packing List</th>
                            <th class="px-4 py-3">Sales Order / Customer</th>
                            <th class="px-4 py-3">Gudang / BC</th>
                            <th class="px-4 py-3 text-right">Qty Total</th>
                            <th class="px-4 py-3 text-right">Sudah Kirim</th>
                            <th class="px-4 py-3 text-right">Sisa Siap Kirim</th>
                            <th class="px-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($queue as $pl)
                            @php
                                $rem = max(0, (float) $pl->total_qty - (float) ($pl->qty_shipped ?? 0));
                                $sealedCartons = $pl->cartons
                                    ->where('status', 'SEALED')
                                    ->values()
                                    ->map(fn ($c) => [
                                        'id'        => (int) $c->id,
                                        'carton_no' => (string) $c->carton_no,
                                        'barcode'   => (string) $c->barcode,
                                        'qty'       => (float) $c->items->sum('qty'),
                                    ])
                                    ->values();

                                $createPayload = json_encode([
                                    'action'         => route('warehouse.delivery.store', $pl),
                                    'packing_number' => (string) $pl->packing_number,
                                    'so_number'      => (string) ($pl->salesOrder?->so_number ?? '-'),
                                    'customer_name'  => (string) ($pl->salesOrder?->customer?->name ?? '-'),
                                    'destination'    => (string) ($pl->salesOrder?->customer?->address ?? ''),
                                    'bc_doc_type'    => (string) ($pl->bc_doc_type ?? 'NON_BC'),
                                    'cartons'        => $sealedCartons,
                                ], $jsonFlags);
                            @endphp
                            <tr class="hover:bg-indigo-50/40">
                                <td class="px-4 py-3">
                                    <p class="font-mono font-bold text-slate-900">{{ $pl->packing_number }}</p>
                                    <p class="text-[11px] text-slate-500">{{ $pl->total_cartons }} karton · Sealed {{ $pl->sealed_at?->format('d/m/Y H:i') }}</p>
                                </td>
                                <td class="px-4 py-3">
                                    <p class="font-mono font-semibold text-indigo-700">{{ $pl->salesOrder?->so_number ?? '-' }}</p>
                                    <p class="text-[11px] text-slate-600">{{ $pl->salesOrder?->customer?->name ?? '-' }}</p>
                                </td>
                                <td class="px-4 py-3">
                                    <p class="font-semibold text-slate-800">{{ $pl->warehouse?->code ?? '-' }}</p>
                                    <p class="font-mono text-[10px] text-slate-500">{{ $pl->bc_doc_type ?? 'NON_BC' }}</p>
                                </td>
                                <td class="px-4 py-3 text-right font-mono">{{ number_format((float) $pl->total_qty, 2) }}</td>
                                <td class="px-4 py-3 text-right font-mono text-slate-500">{{ number_format((float) ($pl->qty_shipped ?? 0), 2) }}</td>
                                <td class="px-4 py-3 text-right font-mono font-bold text-emerald-700">{{ number_format($rem, 2) }}</td>
                                <td class="px-4 py-3 text-right">
                                    @if ($canCreate && $sealedCartons->isNotEmpty())
                                        <button type="button"
                                                data-payload="{{ $createPayload }}"
                                                @click="openCreateFromEl($event.currentTarget)"
                                                class="px-3 py-1.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-semibold transition">
                                            + Buat Surat Jalan
                                        </button>
                                    @elseif ($canCreate)
                                        <span class="text-[11px] text-slate-400">Karton sudah terkirim</span>
                                    @else
                                        <span class="text-slate-400">Read-only</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="px-4 py-8 text-center text-slate-400">Belum ada Packing List SEALED yang menunggu pengiriman.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="p-4 border-t">{{ $queue->links() }}</div>
        </div>
    @else
        {{-- Tab History --}}
        <div class="bg-white rounded-2xl border shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-950 text-slate-200 uppercase text-[10px]">
                        <tr>
                            <th class="px-4 py-3">No. Surat Jalan</th>
                            <th class="px-4 py-3">SO / Customer</th>
                            <th class="px-4 py-3">Armada / Driver</th>
                            <th class="px-4 py-3">Dok. BC</th>
                            <th class="px-4 py-3 text-right">Karton / Qty</th>
                            <th class="px-4 py-3 text-center">Status</th>
                            <th class="px-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($history as $do)
                            @php
                                $badge = match(strtoupper((string) $do->status)) {
                                    'SHIPPED'   => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                    'DRAFT'     => 'bg-amber-50 text-amber-700 border-amber-200',
                                    'CANCELLED' => 'bg-rose-50 text-rose-700 border-rose-200',
                                    default     => 'bg-slate-100 text-slate-700 border-slate-200',
                                };
                                $isHighlighted = $highlightId === (int) $do->id;
                            @endphp
                            <tr class="hover:bg-indigo-50/40 {{ $isHighlighted ? 'bg-indigo-50/80 ring-1 ring-inset ring-indigo-300' : '' }}">
                                <td class="px-4 py-3">
                                    <p class="font-mono font-bold text-slate-900">{{ $do->delivery_number }}</p>
                                    <p class="text-[11px] text-slate-500">PKL: {{ $do->packingList?->packing_number ?? '-' }} · {{ $do->delivery_date?->format('d/m/Y') }}</p>
                                </td>
                                <td class="px-4 py-3">
                                    <p class="font-mono font-semibold text-indigo-700">{{ $do->salesOrder?->so_number ?? '-' }}</p>
                                    <p class="text-[11px] text-slate-600">{{ $do->customer?->name ?? '-' }}</p>
                                </td>
                                <td class="px-4 py-3">
                                    <p class="font-mono font-semibold text-slate-800">{{ $do->vehicle_no }}</p>
                                    <p class="text-[11px] text-slate-500">{{ $do->driver_name }} {{ $do->driver_phone ? '· ' . $do->driver_phone : '' }}</p>
                                </td>
                                <td class="px-4 py-3">
                                    <p class="font-mono font-semibold">{{ $do->bc_doc_type ?? 'NON_BC' }}</p>
                                    <p class="text-[11px] text-slate-500">{{ $do->bc_doc_number ?: '-' }}</p>
                                </td>
                                <td class="px-4 py-3 text-right font-mono">
                                    <p class="font-bold text-slate-900">{{ $do->total_cartons }} CTN</p>
                                    <p class="text-[11px] text-emerald-700 font-semibold">{{ number_format((float) $do->total_qty, 2) }} pcs</p>
                                </td>
                                <td class="px-4 py-3 text-center">
                                    <span class="px-2.5 py-0.5 rounded-full border text-[10px] font-bold uppercase {{ $badge }}">{{ $do->status }}</span>
                                </td>
                                <td class="px-4 py-3 text-right whitespace-nowrap space-x-1.5">
                                    <a href="{{ route('warehouse.delivery.pdf', $do) }}" target="_blank" rel="noopener noreferrer"
                                       class="inline-flex px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold border border-slate-200">
                                        PDF
                                    </a>
                                    @if ($do->status === 'DRAFT' && $canShip)
                                        <form action="{{ route('warehouse.delivery.ship', $do) }}" method="POST" class="inline"
                                              onsubmit="return confirm('Posting SHIPPED untuk {{ $do->delivery_number }}? Status SO akan otomatis diperbarui.');">
                                            @csrf
                                            <button type="submit"
                                                    class="px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-semibold transition">
                                                Posting SHIPPED
                                            </button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="px-4 py-8 text-center text-slate-400">Belum ada riwayat Surat Jalan.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="p-4 border-t">{{ $history->links() }}</div>
        </div>
    @endif

    {{-- Modal Buat Surat Jalan --}}
    <template x-teleport="body">
        <div x-cloak x-show="modal.open" class="inv-modal-backdrop flex items-center justify-center p-4 overflow-y-auto">
            <div @click.outside="closeModal()" class="bg-white rounded-2xl max-w-2xl w-full shadow-2xl overflow-hidden text-xs my-auto">
                <div class="px-6 py-4 bg-slate-950 text-white font-bold flex justify-between items-center">
                    <span x-text="`Buat Surat Jalan · ${modal.packing_number}`"></span>
                    <button type="button" @click="closeModal()" class="text-slate-300 hover:text-white">✕</button>
                </div>
                <form :action="modal.action" method="POST" class="p-6 space-y-4">
                    @csrf
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 bg-slate-50 border rounded-xl p-3">
                        <div><p class="text-[10px] text-slate-400 uppercase font-bold">Sales Order</p><p class="font-mono font-bold text-indigo-700" x-text="modal.so_number"></p></div>
                        <div><p class="text-[10px] text-slate-400 uppercase font-bold">Customer</p><p class="font-semibold text-slate-800" x-text="modal.customer_name"></p></div>
                        <div><p class="text-[10px] text-slate-400 uppercase font-bold">Jenis BC</p><p class="font-mono font-bold text-slate-800" x-text="modal.bc_doc_type"></p></div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label class="font-semibold">Tgl Kirim</label>
                            <input type="date" name="delivery_date" value="{{ old('delivery_date', now()->format('Y-m-d')) }}" required class="mt-1 w-full rounded-xl border px-3 py-2">
                        </div>
                        <div>
                            <label class="font-semibold">No. Kendaraan</label>
                            <input type="text" name="vehicle_no" value="{{ old('vehicle_no') }}" required placeholder="B 1234 XYZ" class="mt-1 w-full rounded-xl border px-3 py-2 uppercase font-mono">
                        </div>
                        <div>
                            <label class="font-semibold">Nama Driver</label>
                            <input type="text" name="driver_name" value="{{ old('driver_name') }}" required placeholder="Nama sopir" class="mt-1 w-full rounded-xl border px-3 py-2">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label class="font-semibold">No. HP Driver</label>
                            <input type="text" name="driver_phone" value="{{ old('driver_phone') }}" placeholder="08xxxx" class="mt-1 w-full rounded-xl border px-3 py-2 font-mono">
                        </div>
                        <div>
                            <label class="font-semibold">No. Dok. BC Keluar</label>
                            <input type="text" name="bc_doc_number" value="{{ old('bc_doc_number') }}" placeholder="Opsional / NPE" class="mt-1 w-full rounded-xl border px-3 py-2 font-mono">
                        </div>
                        <div>
                            <label class="font-semibold">Tgl Dok. BC</label>
                            <input type="date" name="bc_doc_date" value="{{ old('bc_doc_date') }}" class="mt-1 w-full rounded-xl border px-3 py-2">
                        </div>
                    </div>

                    <div>
                        <label class="font-semibold">Alamat / Tujuan Pengiriman</label>
                        <textarea name="destination" rows="2" required x-model="modal.destination" class="mt-1 w-full rounded-xl border px-3 py-2" placeholder="Alamat gudang / pelabuhan tujuan..."></textarea>
                    </div>

                    <div class="border rounded-xl p-3 space-y-2">
                        <div class="flex items-center justify-between">
                            <span class="font-bold text-slate-800">Pilih Karton SEALED (<span x-text="selectedIds.length"></span> dipilih)</span>
                            <button type="button" @click="toggleAll()" class="text-indigo-600 font-semibold hover:underline">Pilih Semua / Batal</button>
                        </div>
                        <div class="max-h-40 overflow-y-auto grid grid-cols-2 sm:grid-cols-3 gap-2">
                            <template x-for="c in modal.cartons" :key="c.id">
                                <label class="flex items-center gap-2 p-2 rounded-lg border bg-slate-50 cursor-pointer hover:bg-indigo-50/60">
                                    <input type="checkbox" name="carton_ids[]" :value="String(c.id)" x-model="selectedIds" class="rounded">
                                    <div class="min-w-0">
                                        <p class="font-mono font-bold text-slate-800 truncate" x-text="c.carton_no"></p>
                                        <p class="text-[10px] text-slate-500" x-text="`${Number(c.qty || 0).toFixed(2)} pcs`"></p>
                                    </div>
                                </label>
                            </template>
                        </div>
                    </div>

                    <div>
                        <label class="font-semibold">Catatan</label>
                        <textarea name="notes" rows="2" class="mt-1 w-full rounded-xl border px-3 py-2" placeholder="Catatan tambahan...">{{ old('notes') }}</textarea>
                    </div>

                    @if ($canShip)
                        <label class="flex items-center gap-2 text-emerald-700 font-semibold">
                            <input type="checkbox" name="ship_now" value="1" class="rounded">
                            <span>Langsung Posting SHIPPED &amp; sinkronkan status Sales Order</span>
                        </label>
                    @endif

                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="closeModal()" class="px-4 py-2 rounded-xl border">Batal</button>
                        <button type="submit" :disabled="selectedIds.length === 0"
                                class="px-5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 text-white font-semibold">
                            Simpan Surat Jalan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </template>
</div>

<script>
function deliveryPage() {
    return {
        modal: {
            open: false,
            action: '',
            packing_number: '',
            so_number: '',
            customer_name: '',
            destination: '',
            bc_doc_type: 'NON_BC',
            cartons: [],
        },
        selectedIds: [],
        setModalLock(open) {
            window.dispatchEvent(new CustomEvent('inv-modal-toggle', { detail: { open: Boolean(open) } }));
        },
        openCreateFromEl(el) {
            try {
                const payload = JSON.parse(el?.dataset?.payload || '{}');
                this.modal = {
                    open: true,
                    action: payload.action || '',
                    packing_number: payload.packing_number || '',
                    so_number: payload.so_number || '-',
                    customer_name: payload.customer_name || '-',
                    destination: payload.destination || '',
                    bc_doc_type: payload.bc_doc_type || 'NON_BC',
                    cartons: Array.isArray(payload.cartons) ? payload.cartons : [],
                };
                this.selectedIds = this.modal.cartons.map((c) => String(c.id));
                this.setModalLock(true);
            } catch (_) {}
        },
        closeModal() {
            if (!this.modal.open) return;
            this.modal.open = false;
            this.setModalLock(false);
        },
        toggleAll() {
            if (this.selectedIds.length === this.modal.cartons.length) {
                this.selectedIds = [];
            } else {
                this.selectedIds = this.modal.cartons.map((c) => String(c.id));
            }
        },
    };
}
</script>
@endsection