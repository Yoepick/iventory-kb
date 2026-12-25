<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quality Control {{ $inspection->inspection_number }} — PDF</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @page {
            size: A4 portrait;
            margin: 14mm;
        }
        @media print {
            .no-print {
                display: none !important;
            }
            body {
                background: #ffffff !important;
            }
            .print-sheet {
                box-shadow: none !important;
                border: none !important;
                padding: 0 !important;
                max-width: 100% !important;
            }
        }
    </style>
</head>
<body class="bg-slate-100 text-slate-800 text-xs antialiased">
@php
    $rawStatus = strtoupper((string) ($inspection->status ?? 'PENDING'));
    $statusLabel = str_replace('_', ' ', $rawStatus);
    $woNumber = $inspection->workOrder?->wo_number ?? ('WO#' . $inspection->work_order_id);
    $soNumber = $inspection->salesOrder?->so_number ?? ($inspection->sales_order_id ? 'SO#' . $inspection->sales_order_id : '-');
    $inspectedAt = !empty($inspection->inspected_at)
        ? \Carbon\Carbon::parse($inspection->inspected_at)->format('Y-m-d H:i')
        : null;
    $statusStyle = match ($rawStatus) {
        'PASSED'  => ['text' => 'text-emerald-700', 'badge' => 'bg-emerald-50 text-emerald-700 border-emerald-200'],
        'PARTIAL' => ['text' => 'text-sky-700',     'badge' => 'bg-sky-50 text-sky-700 border-sky-200'],
        'HOLD'    => ['text' => 'text-amber-700',   'badge' => 'bg-amber-50 text-amber-700 border-amber-200'],
        'REJECT'  => ['text' => 'text-rose-700',    'badge' => 'bg-rose-50 text-rose-700 border-rose-200'],
        default   => ['text' => 'text-slate-700',   'badge' => 'bg-slate-100 text-slate-700 border-slate-200'],
    };
