<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Packing List {{ $packing->packing_number }} — PDF</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @page {
            size: A4 landscape;
            margin: 12mm;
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
                margin: 0 !important;
            }
        }
    </style>
</head>
<body class="bg-slate-100 text-slate-800 text-xs antialiased">
@php
    $rawStatus = strtoupper((string) ($packing->status ?? 'IN_PROGRESS'));
    $statusLabel = str_replace('_', ' ', $rawStatus);
    $fgpNumber = $packing->fgPutaway?->putaway_number ?? ($packing->fg_putaway_id ? 'FGP#' . $packing->fg_putaway_id : '-');
    $soNumber = $packing->salesOrder?->so_number ?? ($packing->sales_order_id ? 'SO#' . $packing->sales_order_id : '-');
    $woNumber = $packing->workOrder?->wo_number ?? ($packing->work_order_id ? 'WO#' . $packing->work_order_id : '-');
    $sealedAt = !empty($packing->sealed_at)
        ? \Carbon\Carbon::parse($packing->sealed_at)->format('Y-m-d H:i')
        : null;
    $packerName = $packing->packer?->name ?? '-';
    $sealerName = $packing->sealer?->name ?? '-';
    $statusStyle = match ($rawStatus) {
        'SEALED'      => ['text' => 'text-emerald-700', 'badge' => 'bg-emerald-50 text-emerald-700 border-emerald-200'],
        'IN_PROGRESS' => ['text' => 'text-amber-700',   'badge' => 'bg-amber-50 text-amber-700 border-amber-200'],
        'SHIPPED'     => ['text' => 'text-sky-700',     'badge' => 'bg-sky-50 text-sky-700 border-sky-200'],
        default       => ['text' => 'text-slate-700',   'badge' => 'bg-slate-100 text-slate-700 border-slate-200'],
    };
