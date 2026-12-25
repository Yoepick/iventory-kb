@extends('layouts.app')

@section('title', 'Monitoring Pengiriman SO')
@section('page_title', 'Monitoring Pengiriman & Status SO')
@section('page_subtitle', 'Ringkasan Ordered vs RESERVED, WIP, SEALED, SHIPPED (Delivery Order), dan RELEASED (BC Keluar)')

@section('content')
<div x-data="shipmentTrackingPage()" @keydown.escape.window="closeModal()" class="space-y-5">
    {{-- KPI Cards --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-2xl border p-4 shadow-sm">
            <p class="text-[11px] font-bold text-slate-500 uppercase">SO Terpantau (Halaman)</p>
            <p class="text-2xl font-extrabold mt-1 text-slate-900">{{ number_format($rows->count()) }}</p>
        </div>
        <div class="bg-white rounded-2xl border p-4 shadow-sm">
            <p class="text-[11px] font-bold text-indigo-700 uppercase">Qty Ordered</p>
            <p class="text-2xl font-extrabold mt-1 text-indigo-700 font-mono">{{ number_format($summary['ordered_qty'], 2) }}</p>
        </div>
        <div class="bg-white rounded-2xl border p-4 shadow-sm">
            <p class="text-[11px] font-bold text-amber-700 uppercase">Qty Shipped (DO)</p>
            <p class="text-2xl font-extrabold mt-1 text-amber-700 font-mono">{{ number_format($summary['shipped_qty'], 2) }}</p>
        </div>
        <div class="bg-white rounded-2xl border p-4 shadow-sm">
            <p class="text-[11px] font-bold text-emerald-700 uppercase">Qty Released (BC)</p>
            <p class="text-2xl font-extrabold mt-1 text-emerald-700 font-mono">{{ number_format($summary['released_qty'], 2) }}</p>
        </div>
    </div>

    {{-- Filter --}}
    <div class="bg-white rounded-2xl border p-4 shadow-sm flex flex-wrap items-center justify-between gap-3">
        <form method="GET" class="flex flex-wrap gap-2">
            <select name="stage" class="text-xs rounded-xl border px-3 py-2">
                <option value="">Semua Tahap</option>
                <option value="IN_PROGRESS" @selected($stage === 'IN_PROGRESS')>Sedang Berjalan</option>
                <option value="RESERVED" @selected($stage === 'RESERVED')>RESERVED</option>
                <option value="WIP" @selected($stage === 'WIP')>WIP</option>
                <option value="SEALED" @selected($stage === 'SEALED')>SEALED</option>
                <option value="SHIPPED" @selected($stage === 'SHIPPED')>SHIPPED</option>
                <option value="RELEASED_PARTIAL" @selected($stage === 'RELEASED_PARTIAL')>RELEASED (Parsial)</option>
                <option value="RELEASED_FULL" @selected($stage === 'RELEASED_FULL')>RELEASED (Penuh)</option>
            </select>
            <input type="text" name="q" value="{{ $search }}" placeholder="Cari No. SO / Customer..." class="text-xs rounded-xl border px-3 py-2 w-64">
            <button type="submit" class="px-4 py-2 rounded-xl bg-slate-900 text-white text-xs font-semibold">Filter</button>
        </form>
    </div>

    {{-- Tabel Monitoring --}}
    <div class="bg-white rounded-2xl border shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-950 text-slate-200 uppercase text-[10px]">
                    <tr>
                        <th class="px-4 py-3">Sales Order / Customer</th>
                        <th class="px-4 py-3 text-right">Ordered</th>
                        <th class="px-4 py-3 text-right">Reserved</th>
                        <th class="px-4 py-3 text-right">WIP</th>
                        <th class="px-4 py-3 text-right">Sealed</th>
                        <th class="px-4 py-3 text-right">Shipped (DO)</th>
                        <th class="px-4 py-3 text-right">Released (BC)</th>
                        <th class="px-4 py-3">ETA / Ref Terakhir</th>
                        <th class="px-4 py-3 text-center">Tahap</th>
                        <th class="px-4 py-3 text-right">Detail</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 font-mono">
                    @forelse ($rows as $r)
                        @php
                            $pct = $r['ordered'] > 0 ? min(100, round(($r['released'] / $r['ordered']) * 100)) : 0;
                            $badge = match($r['stage']) {
                                'RELEASED_FULL'    => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                'RELEASED_PARTIAL' => 'bg-teal-50 text-teal-700 border-teal-200',
                                'SHIPPED'          => 'bg-indigo-50 text-indigo-700 border-indigo-200',
                                'SEALED'           => 'bg-sky-50 text-sky-700 border-sky-200',
                                'WIP'              => 'bg-amber-50 text-amber-700 border-amber-200',
                                'RESERVED'         => 'bg-violet-50 text-violet-700 border-violet-200',
                                default            => 'bg-slate-100 text-slate-600 border-slate-200',
                            };
                        @endphp
                        <tr class="hover:bg-indigo-50/40">
                            <td class="px-4 py-3 font-sans">
                                <p class="font-mono font-bold text-indigo-700">{{ $r['so_number'] }}</p>
                                <p class="text-[11px] text-slate-600">{{ $r['customer_name'] }}</p>
                            </td>
                            <td class="px-4 py-3 text-right font-bold text-slate-900">{{ number_format($r['ordered'], 2) }}</td>
                            <td class="px-4 py-3 text-right text-violet-700">{{ number_format($r['reserved'], 2) }}</td>
                            <td class="px-4 py-3 text-right text-amber-700">{{ number_format($r['wip'], 2) }}</td>
                            <td class="px-4 py-3 text-right text-sky-700">{{ number_format($r['sealed'], 2) }}</td>
                            <td class="px-4 py-3 text-right text-indigo-700">{{ number_format($r['shipped'], 2) }}</td>
                            <td class="px-4 py-3 text-right font-bold text-emerald-700">{{ number_format($r['released'], 2) }}</td>
                            <td class="px-4 py-3 font-sans text-[11px]">
                                <p class="font-semibold text-slate-800">ETA: {{ $r['delivery_due'] }}</p>
                                <p class="font-mono text-[10px] text-slate-500">SJ: {{ $r['last_do'] }} · BC: {{ $r['last_bc'] }}</p>
                            </td>
                            <td class="px-4 py-3 text-center font-sans">
                                <span class="px-2 py-0.5 rounded-full border text-[10px] font-bold {{ $badge }}">{{ $r['stage'] }}</span>
                                <div class="w-20 mx-auto mt-1.5 h-1.5 rounded-full bg-slate-100 overflow-hidden">
                                    <div class="h-full bg-emerald-500" style="width: {{ $pct }}%"></div>
                                </div>
                            </td>
                            <td class="px-4 py-3 text-right font-sans">
                                <button type="button"
                                        @click="openDetail('{{ route('marketing.shipment-tracking.detail', $r['id']) }}')"
                                        class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 border text-slate-700 font-semibold">
                                    Log
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="10" class="px-4 py-8 text-center font-sans text-slate-400">Belum ada data Sales Order untuk dimonitor.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t">{{ $orders->links() }}</div>
    </div>

    {{-- Modal Log DO & BC --}}
    <template x-teleport="body">
        <div x-cloak x-show="modal.open" class="inv-modal-backdrop flex items-center justify-center p-4 overflow-y-auto">
            <div @click.outside="closeModal()" class="bg-white rounded-2xl max-w-2xl w-full shadow-2xl overflow-hidden text-xs my-auto">
                <div class="px-6 py-4 bg-slate-950 text-white font-bold flex justify-between items-center">
                    <span x-text="`Riwayat Kirim & BC · ${modal.so_number}`"></span>
                    <button type="button" @click="closeModal()">✕</button>
                </div>
                <div class="p-6 space-y-4">
                    <div>
                        <p class="font-bold text-slate-800 mb-1.5">Surat Jalan (Delivery Order)</p>
                        <div class="border rounded-xl overflow-hidden">
                            <table class="w-full text-left font-mono">
                                <thead class="bg-slate-50 text-[10px] uppercase text-slate-500">
                                    <tr><th class="px-3 py-2">No. SJ</th><th class="px-3 py-2">Armada</th><th class="px-3 py-2 text-right">Qty</th><th class="px-3 py-2">Status</th></tr>
                                </thead>
                                <tbody class="divide-y">
                                    <template x-for="d in modal.deliveries" :key="d.id">
                                        <tr>
                                            <td class="px-3 py-2 font-bold" x-text="d.delivery_number"></td>
                                            <td class="px-3 py-2" x-text="d.vehicle_no || '-'"></td>
                                            <td class="px-3 py-2 text-right" x-text="Number(d.total_qty || 0).toFixed(2)"></td>
                                            <td class="px-3 py-2" x-text="d.status"></td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div>
                        <p class="font-bold text-slate-800 mb-1.5">Dokumen BC Keluar</p>
                        <div class="border rounded-xl overflow-hidden">
                            <table class="w-full text-left font-mono">
                                <thead class="bg-slate-50 text-[10px] uppercase text-slate-500">
                                    <tr><th class="px-3 py-2">No. BC</th><th class="px-3 py-2">Jenis/Aju</th><th class="px-3 py-2 text-right">Qty</th><th class="px-3 py-2">Status</th></tr>
                                </thead>
                                <tbody class="divide-y">
                                    <template x-for="b in modal.bc_docs" :key="b.id">
                                        <tr>
                                            <td class="px-3 py-2 font-bold" x-text="b.bc_number"></td>
                                            <td class="px-3 py-2" x-text="`${b.bc_doc_type} · ${b.bc_doc_number || '-'}`"></td>
                                            <td class="px-3 py-2 text-right" x-text="Number(b.total_qty || 0).toFixed(2)"></td>
                                            <td class="px-3 py-2" x-text="b.status"></td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </template>
</div>

<script>
function shipmentTrackingPage() {
    return {
        modal: { open: false, so_number: '', deliveries: [], bc_docs: [] },
        async openDetail(url) {
            try {
                const res = await fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                if (!res.ok) return;
                const data = await res.json();
                this.modal = {
                    open: true,
                    so_number: data.so_number || '-',
                    deliveries: Array.isArray(data.deliveries) ? data.deliveries : [],
                    bc_docs: Array.isArray(data.bc_docs) ? data.bc_docs : [],
                };
                window.dispatchEvent(new CustomEvent('inv-modal-toggle', { detail: { open: true } }));
            } catch (_) {}
        },
        closeModal() {
            if (!this.modal.open) return;
            this.modal.open = false;
            window.dispatchEvent(new CustomEvent('inv-modal-toggle', { detail: { open: false } }));
        },
    };
}
</script>
@endsection