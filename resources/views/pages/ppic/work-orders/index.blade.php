@extends('layouts.app')

@section('title', 'Work Order & WIP')
@section('page_title', 'Work Order & WIP')
@section('page_subtitle', 'Split Multi-Line · Routing Operasi · Konsumsi Reservasi · Log WIP')

@push('styles')
<style>
    .wo-select {
        appearance: none;
        -webkit-appearance: none;
        border: 1px solid rgb(203 213 225 / 0.95);
        background-color: #ffffff;
        background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='14' height='14' viewBox='0 0 20 20' fill='none'%3E%3Cpath d='M5 7.5L10 12.5L15 7.5' stroke='%2364748b' stroke-width='1.75' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E");
        background-repeat: no-repeat;
        background-position: right 0.75rem center;
        background-size: 0.875rem 0.875rem;
        padding-right: 2.25rem;
        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
        transition: border-color 150ms ease, box-shadow 150ms ease, background-color 150ms ease;
    }
    .wo-select:hover {
        border-color: rgb(148 163 184);
    }
    .wo-select:focus {
        outline: none;
        border-color: rgb(79 70 229);
        box-shadow: 0 0 0 3px rgba(79, 70 229, 0.14);
    }
    .wo-input {
        border: 1px solid rgb(203 213 225 / 0.95);
        background-color: #ffffff;
        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
        transition: border-color 150ms ease, box-shadow 150ms ease;
    }
    .wo-input:hover {
        border-color: rgb(148 163 184);
    }
    .wo-input:focus {
        outline: none;
        border-color: rgb(79 70 229);
        box-shadow: 0 0 0 3px rgba(79, 70 229, 0.14);
    }
</style>
@endpush

@section('content')
@php
    $soPayload = $reservedOrders->map(fn ($so) => [
        'id' => $so->id,
        'so_number' => $so->so_number,
        'customer' => $so->customer?->name ?? 'Customer',
        'rev' => $so->revision_no ?? 0,
        'items' => $so->items->map(fn ($it) => [
            'id' => $it->id,
            'sku' => $it->item?->sku ?? 'SKU',
            'name' => $it->item?->name ?? 'Item',
            'qty' => (float) $it->qty_order,
        ])->values(),
    ])->values();
@endphp

<div
    class="space-y-5"
    x-data="woWorkspace({
        orders: @js($soPayload),
        defaultWcId: {{ (int) ($workCenters->first()?->id ?? 0) }},
    })"
    @keydown.escape.window="if (scheduleOpen) setModal(false)"
