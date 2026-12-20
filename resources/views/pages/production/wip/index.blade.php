@extends('layouts.app')

@section('title', 'WIP per Line')
@section('page_title', 'WIP per Line (Admin Produksi)')
@section('page_subtitle', 'Workspace harian per Work Center / Line · Shift · Scrap · Monitoring Material')

@section('content')
@php
    $formLines = isset($recordableLines) ? $recordableLines : $lines;
    $defaultWcId = $selectedLineId ?: (int) ($formLines->first()?->id ?? ($selectedWo->work_center_id ?? 0));
@endphp
<div class="space-y-5" x-data="{ submittingWip: false }">
    @if (is_array($allowedWcIds) && count($allowedWcIds) === 0)
        <div class="rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-900">
            Role Anda belum memiliki mapping di <code>role_work_centers</code>. Hubungi <strong>SUPER_ADMIN</strong> untuk menugaskan line produksi.
        </div>
    @endif

    {{-- Line Switcher & Filter --}}
    <div class="rounded-2xl bg-white border border-slate-200/90 p-4 shadow-sm space-y-3">
        <div class="flex flex-wrap items-center gap-2">
            @foreach($lines as $line)
                @php $active = (int) $selectedLineId === (int) $line->id; @endphp
                <a
                    href="{{ route('production.wip.index', array_merge(request()->except(['line_id', 'wo_id', 'page']), ['line_id' => $line->id])) }}"
                    class="px-3.5 py-2 rounded-xl text-xs font-bold transition {{ $active ? 'bg-slate-950 text-white shadow-sm' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' }}"
                >
                    {{ $line->code }} — {{ $line->name }}
                </a>
            @endforeach
        </div>

        <form method="GET" class="flex flex-wrap items-center gap-2 text-xs">
            <input type="hidden" name="line_id" value="{{ $selectedLineId }}">
            <select name="shift" class="rounded-xl border border-slate-300 bg-white px-3 py-2 font-semibold text-slate-700">
                <option value="ALL" @selected($shiftFilter === 'ALL')>Semua Shift</option>
                <option value="SHIFT_1" @selected($shiftFilter === 'SHIFT_1')>Shift 1</option>
                <option value="SHIFT_2" @selected($shiftFilter === 'SHIFT_2')>Shift 2</option>
                <option value="SHIFT_3" @selected($shiftFilter === 'SHIFT_3')>Shift 3</option>
            </select>
            <input type="text" name="q" value="{{ $search }}" placeholder="Cari WO / SO / SKU..." class="rounded-xl border border-slate-300 px-3 py-2 w-56">
            <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 text-white font-semibold hover:bg-indigo-500">Terapkan</button>
        </form>
    </div>

    {{-- KPI Line Hari Ini --}}
    <div class="grid grid-cols-3 gap-3">
        <div class="rounded-2xl bg-white border p-4 shadow-sm">
            <p class="text-[10px] font-bold uppercase text-slate-400">Good Hari Ini</p>
            <p class="text-2xl font-extrabold text-emerald-600 mt-1">{{ number_format((float) ($todayStats->good_sum ?? 0), 2) }}</p>
        </div>
        <div class="rounded-2xl bg-white border p-4 shadow-sm">
            <p class="text-[10px] font-bold uppercase text-slate-400">Scrap Hari Ini</p>
            <p class="text-2xl font-extrabold text-rose-600 mt-1">{{ number_format((float) ($todayStats->scrap_sum ?? 0), 2) }}</p>
        </div>
        <div class="rounded-2xl bg-white border p-4 shadow-sm">
            <p class="text-[10px] font-bold uppercase text-slate-400">Input Log Hari Ini</p>
            <p class="text-2xl font-extrabold text-slate-900 mt-1">{{ (int) ($todayStats->logs_count ?? 0) }}</p>
        </div>
    </div>

    @if ($errors->any())
        <div class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs text-rose-700">
            {{ $errors->first() }}
        </div>
    @endif

    <div class="grid grid-cols-1 xl:grid-cols-12 gap-5">
        {{-- Antrean WO Line --}}
        <div class="xl:col-span-6 rounded-2xl bg-white border shadow-sm overflow-hidden">
            <div class="px-4 py-3 border-b flex items-center justify-between">
                <h2 class="text-sm font-bold text-slate-800">WO Aktif di Line Ini</h2>
                <span class="text-xs text-slate-400">{{ $workOrders->total() }} WO</span>
            </div>
            <div class="divide-y divide-slate-100">
                @forelse($workOrders as $wo)
                    @php
                        $pct = $wo->qty_planned > 0 ? min(100, round(($wo->qty_completed / $wo->qty_planned) * 100)) : 0;
                        $isSel = $selectedWo && (int) $selectedWo->id === (int) $wo->id;
                    @endphp
                    <a
                        href="{{ route('production.wip.index', array_merge(request()->except('page'), ['line_id' => $selectedLineId, 'wo_id' => $wo->id])) }}"
                        class="block px-4 py-3.5 transition {{ $isSel ? 'bg-indigo-50/70 border-l-4 border-indigo-600' : 'hover:bg-slate-50' }}"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-mono font-bold text-slate-900">{{ $wo->wo_number }}</span>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $wo->status === 'IN_PROGRESS' ? 'bg-amber-100 text-amber-700' : 'bg-indigo-100 text-indigo-700' }}">{{ $wo->status }}</span>
                        </div>
                        <p class="text-xs text-slate-600 mt-1 truncate">{{ $wo->item_sku }} — {{ $wo->item_name }}</p>
                        <div class="mt-2 flex items-center gap-3">
                            <div class="flex-1 h-2 rounded-full bg-slate-100 overflow-hidden">
                                <div class="h-full bg-gradient-to-r from-indigo-500 to-emerald-400" style="width: {{ $pct }}%"></div>
                            </div>
                            <span class="text-[11px] font-mono text-slate-600">{{ number_format((float) $wo->qty_completed, 2) }} / {{ number_format((float) $wo->qty_planned, 2) }}</span>
                        </div>
                    </a>
                @empty
                    <div class="p-8 text-center text-xs text-slate-400">Tidak ada WO aktif pada line ini.</div>
                @endforelse
            </div>
            <div class="px-4 py-3 border-t">{{ $workOrders->links() }}</div>
        </div>

        {{-- Form WIP & Log Line --}}
        <div class="xl:col-span-6 space-y-5">
            @if ($selectedWo)
                @php
                    $remQty = max(0, (float) $selectedWo->qty_planned - (float) $selectedWo->qty_completed);
                    $consumedCnt = (int) $reservations->where('status', 'CONSUMED')->count();
                    $reservedSum = (float) $reservations->where('status', 'RESERVED')->sum('qty_reserved');
                @endphp
                <div
                    class="rounded-2xl bg-white border shadow-sm p-4 space-y-3"
                    x-data="{
                        opId: '',
                        wcId: '{{ $defaultWcId }}',
                        onOpChange(e) {
                            const wc = e.target.selectedOptions?.[0]?.dataset?.wc;
                            if (wc) this.wcId = wc;
                        }
                    }"
                >
                    <div class="flex items-center justify-between">
                        <div>
                            <h3 class="text-sm font-bold text-slate-800">Input WIP — {{ $selectedWo->wo_number }}</h3>
                            <p class="text-[11px] text-slate-500">Sisa WO: <strong>{{ number_format($remQty, 2) }}</strong></p>
                        </div>
                        <div class="text-right text-[11px] font-mono">
                            <p class="text-slate-700">Consumed: <strong>{{ $consumedCnt }}</strong></p>
                            <p class="text-amber-700">Reserved: <strong>{{ number_format($reservedSum, 2) }}</strong></p>
                        </div>
                    </div>

                    @if ($canRecord && $formLines->isNotEmpty())
                        <form
                            method="POST"
                            action="{{ route('production.wip.store', $selectedWo->id) }}"
                            @submit="submittingWip = true"
                            class="space-y-2.5 text-xs"
                        >
                            @csrf
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                                <select name="operation_id" x-model="opId" @change="onOpChange($event)" class="rounded-xl border border-slate-300 px-3 py-2 bg-white">
                                    <option value="">Auto / Operasi...</option>
                                    @foreach($operations as $op)
                                        <option value="{{ $op->id }}" data-wc="{{ $op->work_center_id }}">#{{ $op->seq_no }} {{ $op->operation_name }}</option>
                                    @endforeach
                                </select>
                                <select name="work_center_id" x-model="wcId" required class="rounded-xl border border-slate-300 px-3 py-2 bg-white">
                                    @foreach($formLines as $line)
                                        <option value="{{ $line->id }}">{{ $line->code }} — {{ $line->name }}</option>
                                    @endforeach
                                </select>
                                <select name="shift" class="rounded-xl border border-slate-300 px-3 py-2 bg-white">
                                    <option value="SHIFT_1" @selected(old('shift') === 'SHIFT_1')>Shift 1</option>
                                    <option value="SHIFT_2" @selected(old('shift') === 'SHIFT_2')>Shift 2</option>
                                    <option value="SHIFT_3" @selected(old('shift') === 'SHIFT_3')>Shift 3</option>
                                </select>
                            </div>
                            <div class="grid grid-cols-3 gap-2">
                                <input type="number" step="0.0001" min="0" name="qty_in" value="{{ old('qty_in') }}" placeholder="Qty In" required class="rounded-xl border border-slate-300 px-3 py-2">
                                <input type="number" step="0.0001" min="0" name="qty_good" value="{{ old('qty_good') }}" placeholder="Qty Good" required class="rounded-xl border border-slate-300 px-3 py-2">
                                <input type="number" step="0.0001" min="0" name="qty_scrap" value="{{ old('qty_scrap') }}" placeholder="Scrap" class="rounded-xl border border-slate-300 px-3 py-2">
                            </div>
                            <div class="flex gap-2">
                                <input type="text" name="notes" value="{{ old('notes') }}" placeholder="Catatan lini / shift..." class="flex-1 rounded-xl border border-slate-300 px-3 py-2">
                                <button
                                    type="submit"
                                    :disabled="submittingWip"
                                    class="px-4 py-2 rounded-xl bg-slate-950 text-white font-semibold hover:bg-slate-800 disabled:opacity-60"
                                >
                                    <span x-text="submittingWip ? 'Menyimpan...' : 'Simpan WIP'"></span>
                                </button>
                            </div>
                        </form>
                    @else
                        <div class="rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-xs text-slate-600">
                            Mode <strong>Read-Only</strong> untuk line ini. Aktifkan centang <strong>Input WIP</strong> di Hak Akses Role → Lini / WIP jika perlu mencatat log.
                        </div>
                    @endif

                    <div class="divide-y divide-slate-100 max-h-60 overflow-y-auto text-xs pt-2">
                        @forelse($wipLogs as $log)
                            <div class="py-2 flex items-start justify-between gap-2">
                                <div>
                                    <p class="font-semibold text-slate-800">
                                        {{ $log->operation_name ? ('#' . $log->seq_no . ' ' . $log->operation_name . ' · ') : '' }}{{ $log->wc_code }}
                                        @if(!empty($log->shift))
                                            <span class="ml-1 px-1.5 py-0.5 rounded bg-slate-100 text-[10px] font-mono">{{ $log->shift }}</span>
                                        @endif
                                    </p>
                                    <p class="text-[11px] font-mono text-slate-600">
                                        In: {{ number_format((float) $log->qty_in, 2) }} | Good: <span class="text-emerald-600">{{ number_format((float) $log->qty_good, 2) }}</span> | Scrap: <span class="text-rose-600">{{ number_format((float) $log->qty_scrap, 2) }}</span>
                                    </p>
                                    @if(!empty($log->notes))
                                        <p class="text-[10px] text-slate-400">{{ $log->notes }}</p>
                                    @endif
                                </div>
                                <span class="text-[10px] font-mono text-slate-400">{{ substr((string) $log->recorded_at, 11, 5) }}</span>
                            </div>
                        @empty
                            <p class="py-3 text-center text-slate-400">Belum ada log WIP di line ini.</p>
                        @endforelse
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>

@if (session('toast'))
@push('scripts')
<script>
    window.addEventListener('DOMContentLoaded', () => {
        window.dispatchEvent(new CustomEvent('inv-alerts-refresh'));
    });
</script>
@endpush
@endif
@endsection

