<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Purchase Requisition — {{ $pr->pr_number }}</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 11px; color: #0f172a; margin: 24px; }
        .header { display: flex; justify-content: space-between; border-bottom: 2px solid #0f172a; padding-bottom: 12px; margin-bottom: 16px; }
        .title { font-size: 18px; font-weight: 700; letter-spacing: 0.5px; }
        .muted { color: #64748b; font-size: 10px; }
        .badge { display: inline-block; padding: 3px 8px; border-radius: 4px; font-size: 10px; font-weight: 700; background: #e2e8f0; color: #0f172a; }
        .watermark { border: 2px dashed #dc2626; color: #dc2626; padding: 4px 10px; font-size: 10px; font-weight: 700; display: inline-block; margin-top: 6px; }
        .grid { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        .grid td { padding: 5px 8px; vertical-align: top; border: 1px solid #cbd5e1; }
        .label { font-size: 9px; text-transform: uppercase; color: #64748b; font-weight: 700; display: block; margin-bottom: 2px; }
        table.items { width: 100%; border-collapse: collapse; margin-top: 8px; }
        table.items th { background: #0f172a; color: #ffffff; font-size: 9.5px; text-transform: uppercase; padding: 7px 6px; text-align: left; }
        table.items td { border: 1px solid #cbd5e1; padding: 6px; font-size: 10px; vertical-align: top; }
        .num { text-align: right; font-family: DejaVu Sans Mono, monospace; white-space: nowrap; }
        .totals { width: 320px; margin-left: auto; margin-top: 12px; border-collapse: collapse; }
        .totals td { padding: 5px 8px; border: 1px solid #cbd5e1; }
        .totals tr.grand td { background: #f1f5f9; font-weight: 700; font-size: 11px; }
        .signs { width: 100%; border-collapse: collapse; margin-top: 28px; }
        .signs td { width: 25%; border: 1px solid #cbd5e1; padding: 8px; text-align: center; vertical-align: top; height: 92px; }
        .sign-role { font-size: 9.5px; font-weight: 700; text-transform: uppercase; color: #334155; }
        .sign-name { margin-top: 44px; font-size: 10px; font-weight: 700; border-top: 1px solid #94a3b8; padding-top: 4px; }
        @media print { .no-print { display: none; } body { margin: 10px; } }
    </style>
</head>
<body>
    @if (!empty($printFallback))
        <div class="no-print" style="margin-bottom: 12px; padding: 8px 12px; background: #fef3c7; border: 1px solid #f59e0b; font-size: 11px;">
            Paket DomPDF belum terpasang — gunakan <strong>Ctrl+P / Save as PDF</strong> atau klik <button onclick="window.print()">Cetak PDF</button>.
        </div>
    @endif

    <div class="header">
        <div>
            <div class="title">PURCHASE REQUISITION (PR)</div>
            <div class="muted">Dokumen Pengadaan &amp; Review Purchasing · Kawasan Berikat</div>
            @if (!in_array(strtoupper((string) $pr->status), ['APPROVED', 'CONVERTED_TO_PO'], true))
                <div class="watermark">DRAFT / BELUM DISETUJUI ({{ $pr->status }})</div>
            @endif
        </div>
        <div style="text-align: right;">
            <div style="font-family: DejaVu Sans Mono, monospace; font-size: 14px; font-weight: 700;">{{ $pr->pr_number }}</div>
            <span class="badge">{{ $pr->status }}</span>
            <div class="muted" style="margin-top: 4px;">Dicetak: {{ $generatedAt->format('d/m/Y H:i') }}</div>
        </div>
    </div>

    <table class="grid">
        <tr>
            <td style="width: 34%;">
                <span class="label">Referensi Sales Order</span>
                {{ $pr->salesOrder?->so_number ?? 'Non-SO' }}
            </td>
            <td style="width: 33%;">
                <span class="label">Supplier Utama</span>
                {{ $headerSupplier->name ?? '-' }}
            </td>
            <td style="width: 33%;">
                <span class="label">Model Pembelian &amp; Termin</span>
                {{ $paymentMode === 'CASH' ? 'TUNAI (CASH)' : 'KREDIT (CREDIT)' }} · {{ $paymentTerms }}
            </td>
        </tr>
        <tr>
            <td>
                <span class="label">Mata Uang &amp; Kurs</span>
                {{ $currencyCode }} (Rate: {{ number_format((float) ($pr->exchange_rate ?? 1), 4) }})
            </td>
            <td>
                <span class="label">Asal Pengadaan &amp; Dokumen BC</span>
                {{ strtoupper((string) ($pr->supply_origin ?? 'LOCAL')) }} · {{ $pr->bc_doc_type ?? '-' }}
            </td>
            <td>
                <span class="label">Target Kirim / Est. Jatuh Tempo</span>
                {{ $pr->expected_delivery_date ? \Illuminate\Support\Carbon::parse($pr->expected_delivery_date)->format('d/m/Y') : '-' }}
                / {{ $estimatedDueDate ? $estimatedDueDate->format('d/m/Y') . ' (est.)' : 'Mengikuti PO/GRN' }}
            </td>
        </tr>
        <tr>
            <td colspan="2">
                <span class="label">No. RFQ / Quotation</span>
                {{ $pr->quotation_ref ?? '-' }} · Incoterms: {{ $pr->incoterms ?? '-' }}
            </td>
            <td>
                <span class="label">Catatan / Alasan Tolak</span>
                {{ $pr->rejection_reason ?: ($pr->notes ?: '-') }}
            </td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr>
                <th style="width: 4%;">#</th>
                <th style="width: 14%;">SKU</th>
                <th style="width: 24%;">Nama Item</th>
                <th style="width: 16%;">Supplier Baris</th>
                <th class="num" style="width: 9%;">Qty</th>
                <th class="num" style="width: 10%;">Harga</th>
                <th class="num" style="width: 7%;">Disc/PPN</th>
                <th class="num" style="width: 16%;">Total</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($itemsSummary as $i => $row)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td style="font-family: DejaVu Sans Mono, monospace;">{{ $row['sku'] }}</td>
                    <td>{{ $row['name'] }}</td>
                    <td>{{ $row['supplier_name'] }}</td>
                    <td class="num">{{ number_format($row['qty'], 2) }} {{ $row['uom'] }}</td>
                    <td class="num">{{ number_format($row['unit_price'], 2) }}</td>
                    <td class="num">{{ number_format($row['disc_pct'], 1) }}% / {{ number_format($row['tax_rate'], 1) }}%</td>
                    <td class="num">{{ number_format($row['line_total'], 2) }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="8" style="text-align: center; color: #64748b;">Tidak ada item pada PR ini.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <table class="totals">
        <tr>
            <td>Subtotal</td>
            <td class="num">{{ $currencyCode }} {{ number_format($subtotal, 2) }}</td>
        </tr>
        <tr>
            <td>Total Diskon</td>
            <td class="num">- {{ $currencyCode }} {{ number_format($discountTotal, 2) }}</td>
        </tr>
        <tr>
            <td>Total PPN</td>
            <td class="num">{{ $currencyCode }} {{ number_format($taxTotal, 2) }}</td>
        </tr>
        <tr class="grand">
            <td>Estimasi Grand Total</td>
            <td class="num">{{ $currencyCode }} {{ number_format($grandTotal, 2) }}</td>
        </tr>
    </table>

    <table class="signs">
        <tr>
            <td>
                <div class="sign-role">Dibuat (PPIC)</div>
                <div class="sign-name">{{ $pr->requestedBy?->name ?? $pr->submittedBy?->name ?? '________________' }}</div>
            </td>
            <td>
                <div class="sign-role">Diproses (Purchasing)</div>
                <div class="sign-name">{{ ($pr->relationLoaded('reviewedBy') ? $pr->reviewedBy?->name : null) ?? '________________' }}</div>
            </td>
            <td>
                <div class="sign-role">Disetujui (SPV / Mgr)</div>
                <div class="sign-name">{{ $pr->approvedBy?->name ?? '________________' }}</div>
            </td>
            <td>
                <div class="sign-role">Arsip Bea Cukai</div>
                <div class="sign-name">________________</div>
            </td>
        </tr>
    </table>
</body>
</html>