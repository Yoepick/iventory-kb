@extends('layouts.app')

@section('title', 'Dashboard Inventory')
@section('page_title', 'Dashboard Operasional')
@section('page_subtitle', 'Ringkasan SO Marketing, Stok Multi Gudang, WIP Multi Produksi & Dokumen BC')

@section('content')
<div
    x-data="inventoryDashboard({
        warehouses: @js($warehouses ?? []),
        rows: @js($recentOrders ?? []),
    })"
    class="space-y-6"
>
    {{-- Filter Bar --}}
    <div class="flex flex-wrap items-center justify-between gap-3 bg-white p-4 rounded-2xl border border-slate-200/80 shadow-sm">
        <div class="flex flex-wrap items-center gap-2">
            <button
                @click="selectedWarehouse = 'ALL'"
                :class="selectedWarehouse === 'ALL' ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'"
                class="px-3.5 py-1.5 rounded-xl text-xs font-semibold transition"
            >Semua Gudang</button>
            <template x-for="wh in warehouses" :key="wh.code">
                <button
                    @click="selectedWarehouse = wh.code"
                    :class="selectedWarehouse === wh.code ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'"
                    class="px-3.5 py-1.5 rounded-xl text-xs font-semibold transition"
                    x-text="wh.name"
                ></button>
            </template>
        </div>

        <div class="flex items-center gap-2">
            <a href="{{ url('/sales-orders/create') }}" class="px-3.5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold shadow-sm transition">
                + Sales Order Baru
            </a>
            <a href="{{ url('/transfers/create') }}" class="px-3.5 py-2 rounded-xl bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 text-xs font-semibold transition">
                Transfer Gudang
            </a>
        </div>
    </div>

    {{-- Pipeline Strip --}}
    <div class="grid grid-cols-2 md:grid-cols-5 gap-3">
        @php
            $stages = [
                ['label' => '1. Marketing SO', 'val' => $kpis['so_active'] ?? 12, 'tone' => 'border-cyan-500/40 bg-cyan-50/40'],
                ['label' => '2. PPIC / PR', 'val' => $kpis['pr_open'] ?? 4, 'tone' => 'border-indigo-500/40 bg-indigo-50/40'],
                ['label' => '3. Transfer WH', 'val' => $kpis['wh_transit'] ?? 6, 'tone' => 'border-emerald-500/40 bg-emerald-50/40'],
                ['label' => '4. WIP Produksi', 'val' => $kpis['wo_wip'] ?? 9, 'tone' => 'border-fuchsia-500/40 bg-fuchsia-50/40'],
                ['label' => '5. Siap Kirim FG', 'val' => $kpis['fg_ready'] ?? 5, 'tone' => 'border-amber-500/40 bg-amber-50/40'],
            ];
        @endphp
        @foreach($stages as $stage)
            <div class="rounded-2xl border {{ $stage['tone'] }} p-4 transition hover:-translate-y-0.5 hover:shadow-md duration-200">
                <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">{{ $stage['label'] }}</p>
                <p class="text-2xl font-bold text-slate-900 mt-1">{{ $stage['val'] }}</p>
            </div>
        @endforeach
    </div>

    {{-- Warehouse Utilization Cards --}}
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <template x-for="wh in warehouses" :key="wh.code">
            <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-sm hover:border-indigo-300 transition">
                <div class="flex items-center justify-between">
                    <div>
                        <span class="text-[11px] font-semibold text-indigo-600 uppercase" x-text="wh.zone"></span>
                        <h3 class="text-sm font-bold text-slate-900" x-text="wh.name"></h3>
                    </div>
                    <span class="text-xs font-bold text-slate-700" x-text="wh.occupancy + '%'"></span>
                </div>
                <div class="mt-3 h-2 w-full rounded-full bg-slate-100 overflow-hidden">
                    <div
                        class="h-full rounded-full bg-gradient-to-r from-indigo-500 to-cyan-400 transition-all duration-500"
                        :style="`width: ${wh.occupancy}%`"
                    ></div>
                </div>
                <div class="mt-3 flex justify-between text-[11px] text-slate-500">
                    <span>Reserved: <strong class="text-slate-700" x-text="wh.reserved"></strong></span>
                    <span>BC Ref: <strong class="text-slate-700" x-text="wh.bc_doc"></strong></span>
                </div>
            </div>
        </template>
    </div>

    {{-- Live SO -> WO Tracking Table --}}
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-sm font-bold text-slate-900">Tracking Sales Order ke Lini Produksi</h2>
                <p class="text-xs text-slate-500">Klik baris untuk melihat detail alokasi gudang & progres WIP</p>
            </div>
            <input
                type="text"
                x-model="query"
                placeholder="Filter SO / Buyer / Lini..."
                class="text-xs rounded-xl border border-slate-200 px-3 py-2 focus:outline-none focus:border-indigo-500"
            >
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase text-[11px]">
                    <tr>
                        <th class="px-5 py-3">No. SO</th>
                        <th class="px-5 py-3">Buyer / Model</th>
                        <th class="px-5 py-3">Gudang Asal</th>
                        <th class="px-5 py-3">Lini Produksi</th>
                        <th class="px-5 py-3">Status</th>
                        <th class="px-5 py-3 text-right">Progres</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <template x-for="row in filteredRows" :key="row.so_no">
                        <tr @click="activeRow = row" class="hover:bg-indigo-50/40 cursor-pointer transition">
                            <td class="px-5 py-3.5 font-semibold text-slate-900" x-text="row.so_no"></td>
                            <td class="px-5 py-3.5 text-slate-700" x-text="row.buyer_model"></td>
                            <td class="px-5 py-3.5 text-slate-600" x-text="row.warehouse"></td>
                            <td class="px-5 py-3.5 text-slate-600" x-text="row.line"></td>
                            <td class="px-5 py-3.5">
                                <span class="px-2.5 py-1 rounded-full text-[11px] font-semibold bg-indigo-100 text-indigo-700" x-text="row.status"></span>
                            </td>
                            <td class="px-5 py-3.5 text-right font-bold text-slate-800" x-text="row.progress + '%'"></td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>
    </div>

    {{-- Detail Modal (Backdrop Blur) --}}
    <div
        x-cloak
        x-show="activeRow"
        x-transition.opacity.duration.200ms
        @keydown.escape.window="activeRow = null"
        class="fixed inset-0 z-[80] flex items-center justify-center p-4 bg-slate-950/60 backdrop-blur-sm"
    >
        <div
            @click.outside="activeRow = null"
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0 scale-95"
            x-transition:enter-end="opacity-100 scale-100"
            class="bg-white rounded-2xl max-w-lg w-full p-6 shadow-2xl border border-slate-200"
        >
            <div class="flex items-start justify-between">
                <div>
                    <p class="text-xs font-semibold text-indigo-600" x-text="activeRow?.so_no"></p>
                    <h3 class="text-base font-bold text-slate-900" x-text="activeRow?.buyer_model"></h3>
                </div>
                <button @click="activeRow = null" class="text-slate-400 hover:text-slate-700">✕</button>
            </div>
            <dl class="mt-4 grid grid-cols-2 gap-3 text-xs">
                <div class="p-3 rounded-xl bg-slate-50">
                    <dt class="text-slate-500">Gudang</dt>
                    <dd class="font-semibold text-slate-900 mt-0.5" x-text="activeRow?.warehouse"></dd>
                </div>
                <div class="p-3 rounded-xl bg-slate-50">
                    <dt class="text-slate-500">Lini Produksi</dt>
                    <dd class="font-semibold text-slate-900 mt-0.5" x-text="activeRow?.line"></dd>
                </div>
            </dl>
            <div class="mt-5 flex justify-end gap-2">
                <button @click="activeRow = null" class="px-4 py-2 rounded-xl bg-slate-900 text-white text-xs font-semibold">Tutup</button>
            </div>
        </div>
    </div>
