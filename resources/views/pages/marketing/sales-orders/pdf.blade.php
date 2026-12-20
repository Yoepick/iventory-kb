<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sales Order {{ $salesOrder->so_number }} — PDF</title>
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
    $resolvedApprovedAt = ($isApproved && !empty($salesOrder->approved_at))
        ? \Carbon\Carbon::parse($salesOrder->approved_at)->format('Y-m-d H:i')
        : null;
@endphp

    <!-- Toolbar Cetak (Tidak ikut tercetak) -->
    <div class="no-print max-w-4xl mx-auto pt-5 px-4 flex items-center justify-between gap-3">
        <a href="{{ route('marketing.sales-orders.index') }}"
           class="px-4 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-300 text-slate-700 font-semibold">
            &larr; Kembali ke Daftar SO
        </a>
        <button type="button" onclick="window.print()"
                class="px-5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-semibold shadow-xs cursor-pointer">
            Cetak / Simpan PDF
        </button>
    </div>

    <!-- Lembar Dokumen SO -->
    <div class="print-sheet max-w-4xl mx-auto my-5 bg-white border border-slate-200 rounded-2xl shadow-sm p-8 space-y-6">

        <!-- Header Dokumen -->
        <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-4 border-b border-slate-200 pb-5">
            <div>
                <p class="text-[11px] font-bold uppercase tracking-wider text-indigo-600">
                    IT Inventory Kawasan Berikat
                </p>
                <h1 class="text-xl font-extrabold text-slate-900 mt-0.5">SALES ORDER (SO)</h1>
                <p class="text-[11px] text-slate-500 mt-1">Dokumen Pesanan Penjualan &amp; Jadwal Pengiriman</p>
            </div>

            <div class="sm:text-right space-y-1">
                <p class="font-mono text-base font-extrabold text-slate-900">
                    {{ $salesOrder->so_number }}
                    @if(($salesOrder->revision_no ?? 0) > 0)
                        <span class="text-indigo-600 text-xs">Rev-{{ $salesOrder->revision_no }}</span>
                    @endif
                </p>
                <p class="text-[11px] text-slate-600">
                    Status: <strong class="uppercase">{{ str_replace('_', ' ', $salesOrder->status) }}</strong>
                </p>
                <p class="text-[11px] text-slate-500">
                    Dicetak: {{ now()->format('Y-m-d H:i') }}
                </p>
            </div>
        </div>

        <!-- Informasi Pelanggan & Order -->
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-6 text-xs">
            <div class="p-4 rounded-xl bg-slate-50 border border-slate-200/80 space-y-1">
                <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Informasi Pelanggan / Buyer</p>
                <p class="font-bold text-slate-900 text-sm">{{ $salesOrder->customer?->name ?? '-' }}</p>
                <p class="text-slate-600">Kode: <span class="font-mono">{{ $salesOrder->customer?->code ?? '-' }}</span></p>
                <p class="text-slate-600">BC / Incoterms: <span class="font-mono font-semibold">{{ $salesOrder->bc_doc_type }} · {{ $salesOrder->incoterms }}</span></p>
                @if(!empty($salesOrder->customer?->address))
                    <p class="text-slate-500">{{ $salesOrder->customer->address }}</p>
                @endif
            </div>

            <div class="p-4 rounded-xl bg-slate-50 border border-slate-200/80 space-y-1">
                <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Rincian Sales Order</p>
                <p class="text-slate-700">No. PO Buyer: <strong class="font-mono">{{ $salesOrder->buyer_po_no ?: '-' }}</strong></p>
                <p class="text-slate-700">Tanggal Order: <strong>{{ $salesOrder->order_date?->format('Y-m-d') ?? '-' }}</strong></p>
                <p class="text-slate-700">Target Kirim: <strong>{{ $salesOrder->delivery_date?->format('Y-m-d') ?? '-' }}</strong></p>
                <p class="text-slate-700">
                    Mata Uang: <strong>{{ $salesOrder->currency_code ?? 'IDR' }}</strong>
                    @if((float) ($salesOrder->exchange_rate ?? 1) !== 1.0)
                        <span class="text-slate-500">(Kurs: {{ number_format((float) $salesOrder->exchange_rate, 4) }})</span>
                    @endif
                </p>
                <p class="text-slate-700">Diajukan / Dibuat Oleh: <strong>{{ $creatorName ?: '-' }}</strong></p>
                <p class="text-slate-700">Disetujui Oleh: <strong>{{ $approverName ?: '-' }}</strong></p>
                @if($resolvedApprovedAt)
                    <p class="text-slate-700">Tanggal Approval: <strong>{{ $resolvedApprovedAt }}</strong></p>
                @endif
            </div>
        </div>

        <!-- Tabel Rincian Barang Jadi (FG) -->
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-900 text-white text-[11px] uppercase">
                        <th class="py-2.5 px-3 w-10">#</th>
                        <th class="py-2.5 px-3">Kode &amp; Nama Barang Jadi (FG)</th>
                        <th class="py-2.5 px-3 text-center">BOM</th>
                        <th class="py-2.5 px-3 text-right">Qty Order</th>
                        <th class="py-2.5 px-3 text-center">Satuan</th>
                        <th class="py-2.5 px-3 text-right">Harga Satuan</th>
                        <th class="py-2.5 px-3 text-right">Total</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 border-b border-slate-200">
                    @foreach($salesOrder->items as $index => $detail)
                        <tr>
                            <td class="py-2.5 px-3 text-slate-500">{{ $index + 1 }}</td>
                            <td class="py-2.5 px-3">
                                <span class="font-mono font-bold text-slate-900">{{ $detail->item?->sku ?? '-' }}</span>
                                <span class="text-slate-700"> — {{ $detail->item?->name ?? '-' }}</span>
                            </td>
                            <td class="py-2.5 px-3 text-center font-mono text-[11px] text-slate-600">
                                {{ $detail->bomHeader?->bom_code ?? 'Auto' }}
                            </td>
                            <td class="py-2.5 px-3 text-right font-mono font-semibold">
                                {{ number_format((float) $detail->qty_order, 2) }}
                            </td>
                            <td class="py-2.5 px-3 text-center text-slate-600">
                                {{ $detail->unit?->code ?? '-' }}
                            </td>
                            <td class="py-2.5 px-3 text-right font-mono">
                                {{ number_format((float) $detail->unit_price, 2) }}
                            </td>
                            <td class="py-2.5 px-3 text-right font-mono font-bold text-slate-900">
                                {{ number_format((float) $detail->line_total, 2) }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot class="text-xs">
                    <tr class="bg-slate-50/70">
                        <td colspan="6" class="py-2 px-3 text-right text-slate-600">Subtotal</td>
                        <td class="py-2 px-3 text-right font-mono font-semibold text-slate-800">
                            {{ number_format((float) $salesOrder->subtotal, 2) }}
                        </td>
                    </tr>
                    @if((float) ($salesOrder->discount_percent ?? 0) > 0)
                        <tr class="bg-slate-50/70">
                            <td colspan="6" class="py-1.5 px-3 text-right text-slate-600">
                                Diskon ({{ number_format((float) $salesOrder->discount_percent, 2) }}%)
                            </td>
                            <td class="py-1.5 px-3 text-right font-mono text-rose-600">
                                -{{ number_format((float) $salesOrder->discount_amount, 2) }}
                            </td>
                        </tr>
                    @endif
                    @if((float) ($salesOrder->tax_percent ?? 0) > 0)
                        <tr class="bg-slate-50/70">
                            <td colspan="6" class="py-1.5 px-3 text-right text-slate-600">
                                PPN ({{ number_format((float) $salesOrder->tax_percent, 2) }}%)
                            </td>
                            <td class="py-1.5 px-3 text-right font-mono text-slate-800">
                                {{ number_format((float) $salesOrder->tax_amount, 2) }}
                            </td>
                        </tr>
                    @endif
                    <tr class="bg-slate-50 border-t border-slate-200">
                        <td colspan="6" class="py-3 px-3 text-right font-bold text-slate-700 uppercase">
                            Grand Total ({{ $salesOrder->currency_code ?? 'IDR' }})
                        </td>
                        <td class="py-3 px-3 text-right font-mono text-sm font-extrabold text-indigo-700">
                            {{ $salesOrder->currency_code ?? 'IDR' }} {{ number_format((float) $salesOrder->grand_total, 2) }}
                        </td>
                    </tr>
                </tfoot>
            </table>
        </div>

        <!-- Catatan & Tanda Tangan -->
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-6 pt-2 text-xs">
            <div class="space-y-1.5">
                <p class="font-bold text-slate-700">Catatan Order:</p>
                <p class="p-3 rounded-xl bg-slate-50 border border-slate-200 text-slate-600 min-h-[60px]">
                    {{ $salesOrder->notes ?: '-' }}
                </p>
                @if(!empty($salesOrder->rejection_reason))
                    <p class="text-[11px] text-rose-600">
                        <strong>Alasan Penolakan:</strong> {{ $salesOrder->rejection_reason }}
                    </p>
                @endif
            </div>

            <div class="grid grid-cols-2 gap-4 text-center pt-4">
                <div class="flex flex-col justify-between">
                    <p class="text-[11px] font-semibold text-slate-600">Dibuat Oleh (Marketing)</p>
                    <div class="pt-12">
                        <p class="text-[11px] font-bold text-slate-800 border-t border-slate-300 pt-1">
                            {{ $creatorName ? "( {$creatorName} )" : '( ___________________ )' }}
                        </p>
                    </div>
                </div>
                <div class="flex flex-col justify-between">
                    <p class="text-[11px] font-semibold text-slate-600">Disetujui Oleh</p>
                    <div class="pt-12">
                        <p class="text-[11px] font-bold text-slate-800 border-t border-slate-300 pt-1">
                            {{ $approverName ? "( {$approverName} )" : '( ___________________ )' }}
                        </p>
                        @if($resolvedApprovedAt)
                            <p class="text-[10px] text-slate-400 mt-0.5">
                                {{ $resolvedApprovedAt }}
                            </p>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>

</body>
</html>