@endphp

    <div class="no-print max-w-4xl mx-auto pt-5 px-4 flex items-center justify-between gap-3">
        <a href="{{ route('qc.inspections.index') }}"
           class="px-4 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-300 text-slate-700 font-semibold">
            &larr; Kembali ke Antrean QC
        </a>
        <button type="button" onclick="window.print()"
                class="px-5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-semibold shadow-xs cursor-pointer">
            Cetak / Simpan PDF
        </button>
    </div>

    <div class="print-sheet max-w-4xl mx-auto my-5 bg-white border border-slate-200 rounded-2xl shadow-sm p-8 space-y-6">
        <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-4 border-b border-slate-200 pb-5">
            <div>
                <p class="text-[11px] font-bold uppercase tracking-wider text-indigo-600">
                    IT Inventory Kawasan Berikat
                </p>
                <h1 class="text-xl font-extrabold text-slate-900 mt-0.5">BERITA ACARA QUALITY CONTROL (QC)</h1>
                <p class="text-[11px] text-slate-500 mt-1">Validasi Batch Produksi Sebelum Packing / FG Putaway</p>
            </div>

            <div class="sm:text-right space-y-1">
                <p class="font-mono text-base font-extrabold text-slate-900">
                    {{ $inspection->inspection_number }}
                </p>
                <div class="flex sm:justify-end">
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full border text-[11px] font-bold uppercase {{ $statusStyle['badge'] }}">
                        {{ $statusLabel }}
                    </span>
                </div>
                <p class="text-[11px] text-slate-500">
                    Dicetak: {{ now()->format('Y-m-d H:i') }}
                </p>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-6 text-xs">
            <div class="p-4 rounded-xl bg-slate-50 border border-slate-200/80 space-y-1">
                <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Referensi Produksi &amp; Line</p>
                <p class="font-bold text-slate-900 text-sm font-mono">{{ $woNumber }}</p>
                <p class="text-slate-600">Sales Order: <strong class="font-mono">{{ $soNumber }}</strong></p>
                <p class="text-slate-600">
                    Work Center:
                    <strong>{{ $inspection->workCenter?->code ?? ('WC-' . $inspection->work_center_id) }}</strong>
                    @if(!empty($inspection->workCenter?->name))
                        <span class="text-slate-500">— {{ $inspection->workCenter->name }}</span>
                    @endif
                </p>
            </div>

            <div class="p-4 rounded-xl bg-slate-50 border border-slate-200/80 space-y-1">
                <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Rincian Inspeksi QC</p>
                <p class="text-slate-700">
                    Standar QC:
                    <strong>
                        @if($inspection->parameter)
                            {{ $inspection->parameter->code }} · {{ $inspection->parameter->name }}
                        @else
                            -
                        @endif
                    </strong>
                </p>
                @if($inspection->parameter)
                    <p class="text-slate-700">
                        Stage / Toleransi:
                        <strong class="font-mono">{{ $inspection->parameter->stage }}</strong>
                        <span class="text-slate-500">({{ number_format((float) $inspection->parameter->tolerance_percent, 2) }}%)</span>
                    </p>
                @endif
                <p class="text-slate-700">Status Saat Ini: <strong class="uppercase {{ $statusStyle['text'] }}">{{ $statusLabel }}</strong></p>
                <p class="text-slate-700">Diperiksa Oleh: <strong>{{ $inspectorName }}</strong></p>
                <p class="text-slate-700">Tanggal Inspeksi: <strong>{{ $inspectedAt ?: '-' }}</strong></p>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-900 text-white text-[11px] uppercase">
                        <th class="py-2.5 px-3">Keterangan Kuantitas</th>
                        <th class="py-2.5 px-3 text-right">WIP Good</th>
                        <th class="py-2.5 px-3 text-right">Diperiksa</th>
                        <th class="py-2.5 px-3 text-right">Pass</th>
                        <th class="py-2.5 px-3 text-right">Reject</th>
                        <th class="py-2.5 px-3 text-right">Hold</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 border-b border-slate-200">
                    <tr>
                        <td class="py-3 px-3 font-semibold text-slate-800">
                            Jumlah Batch (pcs)
                        </td>
                        <td class="py-3 px-3 text-right font-mono font-semibold text-slate-900">
                            {{ number_format((int) $inspection->qty_from_wip) }}
                        </td>
                        <td class="py-3 px-3 text-right font-mono font-semibold text-slate-700">
                            {{ number_format((int) $inspection->qty_inspected) }}
                        </td>
                        <td class="py-3 px-3 text-right font-mono font-bold text-emerald-700">
                            {{ number_format((int) $inspection->qty_pass) }}
                        </td>
                        <td class="py-3 px-3 text-right font-mono font-bold text-rose-700">
                            {{ number_format((int) $inspection->qty_reject) }}
                        </td>
                        <td class="py-3 px-3 text-right font-mono font-bold text-amber-700">
                            {{ number_format((int) $inspection->qty_hold) }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-6 pt-2 text-xs">
            <div class="space-y-3">
                <div class="space-y-1">
                    <p class="font-bold text-slate-700">Alasan Defect:</p>
                    <p class="p-3 rounded-xl bg-slate-50 border border-slate-200 text-slate-600 min-h-[44px]">
                        {{ $inspection->defect_reason ?: '-' }}
                    </p>
                </div>
                <div class="space-y-1">
                    <p class="font-bold text-slate-700">Catatan Inspeksi:</p>
                    <p class="p-3 rounded-xl bg-slate-50 border border-slate-200 text-slate-600 min-h-[60px]">
                        {{ $inspection->notes ?: '-' }}
                    </p>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-4 text-center pt-4">
                <div class="flex flex-col justify-between">
                    <p class="text-[11px] font-semibold text-slate-600">Diperiksa Oleh (QC)</p>
                    <div class="pt-12">
                        <p class="text-[11px] font-bold text-slate-800 border-t border-slate-300 pt-1">
                            {{ $inspectorName && $inspectorName !== '-' ? "( {$inspectorName} )" : '( ___________________ )' }}
                        </p>
                        @if($inspectedAt)
                            <p class="text-[10px] text-slate-400 mt-0.5">{{ $inspectedAt }}</p>
                        @endif
                    </div>
                </div>
                <div class="flex flex-col justify-between">
                    <p class="text-[11px] font-semibold text-slate-600">Mengetahui (Gudang / PPIC)</p>
                    <div class="pt-12">
                        <p class="text-[11px] font-bold text-slate-800 border-t border-slate-300 pt-1">
                            ( ___________________ )
                        </p>
                        <p class="text-[10px] text-slate-400 mt-0.5">Dicetak oleh: {{ $printedBy }}</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>