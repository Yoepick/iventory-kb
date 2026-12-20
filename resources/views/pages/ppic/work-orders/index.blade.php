@extends('layouts.app')

@section('title', 'Work Order & WIP')
@section('page_title', 'Work Order & WIP')
@section('page_subtitle', 'Split Multi-Line · Routing Operasi · Konsumsi Reservasi · Log WIP')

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
>
    {{-- KPI Strip --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        <div class="rounded-2xl bg-white border border-slate-200/80 p-4 shadow-sm">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">SO Siap Jadwal (RESERVED)</p>
            <p class="text-2xl font-bold text-emerald-600 mt-1">{{ $stats['reserved_so'] }}</p>
        </div>
        <div class="rounded-2xl bg-white border border-slate-200/80 p-4 shadow-sm">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">WO Scheduled</p>
            <p class="text-2xl font-bold text-indigo-600 mt-1">{{ $stats['scheduled'] }}</p>
        </div>
        <div class="rounded-2xl bg-white border border-slate-200/80 p-4 shadow-sm">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">WO In Progress</p>
            <p class="text-2xl font-bold text-amber-600 mt-1">{{ $stats['in_progress'] }}</p>
        </div>
        <div class="rounded-2xl bg-white border border-slate-200/80 p-4 shadow-sm">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">WO Completed</p>
            <p class="text-2xl font-bold text-slate-900 mt-1">{{ $stats['completed'] }}</p>
        </div>
    </div>

    {{-- Toolbar --}}
    <div class="rounded-2xl bg-white border border-slate-200/80 p-4 flex flex-wrap items-center justify-between gap-3 shadow-sm">
        <form method="GET" class="flex flex-wrap items-center gap-2">
            <select name="status" class="rounded-xl border-slate-200 text-xs font-medium text-slate-700">
                @foreach(['ALL' => 'Semua Status', 'SCHEDULED' => 'SCHEDULED', 'IN_PROGRESS' => 'IN_PROGRESS', 'COMPLETED' => 'COMPLETED'] as $k => $lbl)
                    <option value="{{ $k }}" @selected($statusFilter === $k)>{{ $lbl }}</option>
                @endforeach
            </select>
            <input type="text" name="q" value="{{ $search }}" placeholder="Cari WO, SO, SKU..." class="rounded-xl border-slate-200 text-xs w-52">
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
        <div class="xl:col-span-7 rounded-2xl bg-white border border-slate-200/80 shadow-sm overflow-hidden">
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
                                    <span class="ml-1.5 px-1.5 py-0.5 rounded bg-slate-100 text-[10px] font-mono text-slate-700">{{ $wo->line_code }}</span>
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
                <div class="rounded-2xl bg-white border border-slate-200/80 shadow-sm p-4 space-y-3">
                    <div class="flex items-center justify-between">
                        <div>
                            <h3 class="text-sm font-bold text-slate-800">Routing Operasi / Line</h3>
                            <p class="text-[11px] text-slate-500 font-mono">{{ $selectedWo->wo_number }}</p>
                        </div>
                        <span class="text-[10px] text-slate-400">Final step = FG/Completed</span>
                    </div>
                    <div class="space-y-2">
                        @forelse($operations as $op)
                            <div class="rounded-xl border border-slate-100 bg-slate-50/70 px-3 py-2 flex items-center justify-between gap-2 text-xs">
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
                <div class="rounded-2xl bg-white border border-slate-200/80 shadow-sm p-4 space-y-3">
                    <h3 class="text-sm font-bold text-slate-800">Material Issue (Consumed)</h3>
                    @if ($canWrite && $reservations->where('status', 'RESERVED')->isNotEmpty())
                        <form method="POST" action="{{ route('ppic.work-orders.issue-material', $selectedWo->id) }}" class="grid grid-cols-1 sm:grid-cols-12 gap-2">
                            @csrf
                            <select name="reservation_id" class="sm:col-span-7 rounded-xl border-slate-200 text-xs">
                                @foreach($reservations->where('status', 'RESERVED') as $res)
                                    <option value="{{ $res->id }}">
                                        #{{ $res->id }} · {{ $res->warehouseStock?->item?->sku ?? 'SKU' }} ({{ $res->warehouseStock?->bc_doc_type ?? 'BC' }}) — Sisa {{ number_format((float) $res->qty_reserved, 2) }}
                                    </option>
                                @endforeach
                            </select>
                            <input type="number" step="0.0001" min="0.0001" name="issue_qty" placeholder="Qty" required class="sm:col-span-3 rounded-xl border-slate-200 text-xs">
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

                {{-- Catat WIP per Operasi / Work Center --}}
                <div class="rounded-2xl bg-white border border-slate-200/80 shadow-sm p-4 space-y-3">
                    <h3 class="text-sm font-bold text-slate-800">Catat WIP per Operasi &amp; Work Center</h3>
                    @if ($canWrite)
                        <form method="POST" action="{{ route('ppic.work-orders.wip', $selectedWo->id) }}" class="space-y-2">
                            @csrf
                            <div class="grid grid-cols-2 gap-2">
                                @if($operations->isNotEmpty())
                                    <select name="operation_id" class="rounded-xl border-slate-200 text-xs">
                                        <option value="">Auto / Pilih Operasi...</option>
                                        @foreach($operations as $op)
                                            <option value="{{ $op->id }}" data-wc="{{ $op->work_center_id }}">#{{ $op->seq_no }} {{ $op->operation_name }} ({{ $op->wc_code }})</option>
                                        @endforeach
                                    </select>
                                @endif
                                <select name="work_center_id" required class="rounded-xl border-slate-200 text-xs">
                                    <option value="">Pilih Work Center...</option>
                                    @foreach($workCenters as $wc)
                                        <option value="{{ $wc->id }}" @selected((int) ($selectedWo->work_center_id ?? 0) === (int) $wc->id)>{{ $wc->code }} — {{ $wc->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="grid grid-cols-3 gap-2">
                                <input type="number" step="0.0001" min="0" name="qty_in" placeholder="Qty In" required class="rounded-xl border-slate-200 text-xs">
                                <input type="number" step="0.0001" min="0" name="qty_good" placeholder="Qty Good" required class="rounded-xl border-slate-200 text-xs">
                                <input type="number" step="0.0001" min="0" name="qty_scrap" placeholder="Scrap" class="rounded-xl border-slate-200 text-xs">
                            </div>
                            <div class="flex gap-2">
                                <input type="text" name="notes" placeholder="Catatan lini / shift..." class="flex-1 rounded-xl border-slate-200 text-xs">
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
                                    </p>
                                    <p class="text-[11px] text-slate-600 font-mono">
                                        In: {{ number_format((float) $log->qty_in, 2) }} | Good: <span class="text-emerald-600">{{ number_format((float) $log->qty_good, 2) }}</span> | Scrap: <span class="text-rose-600">{{ number_format((float) $log->qty_scrap, 2) }}</span>
                                    </p>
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

    {{-- Modal Jadwalkan WO Multi-Line & Routing --}}
    <div x-cloak x-show="scheduleOpen" class="inv-modal-backdrop flex items-center justify-center p-4 overflow-y-auto">
        <div @click.outside="setModal(false)" class="bg-white rounded-2xl max-w-2xl w-full p-5 shadow-2xl border border-slate-200 space-y-4 my-auto">
            <div class="flex items-center justify-between">
                <h3 class="text-sm font-bold text-slate-900">Jadwalkan WO (Split Multi-Line &amp; Routing)</h3>
                <button type="button" @click="setModal(false)" class="text-slate-400 hover:text-slate-700">✕</button>
            </div>

            <form method="POST" action="{{ route('ppic.work-orders.schedule') }}" class="space-y-4">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Sales Order (RESERVED)</label>
                        <select name="sales_order_id" x-model="selectedSoId" @change="onSoChange()" required class="w-full rounded-xl border-slate-200 text-xs">
                            <option value="">Pilih SO RESERVED...</option>
                            <template x-for="so in orders" :key="so.id">
                                <option :value="so.id" x-text="`${so.so_number} — ${so.customer} (Rev-${so.rev})`"></option>
                            </template>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Item SO (Opsional)</label>
                        <select name="sales_order_item_id" x-model="selectedItemId" @change="onItemChange()" class="w-full rounded-xl border-slate-200 text-xs">
                            <option value="">Semua Item SO</option>
                            <template x-for="it in currentItems()" :key="it.id">
                                <option :value="it.id" x-text="`${it.sku} — Qty ${it.qty}`"></option>
                            </template>
                        </select>
                    </div>
                </div>

                {{-- Mode Split Paralel --}}
                <div class="rounded-xl border border-slate-200 p-3 space-y-2.5 bg-slate-50/60">
                    <div class="flex items-center justify-between">
                        <label class="inline-flex items-center gap-2 text-xs font-bold text-slate-800">
                            <input type="checkbox" x-model="splitEnabled" @change="toggleSplitDefault()" class="rounded border-slate-300 text-indigo-600">
                            <span>Split Qty ke Beberapa Line Paralel</span>
                        </label>
                        <button type="button" x-show="splitEnabled" @click="addSplit()" class="text-xs font-semibold text-indigo-600 hover:underline">+ Tambah Line</button>
                    </div>

                    <template x-if="splitEnabled">
                        <div class="space-y-2">
                            <template x-for="(sp, idx) in splits" :key="idx">
                                <div class="grid grid-cols-12 gap-2 items-center">
                                    <select :name="`splits[${idx}][work_center_id]`" x-model="sp.work_center_id" class="col-span-7 rounded-xl border-slate-200 text-xs bg-white">
                                        @foreach($workCenters as $wc)
                                            <option value="{{ $wc->id }}">{{ $wc->code }} — {{ $wc->name }}</option>
                                        @endforeach
                                    </select>
                                    <input type="number" step="0.0001" min="0.0001" :name="`splits[${idx}][qty]`" x-model="sp.qty" placeholder="Qty" class="col-span-4 rounded-xl border-slate-200 text-xs bg-white">
                                    <button type="button" @click="removeSplit(idx)" class="col-span-1 text-rose-500 hover:text-rose-700 text-xs font-bold">✕</button>
                                </div>
                            </template>
                            <p class="text-[11px] font-mono text-slate-600">
                                Total Split: <span x-text="splitSum().toFixed(2)"></span>
                                <template x-if="selectedItemQty() > 0">
                                    <span> / Target Item: <span x-text="selectedItemQty().toFixed(2)"></span></span>
                                </template>
                            </p>
                        </div>
                    </template>
                </div>

                {{-- Routing Tahapan --}}
                <div class="rounded-xl border border-slate-200 p-3 space-y-2.5">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-bold text-slate-800">Routing Operasi Berurutan (Opsional)</span>
                        <button type="button" @click="addOp()" class="text-xs font-semibold text-indigo-600 hover:underline">+ Tambah Step</button>
                    </div>
                    <template x-for="(op, idx) in operations" :key="idx">
                        <div class="grid grid-cols-12 gap-2 items-center">
                            <input type="text" :name="`operations[${idx}][operation_name]`" x-model="op.operation_name" placeholder="Cutting / Sewing / Assembly" class="col-span-4 rounded-xl border-slate-200 text-xs">
                            <select :name="`operations[${idx}][work_center_id]`" x-model="op.work_center_id" class="col-span-5 rounded-xl border-slate-200 text-xs">
                                @foreach($workCenters as $wc)
                                    <option value="{{ $wc->id }}">{{ $wc->code }} — {{ $wc->name }}</option>
                                @endforeach
                            </select>
                            <label class="col-span-2 inline-flex items-center gap-1 text-[10px] font-semibold text-slate-700">
                                <input type="checkbox" :name="`operations[${idx}][is_final]`" value="1" x-model="op.is_final" class="rounded border-slate-300 text-emerald-600">
                                <span>Final</span>
                            </label>
                            <button type="button" @click="removeOp(idx)" class="col-span-1 text-rose-500 text-xs font-bold">✕</button>
                        </div>
                    </template>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <input type="datetime-local" name="planned_start_at" class="rounded-xl border-slate-200 text-xs">
                    <input type="datetime-local" name="planned_end_at" class="rounded-xl border-slate-200 text-xs">
                </div>
                <input type="text" name="notes" placeholder="Catatan produksi..." class="w-full rounded-xl border-slate-200 text-xs">

                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="setModal(false)" class="px-3.5 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 text-white text-xs font-semibold hover:bg-indigo-500">Buat Jadwal WO</button>
                </div>
            </form>
        </div>
    </div>
</div>

@push('scripts')
<script>
function woWorkspace({ orders, defaultWcId }) {
    return {
        orders: orders || [],
        defaultWcId: defaultWcId || '',
        scheduleOpen: false,
        selectedSoId: '',
        selectedItemId: '',
        splitEnabled: false,
        splits: [],
        operations: [],
        setModal(val) {
            this.scheduleOpen = val;
            window.dispatchEvent(new CustomEvent('inv-modal-toggle', { detail: { open: val } }));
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
            const items = this.currentItems();
            this.selectedItemId = items.length === 1 ? String(items[0].id) : '';
            if (this.splitEnabled) this.toggleSplitDefault();
        },
        onItemChange() {
            if (this.splitEnabled) this.toggleSplitDefault();
        },
        toggleSplitDefault() {
            if (!this.splitEnabled) {
                this.splits = [];
                return;
            }
            const qty = this.selectedItemQty();
            const half = qty > 0 ? Number((qty / 2).toFixed(2)) : 0;
            this.splits = [
                { work_center_id: this.defaultWcId, qty: half || '' },
                { work_center_id: this.defaultWcId, qty: qty > 0 ? Number((qty - half).toFixed(2)) : '' },
            ];
        },
        addSplit() { this.splits.push({ work_center_id: this.defaultWcId, qty: '' }); },
        removeSplit(i) { this.splits.splice(i, 1); },
        splitSum() { return this.splits.reduce((acc, r) => acc + Number(r.qty || 0), 0); },
        addOp() {
            this.operations.push({
                operation_name: '',
                work_center_id: this.defaultWcId,
                is_final: this.operations.length === 0,
            });
        },
        removeOp(i) { this.operations.splice(i, 1); },
    };
}
</script>
@endpush
@endsection