@endphp

    <div class="no-print max-w-6xl mx-auto pt-5 px-4 flex items-center justify-between gap-3">
        <a href="{{ route('warehouse.packing.index', ['tab' => 'history']) }}"
           class="px-4 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-300 text-slate-700 font-semibold">
            &larr; Kembali ke Packing Karton
        </a>
        <div class="flex items-center gap-2">
            <a href="{{ route('warehouse.packing.pdf', [$packing, 'mode' => 'labels']) }}"
               class="px-4 py-2 rounded-xl bg-sky-50 hover:bg-sky-100 border border-sky-300 text-sky-700 font-semibold">
                Cetak Label Karton
            </a>
            <button type="button" onclick="window.print()"
                    class="px-5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-semibold shadow-xs cursor-pointer">
                Cetak / Simpan PDF
            </button>
        </div>
    </div>

    <div class="print-sheet max-w-6xl mx-auto my-5 bg-white border border-slate-200 rounded-2xl shadow-sm p-7 space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-4 border-b border-slate-200 pb-4">
            <div>
                <p class="text-[11px] font-bold uppercase tracking-wider text-indigo-600">
                    IT Inventory Kawasan Berikat
                </p>
                <h1 class="text-xl font-extrabold text-slate-900 mt-0.5">PACKING LIST &amp; REKAP KARTON</h1>
                <p class="text-[11px] text-slate-500 mt-1">Rekap Pengemasan Barang Jadi Sebelum Pengiriman / Dokumen BC Keluar</p>
            </div>

            <div class="sm:text-right space-y-1">
                <p class="font-mono text-base font-extrabold text-slate-900">
                    {{ $packing->packing_number }}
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

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
            <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/80 grid grid-cols-2 gap-x-4 gap-y-1">
                <p class="col-span-2 text-[10px] font-bold uppercase tracking-wider text-slate-400">Referensi Putaway &amp; Pesanan</p>
                <p class="text-slate-600">FG Putaway: <strong class="font-mono text-slate-900">{{ $fgpNumber }}</strong></p>
                <p class="text-slate-600">Sales Order: <strong class="font-mono text-slate-900">{{ $soNumber }}</strong></p>
                <p class="text-slate-600">Work Order: <strong class="font-mono text-slate-900">{{ $woNumber }}</strong></p>
                <p class="text-slate-600">
                    Gudang:
                    <strong class="text-slate-900">{{ $packing->warehouse?->code ?? '-' }}</strong>
                    @if(!empty($packing->warehouse?->name))
                        <span class="text-slate-500">— {{ $packing->warehouse->name }}</span>
                    @endif
                </p>
            </div>

            <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/80 grid grid-cols-2 gap-x-4 gap-y-1">
                <p class="col-span-2 text-[10px] font-bold uppercase tracking-wider text-slate-400">Rincian Packing &amp; BC</p>
                <p class="text-slate-700">Dok. BC Ref: <strong class="font-mono">{{ $packing->bc_doc_type ?? '-' }}</strong></p>
                <p class="text-slate-700">Total Karton: <strong class="font-mono">{{ number_format((int) $packing->total_cartons) }} CTN</strong></p>
                <p class="text-slate-700">Total Qty: <strong class="font-mono text-emerald-700">{{ number_format((float) $packing->total_qty, 2) }} pcs</strong></p>
                <p class="text-slate-700">Status: <strong class="uppercase {{ $statusStyle['text'] }}">{{ $statusLabel }}</strong></p>
                <p class="col-span-2 text-slate-700">
                    Dibuat / Sealed: <strong>{{ $packerName }}</strong>
                    @if($sealedAt) <span class="text-slate-500">({{ $sealedAt }})</span> @endif
                </p>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-900 text-white text-[11px] uppercase">
                        <th class="py-2.5 px-3">No. Karton</th>
                        <th class="py-2.5 px-3">Barcode</th>
                        <th class="py-2.5 px-3">SKU / Item</th>
                        <th class="py-2.5 px-3">Rak</th>
                        <th class="py-2.5 px-3 text-right">Qty</th>
                        <th class="py-2.5 px-3 text-right">Net (kg)</th>
                        <th class="py-2.5 px-3 text-right">Gross (kg)</th>
                        <th class="py-2.5 px-3">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 border-b border-slate-200">
                    @forelse ($packing->cartons as $carton)
                        @foreach ($carton->items as $ci)
                            <tr>
                                <td class="py-2 px-3 font-mono font-semibold text-slate-900 whitespace-nowrap">{{ $carton->carton_no }}</td>
                                <td class="py-2 px-3 font-mono text-[11px] text-slate-600 whitespace-nowrap">{{ $carton->barcode ?? '-' }}</td>
                                <td class="py-2 px-3">
                                    <span class="font-mono font-semibold text-indigo-700">{{ $ci->item?->sku ?? '-' }}</span>
                                    <span class="text-slate-600">— {{ $ci->item?->name ?? '-' }}</span>
                                </td>
                                <td class="py-2 px-3 font-mono text-slate-600 whitespace-nowrap">{{ $carton->rack_location ?? '-' }}</td>
                                <td class="py-2 px-3 text-right font-mono font-bold text-emerald-700 whitespace-nowrap">{{ number_format((float) $ci->qty, 2) }}</td>
                                <td class="py-2 px-3 text-right font-mono text-slate-700 whitespace-nowrap">{{ number_format((float) $carton->net_weight, 3) }}</td>
                                <td class="py-2 px-3 text-right font-mono text-slate-700 whitespace-nowrap">{{ number_format((float) $carton->gross_weight, 3) }}</td>
                                <td class="py-2 px-3 text-[11px] font-bold uppercase text-slate-700 whitespace-nowrap">{{ $carton->status }}</td>
                            </tr>
                        @endforeach
                    @empty
                        <tr>
                            <td colspan="8" class="py-6 text-center text-slate-400">Tidak ada rincian karton.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-12 gap-6 pt-1 text-xs">
            <div class="sm:col-span-6 space-y-1">
                <p class="font-bold text-slate-700">Catatan Packing:</p>
                <p class="p-3 rounded-xl bg-slate-50 border border-slate-200 text-slate-600 min-h-[60px]">
                    {{ $packing->notes ?: '-' }}
                </p>
            </div>

            <div class="sm:col-span-6 grid grid-cols-2 gap-4 text-center pt-3">
                <div class="flex flex-col justify-between">
                    <p class="text-[11px] font-semibold text-slate-600">Dibuat / Packed By</p>
                    <div class="pt-10">
                        <p class="text-[11px] font-bold text-slate-800 border-t border-slate-300 pt-1">
                            {{ $packerName && $packerName !== '-' ? "( {$packerName} )" : '( ___________________ )' }}
                        </p>
                        @if($sealedAt)
                            <p class="text-[10px] text-slate-400 mt-0.5">{{ $sealedAt }}</p>
                        @endif
                    </div>
                </div>
                <div class="flex flex-col justify-between">
                    <p class="text-[11px] font-semibold text-slate-600">Sealed / Mengetahui</p>
                    <div class="pt-10">
                        <p class="text-[11px] font-bold text-slate-800 border-t border-slate-300 pt-1">
                            {{ $sealerName && $sealerName !== '-' ? "( {$sealerName} )" : '( ___________________ )' }}
                        </p>
                        <p class="text-[10px] text-slate-400 mt-0.5">Dicetak oleh: {{ $printedBy }}</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>