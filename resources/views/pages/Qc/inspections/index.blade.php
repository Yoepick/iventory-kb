@extends('layouts.app')

@section('title', 'Quality Control (QC)')
@section('page_title', 'Quality Control (QC)')
@section('page_subtitle', 'Validasi batch setelah WIP COMPLETED & acuan standar QC sebelum Packing / FG Putaway')

@section('content')
<div class="space-y-5" x-data="qcInspectionBoard()">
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

    {{-- Header & Filter --}}
    <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm flex flex-col md:flex-row md:items-center md:justify-between gap-3">
        <div class="flex flex-wrap items-center gap-1.5">
            @foreach (['ALL' => 'Semua', 'PENDING' => 'Pending', 'HOLD' => 'Hold', 'PARTIAL' => 'Partial', 'PASSED' => 'Passed', 'REJECT' => 'Reject'] as $k => $label)
                <a
                    href="{{ route('qc.inspections.index', ['status' => $k, 'q' => $search]) }}"
                    class="px-3 py-1.5 rounded-xl text-xs font-semibold transition {{ $status === $k ? 'bg-indigo-600 text-white shadow-sm' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' }}"
                >{{ $label }}</a>
            @endforeach
        </div>

        <form method="GET" action="{{ route('qc.inspections.index') }}" class="flex items-center gap-2">
            <input type="hidden" name="status" value="{{ $status }}">
            <input
                type="text"
                name="q"
                value="{{ $search }}"
                placeholder="Cari No. QC / WO..."
                class="w-56 rounded-xl border border-slate-300 px-3 py-2 text-xs focus:border-indigo-500 focus:outline-none"
            >
            <button type="submit" class="px-4 py-2 rounded-xl bg-slate-900 text-white text-xs font-semibold hover:bg-slate-800 transition">
                Cari
            </button>
        </form>
    </div>

    {{-- KPI Summary --}}
    <div class="grid grid-cols-2 md:grid-cols-5 gap-3">
        @php
            $cards = [
                ['key' => 'PENDING', 'label' => 'Menunggu QC', 'count' => $summary['pending'], 'accent' => 'text-amber-700 bg-amber-50 border-amber-200'],
                ['key' => 'HOLD',    'label' => 'Hold / Cek',   'count' => $summary['hold'],    'accent' => 'text-orange-700 bg-orange-50 border-orange-200'],
                ['key' => 'PARTIAL', 'label' => 'Partial',      'count' => $summary['partial'], 'accent' => 'text-sky-700 bg-sky-50 border-sky-200'],
                ['key' => 'PASSED',  'label' => 'Passed',       'count' => $summary['passed'],  'accent' => 'text-emerald-700 bg-emerald-50 border-emerald-200'],
                ['key' => 'REJECT',  'label' => 'Reject',       'count' => $summary['reject'],  'accent' => 'text-rose-700 bg-rose-50 border-rose-200'],
            ];
        @endphp
        @foreach ($cards as $c)
            <a
                href="{{ route('qc.inspections.index', ['status' => $c['key'], 'q' => $search]) }}"
                class="rounded-2xl border p-4 transition {{ $status === $c['key'] ? 'border-indigo-500 ring-2 ring-indigo-500/20 bg-indigo-50/40' : 'border-slate-200 bg-white hover:border-slate-300' }}"
            >
                <div class="text-xs font-medium text-slate-500">{{ $c['label'] }}</div>
                <div class="mt-1 flex items-baseline justify-between">
                    <span class="text-2xl font-bold text-slate-900">{{ number_format($c['count']) }}</span>
                    <span class="px-2 py-0.5 rounded-full border text-[10px] font-semibold {{ $c['accent'] }}">{{ $c['key'] }}</span>
                </div>
            </a>
        @endforeach
    </div>

    {{-- Tabel Antrean QC --}}
    <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-sm">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-xs">
                <thead class="bg-slate-50 text-slate-600 uppercase text-[11px]">
                    <tr>
                        <th class="px-4 py-3 text-left">No. QC / WO</th>
                        <th class="px-4 py-3 text-left">Line / Standar QC</th>
                        <th class="px-4 py-3 text-right">WIP Good</th>
                        <th class="px-4 py-3 text-right">Pass</th>
                        <th class="px-4 py-3 text-right">Reject</th>
                        <th class="px-4 py-3 text-right">Hold</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($inspections as $row)
                        @php
                            $badge = match ($row->status) {
                                'PASSED'  => 'bg-emerald-100 text-emerald-800',
                                'PARTIAL' => 'bg-sky-100 text-sky-800',
                                'HOLD'    => 'bg-amber-100 text-amber-800',
                                'REJECT'  => 'bg-rose-100 text-rose-800',
                                default   => 'bg-slate-100 text-slate-800',
                            };
                            $highlighted = (string) request('highlight') === (string) $row->id;
                            $woNumber = $row->workOrder?->wo_number ?? ('WO#' . $row->work_order_id);
                            $itemId = $row->workOrder?->item_id ?? null;
                        @endphp
                        <tr class="{{ $highlighted ? 'bg-indigo-50/70' : 'hover:bg-slate-50/70' }}">
                            <td class="px-4 py-3">
                                <div class="font-semibold text-slate-900 font-mono">{{ $row->inspection_number }}</div>
                                <div class="text-[11px] text-slate-500">{{ $woNumber }}</div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-medium text-slate-700">{{ $row->workCenter?->code ?? ('WC-' . $row->work_center_id) }}</div>
                                <div class="text-[11px] text-slate-400">
                                    {{ $row->parameter?->code ? ($row->parameter->code . ' · ' . $row->parameter->name) : 'Belum pilih standar QC' }}
                                </div>
                            </td>
                            <td class="px-4 py-3 text-right font-semibold text-slate-900">{{ number_format($row->qty_from_wip) }}</td>
                            <td class="px-4 py-3 text-right font-semibold text-emerald-700">{{ number_format($row->qty_pass) }}</td>
                            <td class="px-4 py-3 text-right font-semibold text-rose-700">{{ number_format($row->qty_reject) }}</td>
                            <td class="px-4 py-3 text-right font-semibold text-amber-700">{{ number_format($row->qty_hold) }}</td>
                            <td class="px-4 py-3">
                                <span class="px-2.5 py-1 rounded-full text-[11px] font-semibold {{ $badge }}">{{ $row->status }}</span>
                            </td>
                            <td class="px-4 py-3 text-right">
                                @if ($canInspect)
                                    <button
                                        type="button"
                                        @click="openModal({
                                            id: {{ $row->id }},
                                            number: @js($row->inspection_number),
                                            wo: @js($woNumber),
                                            itemId: {{ $itemId ? (int) $itemId : 'null' }},
                                            wip: {{ (int) $row->qty_from_wip }},
                                            pass: {{ (int) $row->qty_pass }},
                                            reject: {{ (int) $row->qty_reject }},
                                            hold: {{ (int) $row->qty_hold }},
                                            parameterId: {{ $row->qc_parameter_id ? (int) $row->qc_parameter_id : 'null' }},
                                            reason: @js($row->defect_reason ?? ''),
                                            notes: @js($row->notes ?? ''),
                                            action: @js(route('qc.inspections.inspect', $row))
                                        })"
                                        class="px-3 py-1.5 rounded-lg bg-indigo-600 text-white font-semibold hover:bg-indigo-500 transition"
                                    >
                                        Inspeksi
                                    </button>
                                @else
                                    <span class="text-slate-400">Read-only</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-4 py-8 text-center text-slate-500">
                                Belum ada antrean QC untuk filter ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-4 py-3 border-t border-slate-100">
            {{ $inspections->links() }}
        </div>
    </div>

    {{-- Modal Inspeksi + Standar QC --}}
    <template x-teleport="body">
        <div
            x-cloak
            x-show="modalOpen"
            @keydown.escape.window="closeModal()"
            class="inv-modal-backdrop flex items-center justify-center p-4"
        >
            <div @click.outside="closeModal()" class="bg-white rounded-2xl max-w-xl w-full overflow-hidden shadow-2xl text-xs">
                <div class="px-5 py-4 bg-slate-950 text-white flex items-start justify-between gap-3">
                    <div>
                        <h2 class="text-sm font-bold" x-text="'Inspeksi ' + active.number"></h2>
                        <p class="text-[11px] text-slate-400" x-text="active.wo + ' • Target WIP: ' + active.wip"></p>
                    </div>
                    <button type="button" @click="closeModal()" class="text-slate-400 hover:text-white">✕</button>
                </div>

                <form :action="active.action" method="POST" class="p-5 space-y-4">
                    @csrf

                    {{-- Standar QC & Toleransi --}}
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Standar QC (Opsional)</label>
                            <select name="qc_parameter_id" x-model="form.qc_parameter_id" class="w-full rounded-xl border border-slate-300 px-3 py-2 bg-white">
                                <option value="">-- Pilih Standar QC --</option>
                                <template x-for="p in parameters" :key="p.id">
                                    <option :value="String(p.id)" x-text="p.code + ' · ' + p.name + ' (' + p.stage + ')'"></option>
                                </template>
                            </select>
                        </div>
                        <div class="rounded-xl bg-slate-50 border border-slate-200 px-3 py-2">
                            <div class="flex items-center justify-between">
                                <span class="text-slate-500">Batas Toleransi</span>
                                <span class="font-bold text-slate-900" x-text="activeParameter() ? (Number(activeParameter().tolerance_percent).toFixed(2) + '%') : '-'"></span>
                            </div>
                            <div class="mt-1 flex items-center justify-between text-[11px]">
                                <span class="text-slate-500">Aktual Reject+Hold</span>
                                <span :class="isOverTolerance() ? 'text-rose-600 font-bold' : 'text-slate-700 font-semibold'" x-text="defectRatePercent().toFixed(2) + '%'"></span>
                            </div>
                        </div>
                    </div>

                    <template x-if="activeParameter()">
                        <div class="grid grid-cols-3 gap-2 text-[11px]">
                            <div class="rounded-xl bg-emerald-50 border border-emerald-200 p-2.5 text-emerald-900">
                                <p class="font-bold uppercase">Pass</p>
                                <p class="mt-0.5" x-text="activeParameter().pass_criteria"></p>
                            </div>
                            <div class="rounded-xl bg-amber-50 border border-amber-200 p-2.5 text-amber-900">
                                <p class="font-bold uppercase">Reject</p>
                                <p class="mt-0.5" x-text="activeParameter().reject_criteria"></p>
                            </div>
                            <div class="rounded-xl bg-rose-50 border border-rose-200 p-2.5 text-rose-900">
                                <p class="font-bold uppercase">Scrap</p>
                                <p class="mt-0.5" x-text="activeParameter().scrap_criteria"></p>
                            </div>
                        </div>
                    </template>

                    <div
                        x-show="isOverTolerance()"
                        class="rounded-xl border border-amber-300 bg-amber-50 px-3 py-2 text-[11px] text-amber-900 font-medium"
                    >
                        Peringatan: rasio Reject + Hold melewati toleransi standar QC. Tetap bisa disimpan sesuai disposisi aktual.
                    </div>

                    {{-- Input Qty --}}
                    <div class="grid grid-cols-3 gap-3">
                        <div>
                            <label class="block font-semibold text-emerald-700 mb-1">Qty Pass</label>
                            <input type="number" name="qty_pass" min="0" x-model.number="form.pass" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                        </div>
                        <div>
                            <label class="block font-semibold text-rose-700 mb-1">Qty Reject</label>
                            <input type="number" name="qty_reject" min="0" x-model.number="form.reject" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                        </div>
                        <div>
                            <label class="block font-semibold text-amber-700 mb-1">Qty Hold</label>
                            <input type="number" name="qty_hold" min="0" x-model.number="form.hold" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                        </div>
                    </div>

                    {{-- Kalkulasi & Prediksi Status --}}
                    <div class="rounded-xl bg-slate-50 border border-slate-200 p-3 space-y-2">
                        <div class="flex items-center justify-between">
                            <span class="text-slate-600">Total Diperiksa / WIP</span>
                            <span class="font-bold" :class="totalChecked() > active.wip ? 'text-rose-600' : 'text-slate-900'" x-text="totalChecked() + ' / ' + active.wip"></span>
                        </div>
                        <div class="w-full h-2 rounded-full bg-slate-200 overflow-hidden">
                            <div
                                class="h-full transition-all"
                                :class="totalChecked() > active.wip ? 'bg-rose-500' : 'bg-indigo-600'"
                                :style="'width:' + Math.min(100, (totalChecked() / Math.max(1, active.wip)) * 100) + '%'"
                            ></div>
                        </div>
                        <div class="text-[11px] font-semibold text-indigo-700" x-text="'Prediksi Status: ' + predictedStatus()"></div>
                    </div>

                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Alasan Defect (opsional)</label>
                        <input type="text" name="defect_reason" x-model="form.reason" placeholder="Contoh: Lem kurang, noda upper, jahitan miring" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>

                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Catatan</label>
                        <textarea name="notes" rows="2" x-model="form.notes" class="w-full rounded-xl border border-slate-300 px-3 py-2"></textarea>
                    </div>

                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="closeModal()" class="px-4 py-2 rounded-xl border border-slate-300 font-medium text-slate-700">Batal</button>
                        <button
                            type="submit"
                            :disabled="totalChecked() > active.wip || totalChecked() === 0"
                            class="px-4 py-2 rounded-xl bg-indigo-600 text-white font-semibold hover:bg-indigo-500 disabled:opacity-40"
                        >
                            Simpan Hasil QC
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </template>
</div>

