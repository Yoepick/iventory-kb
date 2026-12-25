<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FG Putaway {{ $putaway->putaway_number }} — PDF</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @page { size: A4 portrait; margin: 14mm; }
        @media print {
            .no-print { display: none !important; }
            body { background: #ffffff !important; }
            .print-sheet { box-shadow: none !important; border: none !important; padding: 0 !important; max-width: 100% !important; }
        }
    </style>
</head>
<body class="bg-slate-100 text-slate-800 text-xs antialiased">
    <div class="no-print max-w-4xl mx-auto pt-5 px-4 flex items-center justify-between gap-3">
        <a href="{{ route('warehouse.fg-putaway.index', ['tab' => 'history']) }}"
           class="px-4 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-300 text-slate-700 font-semibold">
            &larr; Kembali ke FG Putaway
        </a>
        <button type="button" onclick="window.print()"
                class="px-5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-semibold shadow-xs cursor-pointer">
            Cetak / Simpan PDF
        </button>
    </div>

    <div class="print-sheet max-w-4xl mx-auto my-5 bg-white border border-slate-200 rounded-2xl shadow-sm p-8 space-y-6">
        <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-4 border-b border-slate-200 pb-5">
            <div>
                <p class="text-[11px] font-bold uppercase tracking-wider text-indigo-600">IT Inventory Kawasan Berikat</p>
                <h1 class="text-xl font-extrabold text-slate-900 mt-0.5">BUKTI PENERIMAAN BARANG JADI (FG PUTAWAY)</h1>
                <p class="text-[11px] text-slate-500 mt-1">Mutasi Masuk Stok Gudang Finished Goods dari Hasil QC</p>
            </div>
            <div class="sm:text-right space-y-1">
                <p class="font-mono text-base font-extrabold text-slate-900">{{ $putaway->putaway_number }}</p>
                <p class="text-[11px] text-emerald-700 font-bold uppercase">Status: {{ $putaway->status }}</p>
                <p class="text-[11px] text-slate-500">Dicetak: {{ now()->format('Y-m-d H:i') }}</p>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-6 text-xs">
            <div class="p-4 rounded-xl bg-slate-50 border border-slate-200/80 space-y-1">
                <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Referensi Produksi &amp; QC</p>
                <p class="font-bold text-slate-900 font-mono">QC: {{ $putaway->qcInspection?->inspection_number ?? '-' }}</p>
                <p class="text-slate-600">Work Order: <strong class="font-mono">{{ $putaway->workOrder?->wo_number ?? '-' }}</strong></p>
                <p class="text-slate-600">Sales Order: <strong class="font-mono">{{ $putaway->salesOrder?->so_number ?? '-' }}</strong></p>
            </div>
            <div class="p-4 rounded-xl bg-slate-50 border border-slate-200/80 space-y-1">
                <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Tujuan Gudang FG</p>
                <p class="font-bold text-slate-900">{{ $putaway->warehouse?->code }} — {{ $putaway->warehouse?->name }}</p>
                <p class="text-slate-600">Dokumen BC: <strong class="font-mono">{{ $putaway->bc_doc_type }}</strong></p>
                <p class="text-slate-600">Lokasi Rak: <strong>{{ $putaway->rack_location ?: '-' }}</strong></p>
                <p class="text-slate-600">Waktu Putaway: <strong>{{ $putaway->putaway_at?->format('Y-m-d H:i') ?? '-' }}</strong></p>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-900 text-white text-[11px] uppercase">
                        <th class="py-2.5 px-3">Kode / SKU</th>
                        <th class="py-2.5 px-3">Nama Barang Jadi</th>
                        <th class="py-2.5 px-3 text-right">Qty Masuk FG</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 border-b border-slate-200">
                    <tr>
                        <td class="py-3 px-3 font-mono font-bold text-slate-900">{{ $putaway->item?->sku ?? ('ITM-' . $putaway->item_id) }}</td>
                        <td class="py-3 px-3 text-slate-800">{{ $putaway->item?->name ?? '-' }}</td>
                        <td class="py-3 px-3 text-right font-mono font-extrabold text-emerald-700">{{ number_format((float) $putaway->qty_putaway, 2) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-6 pt-2 text-xs">
            <div class="space-y-1">
                <p class="font-bold text-slate-700">Catatan:</p>
                <p class="p-3 rounded-xl bg-slate-50 border border-slate-200 text-slate-600 min-h-[60px]">{{ $putaway->notes ?: '-' }}</p>
            </div>
            <div class="grid grid-cols-2 gap-4 text-center pt-4">
                <div class="flex flex-col justify-between">
                    <p class="text-[11px] font-semibold text-slate-600">Diterima Oleh (Gudang FG)</p>
                    <div class="pt-12">
                        <p class="text-[11px] font-bold text-slate-800 border-t border-slate-300 pt-1">
                            {{ $putaway->operator?->name ? "( {$putaway->operator->name} )" : '( ___________________ )' }}
                        </p>
                    </div>
                </div>
                <div class="flex flex-col justify-between">
                    <p class="text-[11px] font-semibold text-slate-600">Mengetahui (PPIC)</p>
                    <div class="pt-12">
                        <p class="text-[11px] font-bold text-slate-800 border-t border-slate-300 pt-1">( ___________________ )</p>
                        <p class="text-[10px] text-slate-400 mt-0.5">Dicetak oleh: {{ $printedBy }}</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>