</div>

<script>
    function inventoryDashboard(initial) {
        return {
            selectedWarehouse: 'ALL',
            query: '',
            activeRow: null,
            warehouses: initial.warehouses.length ? initial.warehouses : [
                { code: 'WH-RM', name: 'Gudang Bahan Baku', zone: 'BC 2.3 / 4.0', occupancy: 76, reserved: '1.240 roll', bc_doc: 'BC 2.3-00412' },
                { code: 'WH-WIP', name: 'Gudang Transit / WIP', zone: 'Line Buffer', occupancy: 54, reserved: '680 pair', bc_doc: 'INTERNAL-WO' },
                { code: 'WH-FG', name: 'Gudang Barang Jadi', zone: 'Export Ready', occupancy: 63, reserved: '2.150 pair', bc_doc: 'BC 3.0-00198' },
            ],
            rows: initial.rows.length ? initial.rows : [
                { so_no: 'SO-2026-104', buyer_model: 'Buyer A · Runner X1', warehouse: 'WH-RM', line: 'Line Cutting & Sewing A', status: 'WIP Cutting', progress: 45 },
                { so_no: 'SO-2026-105', buyer_model: 'Buyer B · Trail Pro', warehouse: 'WH-WIP', line: 'Line Assembling B', status: 'QC In-Process', progress: 78 },
                { so_no: 'SO-2026-106', buyer_model: 'Buyer C · Court Classic', warehouse: 'WH-FG', line: 'Packing & Export', status: 'Ready FG', progress: 100 },
            ],
            get filteredRows() {
                return this.rows.filter(r => {
                    const matchWh = this.selectedWarehouse === 'ALL' || r.warehouse === this.selectedWarehouse;
                    const q = this.query.toLowerCase();
                    const matchQ = !q || [r.so_no, r.buyer_model, r.line, r.status].some(v => (v || '').toLowerCase().includes(q));
                    return matchWh && matchQ;
                });
            },
        };
    }
</script>
@endsection