<script>
function qcInspectionBoard() {
    return {
        modalOpen: false,
        parameters: @js($qcParameters),
        active: { id: null, number: '', wo: '', itemId: null, wip: 0, action: '' },
        form: { qc_parameter_id: '', pass: 0, reject: 0, hold: 0, reason: '', notes: '' },
        openModal(item) {
            this.active = item;
            let matchedParamId = item.parameterId ? String(item.parameterId) : '';
            if (!matchedParamId && item.itemId) {
                const byItem = this.parameters.find((p) => Number(p.item_id) === Number(item.itemId));
                if (byItem) matchedParamId = String(byItem.id);
            }
            this.form = {
                qc_parameter_id: matchedParamId,
                pass: item.pass || item.wip,
                reject: item.reject || 0,
                hold: item.hold || 0,
                reason: item.reason || '',
                notes: item.notes || ''
            };
            this.modalOpen = true;
            window.dispatchEvent(new CustomEvent('inv-modal-toggle', { detail: { open: true } }));
        },
        closeModal() {
            this.modalOpen = false;
            window.dispatchEvent(new CustomEvent('inv-modal-toggle', { detail: { open: false } }));
        },
        activeParameter() {
            const id = Number(this.form.qc_parameter_id || 0);
            if (!id) return null;
            return this.parameters.find((p) => Number(p.id) === id) || null;
        },
        defectRatePercent() {
            const wip = Math.max(1, Number(this.active.wip || 0));
            const defect = (Number(this.form.reject) || 0) + (Number(this.form.hold) || 0);
            return (defect / wip) * 100;
        },
        isOverTolerance() {
            const p = this.activeParameter();
            if (!p) return false;
            return this.defectRatePercent() > Number(p.tolerance_percent || 0);
        },
        totalChecked() {
            return (Number(this.form.pass) || 0) + (Number(this.form.reject) || 0) + (Number(this.form.hold) || 0);
        },
        predictedStatus() {
            const p = Number(this.form.pass) || 0;
            const r = Number(this.form.reject) || 0;
            const h = Number(this.form.hold) || 0;
            if (p + r + h === 0) return 'PENDING';
            if (p === this.active.wip && r === 0 && h === 0) return 'PASSED';
            if (p === 0 && h > 0 && r === 0) return 'HOLD';
            if (p === 0 && r > 0 && h === 0) return 'REJECT';
            return 'PARTIAL';
        }
    };
}
</script>
@endsection