>
    {{-- KPI Strip --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        <div class="rounded-2xl bg-white border border-slate-200/90 p-4 shadow-sm">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">SO Siap Jadwal (RESERVED)</p>
            <p class="text-2xl font-bold text-emerald-600 mt-1">{{ $stats['reserved_so'] }}</p>
        </div>
        <div class="rounded-2xl bg-white border border-slate-200/90 p-4 shadow-sm">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">WO Scheduled</p>
            <p class="text-2xl font-bold text-indigo-600 mt-1">{{ $stats['scheduled'] }}</p>
        </div>
        <div class="rounded-2xl bg-white border border-slate-200/90 p-4 shadow-sm">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">WO In Progress</p>
            <p class="text-2xl font-bold text-amber-600 mt-1">{{ $stats['in_progress'] }}</p>
        </div>
        <div class="rounded-2xl bg-white border border-slate-200/90 p-4 shadow-sm">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">WO Completed</p>
            <p class="text-2xl font-bold text-slate-900 mt-1">{{ $stats['completed'] }}</p>
        </div>
    </div>

    {{-- Toolbar --}}
    <div class="rounded-2xl bg-white border border-slate-200/90 p-4 flex flex-wrap items-center justify-between gap-3 shadow-sm">
        <form method="GET" class="flex flex-wrap items-center gap-2">
            <select name="status" class="wo-select rounded-xl px-3 py-2 text-xs font-medium text-slate-700">
                @foreach(['ALL' => 'Semua Status', 'SCHEDULED' => 'SCHEDULED', 'IN_PROGRESS' => 'IN_PROGRESS', 'COMPLETED' => 'COMPLETED'] as $k => $lbl)
                    <option value="{{ $k }}" @selected($statusFilter === $k)>{{ $lbl }}</option>
                @endforeach
            </select>
            <input type="text" name="q" value="{{ $search }}" placeholder="Cari WO, SO, SKU..." class="wo-input rounded-xl px-3 py-2 text-xs w-52">
            <button type="submit" class="px-3.5 py-2 rounded-xl bg-slate-900 text-white text-xs font-semibold hover:bg-slate-800 transition">Filter</button>
        </form>

        @if ($canWrite)
            <button
                type="button"
                @click="setModal(true)"
                class="px-4 py-2 rounded-xl bg-indigo-600 text-white text-xs font-semibold hover:bg-indigo-500 shadow-sm shadow-indigo-600/25 transition"
            >
                + Jadwalkan WO Multi-Line
            </button>
        @endif
    </div>

    @if ($errors->any())
        <div class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs text-rose-700">
            {{ $errors->first() }}
        </div>
    @endif

    <div class="grid grid-cols-1 xl:grid-cols-12 gap-5">
        {{-- Daftar WO --}}
        <div class="xl:col-span-7 rounded-2xl bg-white border border-slate-200/90 shadow-sm overflow-hidden">
            <div class="px-4 py-3 border-b border-slate-100 flex items-center justify-between">
                <h2 class="text-sm font-bold text-slate-800">Daftar Work Order</h2>
                <span class="text-xs text-slate-400">{{ $workOrders->total() }} WO</span>
            </div>
            <div class="divide-y divide-slate-100">
                @forelse($workOrders as $wo)
                    @php
                        $pct = $wo->qty_planned > 0 ? min(100, round(($wo->qty_completed / $wo->qty_planned) * 100)) : 0;
                        $isSelected = $selectedWo && (int) $selectedWo->id === (int) $wo->id;
                    @endphp
                    <a
                        href="{{ route('ppic.work-orders.index', array_merge(request()->except('page'), ['wo_id' => $wo->id])) }}"
                        class="block px-4 py-3.5 transition {{ $isSelected ? 'bg-indigo-50/60 border-l-4 border-indigo-600' : 'hover:bg-slate-50' }}"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <div class="min-w-0">
                                <span class="text-xs font-mono font-bold text-slate-900">{{ $wo->wo_number }}</span>
                                <span class="ml-2 text-[11px] text-slate-500">SO: {{ $wo->so_number ?? ('#' . $wo->sales_order_id) }}</span>
                                @if($wo->line_code)
                                    <span class="ml-1.5 px-1.5 py-0.5 rounded bg-slate-100 border border-slate-200/80 text-[10px] font-mono text-slate-700">{{ $wo->line_code }}</span>
                                @endif
                            </div>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ match($wo->status) {
                                'COMPLETED' => 'bg-emerald-100 text-emerald-700',
                                'IN_PROGRESS' => 'bg-amber-100 text-amber-700',
                                default => 'bg-indigo-100 text-indigo-700'
                            } }}">{{ $wo->status }}</span>
                        </div>
                        <p class="text-xs text-slate-600 mt-1 truncate">{{ $wo->item_sku }} — {{ $wo->item_name }}</p>
                        <div class="mt-2 flex items-center gap-3">
                            <div class="flex-1 h-2 rounded-full bg-slate-100 overflow-hidden">
                                <div class="h-full bg-gradient-to-r from-indigo-500 to-emerald-400 rounded-full" style="width: {{ $pct }}%"></div>
                            </div>
                            <span class="text-[11px] font-mono text-slate-600 shrink-0">
                                {{ number_format((float) $wo->qty_completed, 2) }} / {{ number_format((float) $wo->qty_planned, 2) }} ({{ $pct }}%)
                            </span>
                        </div>
                    </a>
                @empty
                    <div class="p-8 text-center text-xs text-slate-400">Belum ada Work Order.</div>
                @endforelse
            </div>
            <div class="px-4 py-3 border-t border-slate-100">{{ $workOrders->links() }}</div>
        </div>

        {{-- Detail WO: Routing, Material Issue & WIP --}}
        <div class="xl:col-span-5 space-y-5">
            @if ($selectedWo)
                {{-- Routing Operasi --}}
                <div class="rounded-2xl bg-white border border-slate-200/90 shadow-sm p-4 space-y-3">
                    <div class="flex items-center justify-between">
                        <div>
                            <h3 class="text-sm font-bold text-slate-800">Routing Operasi / Line</h3>
                            <p class="text-[11px] text-slate-500 font-mono">{{ $selectedWo->wo_number }}</p>
                        </div>
                        <span class="text-[10px] text-slate-400">Final step = FG/Completed</span>
                    </div>
                    <div class="space-y-2">
                        @forelse($operations as $op)
                            <div class="rounded-xl border border-slate-200/80 bg-slate-50/70 px-3 py-2 flex items-center justify-between gap-2 text-xs">
                                <div>
                                    <p class="font-semibold text-slate-800">
                                        #{{ $op->seq_no }} {{ $op->operation_name }}
                                        @if($op->is_final)
                                            <span class="ml-1 px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-700 text-[9px] font-bold">FINAL</span>
                                        @endif
                                    </p>
                                    <p class="text-[10px] text-slate-500 font-mono">{{ $op->wc_code }} · {{ $op->wc_name }}</p>
                                </div>
                                <div class="text-right font-mono text-[11px]">
                                    <p class="text-slate-800">Good: {{ number_format((float) $op->qty_good, 2) }} / {{ number_format((float) $op->qty_planned, 2) }}</p>
                                    <p class="text-[10px] text-slate-400">Rcv: {{ number_format((float) $op->qty_received, 2) }} · Scrap: {{ number_format((float) $op->qty_scrap, 2) }}</p>
                                </div>
                            </div>
                        @empty
                            <p class="text-xs text-slate-400 text-center py-2">WO ini belum memiliki routing operasi terpisah.</p>
                        @endforelse
                    </div>
                </div>

                {{-- Material Issue --}}
                <div class="rounded-2xl bg-white border border-slate-200/90 shadow-sm p-4 space-y-3">
                    <h3 class="text-sm font-bold text-slate-800">Material Issue (Consumed)</h3>
                    @if ($canWrite && $reservations->where('status', 'RESERVED')->isNotEmpty())
                        <form method="POST" action="{{ route('ppic.work-orders.issue-material', $selectedWo->id) }}" class="grid grid-cols-1 sm:grid-cols-12 gap-2">
                            @csrf
                            <select name="reservation_id" class="wo-select sm:col-span-7 rounded-xl px-3 py-2 text-xs text-slate-700">
                                @foreach($reservations->where('status', 'RESERVED') as $res)
                                    <option value="{{ $res->id }}">
                                        #{{ $res->id }} · {{ $res->warehouseStock?->item?->sku ?? 'SKU' }} ({{ $res->warehouseStock?->bc_doc_type ?? 'BC' }}) — Sisa {{ number_format((float) $res->qty_reserved, 2) }}
                                    </option>
                                @endforeach
                            </select>
                            <input type="number" step="0.0001" min="0.0001" name="issue_qty" placeholder="Qty" required class="wo-input sm:col-span-3 rounded-xl px-3 py-2 text-xs">
                            <button type="submit" class="sm:col-span-2 rounded-xl bg-emerald-600 text-white text-xs font-semibold hover:bg-emerald-500">Issue</button>
                        </form>
                    @endif
                    <div class="divide-y divide-slate-100 max-h-40 overflow-y-auto text-xs">
                        @forelse($reservations as $res)
                            <div class="py-2 flex items-center justify-between gap-2">
                                <span class="font-medium text-slate-700 truncate">{{ $res->warehouseStock?->item?->sku ?? ('Res #' . $res->id) }}</span>
                                <span class="px-1.5 py-0.5 rounded text-[10px] font-bold {{ $res->status === 'CONSUMED' ? 'bg-slate-200 text-slate-700' : 'bg-emerald-100 text-emerald-700' }}">{{ $res->status }} · {{ number_format((float) $res->qty_reserved, 2) }}</span>
                            </div>
                        @empty
                            <p class="py-3 text-center text-slate-400">Tidak ada reservasi.</p>
                        @endforelse
                    </div>
                </div>

                {{-- Catat WIP per Operasi & Work Center --}}
                @php
                    $remainingWoQty = max(0, (float) $selectedWo->qty_planned - (float) $selectedWo->qty_completed);
                    $totalReservedQty = (float) $reservations->where('status', 'RESERVED')->sum('qty_reserved');
                    $consumedCount = (int) $reservations->where('status', 'CONSUMED')->count();
                @endphp
                <div
                    class="rounded-2xl bg-white border border-slate-200/90 shadow-sm p-4 space-y-3"
                    x-data="{
                        wipOpId: '',
                        wipWcId: '{{ (int) ($selectedWo->work_center_id ?? 0) }}',
                        onOpChange(e) {
                            const opt = e.target.selectedOptions?.[0];
                            const wc = opt?.dataset?.wc;
                            if (wc) this.wipWcId = wc;
                        }
                    }"
                >
                    <div class="flex items-center justify-between gap-2">
                        <h3 class="text-sm font-bold text-slate-800">Catat WIP per Operasi &amp; Work Center</h3>
                        <span class="text-[11px] font-mono text-slate-500">
                            Sisa WO: <strong class="text-slate-800">{{ number_format($remainingWoQty, 2) }}</strong>
                        </span>
                    </div>

                    <div class="rounded-xl border border-slate-200/80 bg-slate-50/80 px-3 py-2 flex flex-wrap items-center justify-between gap-2 text-[11px]">
                        <span class="text-slate-600">
                            Komponen Issue: <strong class="text-slate-900">{{ $consumedCount }}</strong> consumed
                        </span>
                        <span class="font-mono text-amber-700">
                            Sisa Reserved: <strong>{{ number_format($totalReservedQty, 2) }}</strong>
                        </span>
                    </div>

                    @if ($canWrite)
                        <form method="POST" action="{{ route('ppic.work-orders.wip', $selectedWo->id) }}" class="space-y-2">
                            @csrf
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                                @if($operations->isNotEmpty())
                                    <select name="operation_id" x-model="wipOpId" @change="onOpChange($event)" class="wo-select rounded-xl px-3 py-2 text-xs text-slate-700">
                                        <option value="">Auto / Pilih Operasi...</option>
                                        @foreach($operations as $op)
                                            <option value="{{ $op->id }}" data-wc="{{ $op->work_center_id }}">#{{ $op->seq_no }} {{ $op->operation_name }} ({{ $op->wc_code }})</option>
                                        @endforeach
                                    </select>
                                @endif
                                <select name="work_center_id" x-model="wipWcId" required class="wo-select rounded-xl px-3 py-2 text-xs text-slate-700 {{ $operations->isEmpty() ? 'sm:col-span-2' : '' }}">
                                    <option value="">Pilih Work Center...</option>
                                    @foreach($workCenters as $wc)
                                        <option value="{{ $wc->id }}">{{ $wc->code }} — {{ $wc->name }}</option>
                                    @endforeach
                                </select>
                                <select name="shift" class="wo-select rounded-xl px-3 py-2 text-xs text-slate-700">
                                    <option value="SHIFT_1">Shift 1</option>
                                    <option value="SHIFT_2">Shift 2</option>
                                    <option value="SHIFT_3">Shift 3</option>
                                </select>
                            </div>
                            <div class="grid grid-cols-3 gap-2">
                                <input type="number" step="0.0001" min="0" name="qty_in" placeholder="Qty In" required class="wo-input rounded-xl px-3 py-2 text-xs">
                                <input type="number" step="0.0001" min="0" name="qty_good" placeholder="Qty Good" required class="wo-input rounded-xl px-3 py-2 text-xs">
                                <input type="number" step="0.0001" min="0" name="qty_scrap" placeholder="Scrap" class="wo-input rounded-xl px-3 py-2 text-xs">
                            </div>
                            <div class="flex gap-2">
                                <input type="text" name="notes" placeholder="Catatan lini / shift..." class="wo-input flex-1 rounded-xl px-3 py-2 text-xs">
                                <button type="submit" class="px-4 py-2 rounded-xl bg-slate-900 text-white text-xs font-semibold hover:bg-slate-800">Simpan WIP</button>
                            </div>
                        </form>
                    @endif
                    <div class="divide-y divide-slate-100 max-h-48 overflow-y-auto text-xs">
                        @forelse($wipLogs as $log)
                            <div class="py-2 flex items-start justify-between gap-2">
                                <div>
                                    <p class="font-semibold text-slate-800">
                                        {{ $log->operation_name ? ('#' . $log->seq_no . ' ' . $log->operation_name . ' · ') : '' }}{{ $log->wc_code }}
                                        @if(!empty($log->shift))
                                            <span class="ml-1 px-1.5 py-0.5 rounded bg-slate-100 text-[10px] font-mono text-slate-600">{{ $log->shift }}</span>
                                        @endif
                                    </p>
                                    <p class="text-[11px] text-slate-600 font-mono">
                                        In: {{ number_format((float) $log->qty_in, 2) }} | Good: <span class="text-emerald-600">{{ number_format((float) $log->qty_good, 2) }}</span> | Scrap: <span class="text-rose-600">{{ number_format((float) $log->qty_scrap, 2) }}</span>
                                    </p>
                                    @if(!empty($log->notes))
                                        <p class="text-[10px] text-slate-400 mt-0.5">{{ $log->notes }}</p>
                                    @endif
                                </div>
                                <span class="text-[10px] font-mono text-slate-400">{{ substr((string) $log->recorded_at, 11, 5) }}</span>
                            </div>
                        @empty
                            <p class="py-3 text-center text-slate-400">Belum ada log WIP.</p>
                        @endforelse
                    </div>
                </div>
            @endif
        </div>
    </div>

    {{-- Modal Jadwalkan WO Multi-Line & Routing (Teleport ke body agar bebas blur) --}}
    <template x-teleport="body">
        <div
            x-cloak
            x-show="scheduleOpen"
            x-transition.opacity.duration.150ms
            class="fixed inset-0 z-[9999] bg-slate-950/55 backdrop-blur-sm flex items-start sm:items-center justify-center p-4 overflow-y-auto"
            role="dialog"
            aria-modal="true"
            aria-labelledby="wo-modal-title"
        >
            <div
                @click.outside="setModal(false)"
                class="bg-white rounded-2xl max-w-2xl w-full max-h-[90dvh] flex flex-col shadow-2xl border border-slate-200 overflow-hidden my-auto"
            >
                {{-- Header --}}
                <div class="px-5 py-4 border-b border-slate-200/80 flex items-center justify-between shrink-0 bg-gradient-to-r from-slate-50 via-white to-indigo-50/50">
                    <div>
                        <div class="flex items-center gap-2">
                            <h3 id="wo-modal-title" class="text-sm font-bold text-slate-900">Jadwalkan WO</h3>
                            <span class="px-2 py-0.5 rounded-full bg-indigo-100 text-indigo-700 text-[10px] font-semibold">Multi-Line &amp; Routing</span>
                        </div>
                        <p class="text-[11px] text-slate-500 mt-0.5">Pilih SO RESERVED, atur split paralel antar line, dan/atau urutan operasi.</p>
                    </div>
                    <button type="button" @click="setModal(false)" class="h-8 w-8 rounded-lg border border-slate-200 bg-white text-slate-400 hover:text-slate-700 hover:bg-slate-100 flex items-center justify-center transition">✕</button>
                </div>

                {{-- Body Form --}}
                <form
                    method="POST"
                    action="{{ route('ppic.work-orders.schedule') }}"
                    @submit="onSubmit($event)"
                    class="p-5 space-y-4 overflow-y-auto flex-1"
                >
                    @csrf

                    <div
                        x-cloak
                        x-show="formError"
                        class="rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs text-rose-700 font-medium"
                        x-text="formError"
                    ></div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Sales Order (RESERVED)</label>
                            <select name="sales_order_id" x-model="selectedSoId" @change="onSoChange()" required class="wo-select w-full rounded-xl px-3 py-2 text-xs text-slate-800">
                                <option value="">Pilih SO RESERVED...</option>
                                <template x-for="so in orders" :key="so.id">
                                    <option :value="so.id" x-text="`${so.so_number} — ${so.customer} (Rev-${so.rev})`"></option>
                                </template>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Item SO (Opsional)</label>
                            <select name="sales_order_item_id" x-model="selectedItemId" @change="onItemChange()" class="wo-select w-full rounded-xl px-3 py-2 text-xs text-slate-800">
                                <option value="">Semua Item SO</option>
                                <template x-for="it in currentItems()" :key="it.id">
                                    <option :value="it.id" x-text="`${it.sku} — Qty ${it.qty}`"></option>
                                </template>
                            </select>
                        </div>
                    </div>

                    {{-- Mode Split Paralel --}}
                    <div class="rounded-xl border border-slate-200/90 p-3.5 space-y-3 bg-slate-50/70">
                        <div class="flex items-center justify-between gap-2">
                            <label class="inline-flex items-center gap-2 text-xs font-bold text-slate-800 cursor-pointer">
                                <input type="checkbox" x-model="splitEnabled" @change="toggleSplitDefault()" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500/20">
                                <span>Split Qty ke Beberapa Line Paralel</span>
                            </label>
                            <button type="button" x-show="splitEnabled" @click="addSplit()" class="px-2.5 py-1 rounded-lg border border-indigo-200 bg-white text-xs font-semibold text-indigo-600 hover:bg-indigo-50 transition">+ Tambah Line</button>
                        </div>

                        <template x-if="splitEnabled">
                            <div class="space-y-2">
                                <div class="grid grid-cols-12 gap-2 text-[10px] font-semibold uppercase tracking-wider text-slate-400 px-1">
                                    <span class="col-span-7">Work Center / Line</span>
                                    <span class="col-span-4">Qty Planned</span>
                                    <span class="col-span-1 text-center">Hapus</span>
                                </div>
                                <template x-for="(sp, idx) in splits" :key="idx">
                                    <div class="grid grid-cols-12 gap-2 items-center">
                                        <select :name="`splits[${idx}][work_center_id]`" x-model="sp.work_center_id" required class="wo-select col-span-7 rounded-xl px-3 py-2 text-xs text-slate-800">
                                            <option value="">Pilih Line...</option>
                                            @foreach($workCenters as $wc)
                                                <option value="{{ $wc->id }}">{{ $wc->code }} — {{ $wc->name }}</option>
                                            @endforeach
                                        </select>
                                        <input type="number" step="0.0001" min="0.0001" :name="`splits[${idx}][qty]`" x-model="sp.qty" @input="validateSplitLive()" placeholder="Qty" required class="wo-input col-span-4 rounded-xl px-3 py-2 text-xs">
                                        <button type="button" @click="removeSplit(idx)" class="col-span-1 h-9 rounded-lg border border-slate-200 bg-white text-rose-500 hover:bg-rose-50 hover:text-rose-700 text-xs font-bold flex items-center justify-center transition">✕</button>
                                    </div>
                                </template>
                                <div class="flex flex-wrap items-center justify-between gap-2 text-[11px] font-mono pt-1">
                                    <span class="text-slate-600">
                                        Total Split: <strong x-text="splitSum().toFixed(2)"></strong>
                                        <template x-if="selectedItemQty() > 0">
                                            <span> / Target Item: <strong x-text="selectedItemQty().toFixed(2)"></strong></span>
                                        </template>
                                    </span>
                                    <span
                                        x-show="selectedItemQty() > 0"
                                        class="px-2 py-0.5 rounded-full text-[10px] font-semibold"
                                        :class="isSplitBalanced() ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700'"
                                        x-text="isSplitBalanced() ? 'Balance' : `Selisih: ${(selectedItemQty() - splitSum()).toFixed(2)}`"
                                    ></span>
                                </div>
                            </div>
                        </template>
                    </div>

                    {{-- Routing Tahapan --}}
                    <div class="rounded-xl border border-slate-200/90 p-3.5 space-y-3 bg-white">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-bold text-slate-800">Routing Operasi Berurutan (Opsional)</span>
                            <button type="button" @click="addOp()" class="px-2.5 py-1 rounded-lg border border-indigo-200 bg-indigo-50/40 text-xs font-semibold text-indigo-600 hover:bg-indigo-50 transition">+ Tambah Step</button>
                        </div>

                        <template x-if="operations.length > 0">
                            <div class="space-y-2">
                                <div class="grid grid-cols-12 gap-2 text-[10px] font-semibold uppercase tracking-wider text-slate-400 px-1">
                                    <span class="col-span-4">Nama Operasi</span>
                                    <span class="col-span-5">Work Center</span>
                                    <span class="col-span-2 text-center">Final</span>
                                    <span class="col-span-1 text-center">Hapus</span>
                                </div>
                                <template x-for="(op, idx) in operations" :key="idx">
                                    <div class="grid grid-cols-12 gap-2 items-center">
                                        <input type="text" :name="`operations[${idx}][operation_name]`" x-model="op.operation_name" placeholder="Cutting / Sewing / Assembly" required class="wo-input col-span-4 rounded-xl px-3 py-2 text-xs">
                                        <select :name="`operations[${idx}][work_center_id]`" x-model="op.work_center_id" required class="wo-select col-span-5 rounded-xl px-3 py-2 text-xs text-slate-800">
                                            <option value="">Pilih WC...</option>
                                            @foreach($workCenters as $wc)
                                                <option value="{{ $wc->id }}">{{ $wc->code }} — {{ $wc->name }}</option>
                                            @endforeach
                                        </select>
                                        <label class="col-span-2 h-9 rounded-xl border border-slate-200/90 bg-slate-50/70 inline-flex items-center justify-center gap-1 text-[10px] font-semibold text-slate-700 cursor-pointer">
                                            <input type="hidden" :name="`operations[${idx}][is_final]`" value="0">
                                            <input type="checkbox" :name="`operations[${idx}][is_final]`" value="1" :checked="op.is_final" @change="setFinalOp(idx)" class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500/20">
                                            <span>Final</span>
                                        </label>
                                        <button type="button" @click="removeOp(idx)" class="col-span-1 h-9 rounded-lg border border-slate-200 bg-white text-rose-500 hover:bg-rose-50 text-xs font-bold flex items-center justify-center transition">✕</button>
                                    </div>
                                </template>
                            </div>
                        </template>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Mulai Rencana</label>
                            <input type="datetime-local" name="planned_start_at" class="wo-input w-full rounded-xl px-3 py-2 text-xs">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Selesai Rencana</label>
                            <input type="datetime-local" name="planned_end_at" class="wo-input w-full rounded-xl px-3 py-2 text-xs">
                        </div>
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-600 mb-1">Catatan Produksi</label>
                        <input type="text" name="notes" placeholder="Catatan lini / shift / instruksi..." class="wo-input w-full rounded-xl px-3 py-2 text-xs">
                    </div>

                    {{-- Footer --}}
                    <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-200/80 sticky bottom-0 bg-white">
                        <button type="button" @click="setModal(false)" class="px-3.5 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600 hover:bg-slate-50 transition">Batal</button>
                        <button type="submit" :disabled="submitting" class="px-4 py-2 rounded-xl bg-indigo-600 text-white text-xs font-semibold hover:bg-indigo-500 disabled:opacity-60 transition">
                            <span x-text="submitting ? 'Menyimpan...' : 'Buat Jadwal WO'"></span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </template>
