<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Surat Jalan {{ $delivery->delivery_number }} — PDF</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @page {
            size: A4 landscape;
            margin: 12mm;
        }
        @media print {
            .no-print { display: none !important; }
            body { background: #ffffff !important; }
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
    $rawStatus = strtoupper((string) ($delivery->status ?? 'DRAFT'));
    $badge = match ($rawStatus) {
        'SHIPPED'   => 'bg-emerald-50 text-emerald-700 border-emerald-200',
        'DRAFT'     => 'bg-amber-50 text-amber-700 border-amber-200',
        'CANCELLED' => 'bg-rose-50 text-rose-700 border-rose-200',
        default     => 'bg-slate-100 text-slate-700 border-slate-200',
    };
@endphp

    <div class="no-print max-w-6xl mx-auto pt-5 px-4 flex items-center justify-between gap-3">
        <a href="{{ route('warehouse.delivery.index', ['tab' => 'history']) }}"
           class="px-4 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-300 text-slate-700 font-semibold">
            &larr; Kembali ke Delivery / Surat Jalan
        </a>
        <button type="button" onclick="window.print()"
                class="px-5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-semibold shadow-xs cursor-pointer">
            Cetak / Simpan PDF
        </button>
    </div>

    <div class="print-sheet max-w-6xl mx-auto my-5 bg-white border border-slate-200 rounded-2xl shadow-sm p-7 space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-4 border-b border-slate-200 pb-4">
            <div>
                <p class="text-[11px] font-bold uppercase tracking-wider text-indigo-600">IT Inventory Kawasan Berikat</p>
                <h1 class="text-xl font-extrabold text-slate-900 mt-0.5">SURAT JALAN / DELIVERY ORDER</h1>
                <p class="text-[11px] text-slate-500 mt-1">Bukti Pengiriman Barang Jadi &amp; Referensi Dokumen Kepabeanan Keluar</p>
            </div>
            <div class="sm:text-right space-y-1">
                <p class="font-mono text-base font-extrabold text-slate-900">{{ $delivery->delivery_number }}</p>
                <div class="flex sm:justify-end">
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full border text-[11px] font-bold uppercase {{ $badge }}">{{ $rawStatus }}</span>
                </div>
                <p class="text-[11px] text-slate-500">Dicetak: {{ now()->format('Y-m-d H:i') }}</p>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
            <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/80 grid grid-cols-2 gap-x-4 gap-y-1">
                <p class="col-span-2 text-[10px] font-bold uppercase tracking-wider text-slate-400">Referensi Pesanan &amp; Tujuan</p>
                <p class="text-slate-600">Sales Order: <strong class="font-mono text-slate-900">{{ $delivery->salesOrder?->so_number ?? '-' }}</strong></p>
                <p class="text-slate-600">Packing List: <strong class="font-mono text-slate-900">{{ $delivery->packingList?->packing_number ?? '-' }}</strong></p>
                <p class="col-span-2 text-slate-600">Customer: <strong class="text-slate-900">{{ $delivery->customer?->name ?? '-' }}</strong></p>
                <p class="col-span-2 text-slate-600">Tujuan: <strong class="text-slate-900">{{ $delivery->destination }}</strong></p>
            </div>

            <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/80 grid grid-cols-2 gap-x-4 gap-y-1">
                <p class="col-span-2 text-[10px] font-bold uppercase tracking-wider text-slate-400">Armada &amp; Dokumen BC</p>
                <p class="text-slate-700">No. Kendaraan: <strong class="font-mono">{{ $delivery->vehicle_no }}</strong></p>
                <p class="text-slate-700">Driver: <strong>{{ $delivery->driver_name }}</strong></p>
                <p class="text-slate-700">Dok. BC: <strong class="font-mono">{{ $delivery->bc_doc_type ?? 'NON_BC' }}</strong></p>
                <p class="text-slate-700">No. BC: <strong class="font-mono">{{ $delivery->bc_doc_number ?: '-' }}</strong></p>
                <p class="text-slate-700">Tgl Kirim: <strong class="font-mono">{{ $delivery->delivery_date?->format('Y-m-d') }}</strong></p>
                <p class="text-slate-700">Total: <strong class="font-mono text-emerald-700">{{ $delivery->total_cartons }} CTN / {{ number_format((float) $delivery->total_qty, 2) }} pcs</strong></p>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-900 text-white text-[11px] uppercase">
                        <th class="py-2.5 px-3">No. Karton</th>
                        <th class="py-2.5 px-3">Barcode</th>
                        <th class="py-2.5 px-3">SKU / Item</th>
                        <th class="py-2.5 px-3">Dok. BC</th>
                        <th class="py-2.5 px-3 text-right">Qty Kirim</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 border-b border-slate-200">
                    @forelse ($delivery->items as $it)
                        <tr>
                            <td class="py-2 px-3 font-mono font-semibold text-slate-900">{{ $it->carton_no ?? '-' }}</td>
                            <td class="py-2 px-3 font-mono text-[11px] text-slate-600">{{ $it->carton?->barcode ?? '-' }}</td>
                            <td class="py-2 px-3">
                                <span class="font-mono font-semibold text-indigo-700">{{ $it->item?->sku ?? '-' }}</span>
                                <span class="text-slate-600">— {{ $it->item?->name ?? '-' }}</span>
                            </td>
                            <td class="py-2 px-3 font-mono text-slate-600">{{ $it->bc_doc_type ?? 'NON_BC' }}</td>
                            <td class="py-2 px-3 text-right font-mono font-bold text-emerald-700">{{ number_format((float) $it->qty_shipped, 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-6 text-center text-slate-400">Tidak ada rincian karton pengiriman.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-12 gap-6 pt-1 text-xs">
            <div class="sm:col-span-4 space-y-1">
                <p class="font-bold text-slate-700">Catatan Pengiriman:</p>
                <p class="p-3 rounded-xl bg-slate-50 border border-slate-200 text-slate-600 min-h-[60px]">{{ $delivery->notes ?: '-' }}</p>
            </div>
            <div class="sm:col-span-8 grid grid-cols-3 gap-4 text-center pt-3">
                <div class="flex flex-col justify-between">
                    <p class="text-[11px] font-semibold text-slate-600">Gudang / Pengirim</p>
                    <div class="pt-10">
                        <p class="text-[11px] font-bold text-slate-800 border-t border-slate-300 pt-1">
                            {{ $delivery->shipper?->name ? "( {$delivery->shipper->name} )" : ($delivery->creator?->name ? "( {$delivery->creator->name} )" : '( ___________________ )') }}
                        </p>
                    </div>
                </div>
                <div class="flex flex-col justify-between">
                    <p class="text-[11px] font-semibold text-slate-600">Driver / Ekspedisi</p>
                    <div class="pt-10">
                        <p class="text-[11px] font-bold text-slate-800 border-t border-slate-300 pt-1">
                            ( {{ $delivery->driver_name ?: '___________________' }} )
                        </p>
                    </div>
                </div>
                <div class="flex flex-col justify-between">
                    <p class="text-[11px] font-semibold text-slate-600">Diterima Oleh (Customer)</p>
                    <div class="pt-10">
                        <p class="text-[11px] font-bold text-slate-800 border-t border-slate-300 pt-1">( ___________________ )</p>
                        <p class="text-[10px] text-slate-400 mt-0.5">Dicetak oleh: {{ $printedBy }}</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>