</div>

@push('scripts')
<script>
(function () {
    const factory = ({ orders, defaultWcId }) => ({
        orders: orders || [],
        defaultWcId: defaultWcId ? String(defaultWcId) : '',
        scheduleOpen: false,
        submitting: false,
        formError: '',
        selectedSoId: '',
        selectedItemId: '',
        splitEnabled: false,
        splits: [],
        operations: [],
        setModal(val) {
            this.scheduleOpen = Boolean(val);
            if (!val) {
                this.formError = '';
                this.submitting = false;
            }
            window.dispatchEvent(new CustomEvent('inv-modal-toggle', { detail: { open: Boolean(val) } }));
        },
        currentItems() {
            const so = this.orders.find(o => String(o.id) === String(this.selectedSoId));
            return so ? (so.items || []) : [];
        },
        selectedItemQty() {
            const it = this.currentItems().find(i => String(i.id) === String(this.selectedItemId));
            return it ? Number(it.qty || 0) : 0;
        },
        onSoChange() {
            this.formError = '';
            const items = this.currentItems();
            this.selectedItemId = items.length === 1 ? String(items[0].id) : '';
            if (this.splitEnabled) this.toggleSplitDefault();
        },
        onItemChange() {
            this.formError = '';
            if (this.splitEnabled) this.toggleSplitDefault();
        },
        toggleSplitDefault() {
            this.formError = '';
            if (!this.splitEnabled) {
                this.splits = [];
                return;
            }
            const qty = this.selectedItemQty();
            const half = qty > 0 ? Number((qty / 2).toFixed(2)) : 0;
            this.splits = [
                { work_center_id: this.defaultWcId, qty: half > 0 ? half : '' },
                { work_center_id: this.defaultWcId, qty: qty > 0 ? Number((qty - half).toFixed(2)) : '' },
            ];
        },
        addSplit() {
            this.splits.push({ work_center_id: this.defaultWcId, qty: '' });
        },
        removeSplit(i) {
            if (this.splits.length <= 1) {
                this.splitEnabled = false;
                this.splits = [];
                return;
            }
            this.splits.splice(i, 1);
            this.validateSplitLive();
        },
        splitSum() {
            return this.splits.reduce((acc, r) => acc + (Number(r.qty) || 0), 0);
        },
        isSplitBalanced() {
            const target = this.selectedItemQty();
            if (target <= 0) return this.splitSum() > 0;
            return Math.abs(this.splitSum() - target) <= 0.01;
        },
        validateSplitLive() {
            if (!this.splitEnabled) {
                this.formError = '';
                return;
            }
            const target = this.selectedItemQty();
            if (target > 0 && !this.isSplitBalanced()) {
                this.formError = `Total split (${this.splitSum().toFixed(2)}) belum sama dengan qty item (${target.toFixed(2)}).`;
            } else {
                this.formError = '';
            }
        },
        addOp() {
            const isFirst = this.operations.length === 0;
            this.operations.push({
                operation_name: '',
                work_center_id: this.defaultWcId,
                is_final: isFirst,
            });
            if (isFirst) {
                this.setFinalOp(0);
            }
        },
        setFinalOp(activeIdx) {
            this.operations = this.operations.map((op, i) => ({
                ...op,
                is_final: i === activeIdx,
            }));
        },
        removeOp(i) {
            const removedWasFinal = Boolean(this.operations[i]?.is_final);
            this.operations.splice(i, 1);
            if (removedWasFinal && this.operations.length > 0) {
                this.setFinalOp(this.operations.length - 1);
            }
        },
        onSubmit(e) {
            this.formError = '';
            if (this.splitEnabled) {
                if (!this.selectedItemId) {
                    e.preventDefault();
                    this.formError = 'Pilih Item SO spesifik terlebih dahulu saat menggunakan Split Multi-Line.';
                    return;
                }
                if (this.splits.some(s => !s.work_center_id || Number(s.qty) <= 0)) {
                    e.preventDefault();
                    this.formError = 'Lengkapi Work Center dan Qty (> 0) untuk setiap baris split.';
                    return;
                }
                if (!this.isSplitBalanced()) {
                    e.preventDefault();
                    this.formError = `Total split (${this.splitSum().toFixed(2)}) harus sama dengan qty item (${this.selectedItemQty().toFixed(2)}).`;
                    return;
                }
            }
            this.submitting = true;
        },
    });

    if (window.Alpine) {
        window.Alpine.data('woWorkspace', factory);
    } else {
        document.addEventListener('alpine:init', () => {
            window.Alpine.data('woWorkspace', factory);
        });
    }
    window.woWorkspace = factory;
})();
</script>
@endpush
@endsection