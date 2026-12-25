<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Dokumen BC Keluar — {{ $doc->bc_number }}</title>
    <style>
        body { font-family: Arial, sans-serif; font-size: 11px; color: #0f172a; margin: 24px; }
        .header { display: flex; justify-content: space-between; border-bottom: 2px solid #0f172a; padding-bottom: 10px; margin-bottom: 14px; }
        .title { font-size: 16px; font-weight: bold; }
        .meta { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        .meta td { padding: 4px 6px; vertical-align: top; }
        table.items { width: 100%; border-collapse: collapse; margin-top: 8px; }
        table.items th, table.items td { border: 1px solid #cbd5e1; padding: 6px; }
        table.items th { background: #f1f5f9; font-size: 10px; text-transform: uppercase; }
        .right { text-align: right; }
        .mono { font-family: Consolas, monospace; }
        .sign { width: 100%; margin-top: 32px; text-align: center; }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body>
    <div class="no-print" style="margin-bottom: 12px;">
        <button onclick="window.print()">Cetak / Save PDF</button>
    </div>

    <div class="header">
        <div>
            <div class="title">DOKUMEN BC KELUAR (OUTBOUND)</div>
            <div>Kawasan Berikat — {{ config('app.name') }}</div>
        </div>
        <div style="text-align: right;">
            <div class="mono"><strong>{{ $doc->bc_number }}</strong></div>
            <div>Jenis: <strong>{{ $doc->bc_doc_type }}</strong> · Status: <strong>{{ $doc->status }}</strong></div>
        </div>
    </div>

    <table class="meta">
        <tr>
            <td width="50%">
                <strong>No. Dok. BC / Aju:</strong> <span class="mono">{{ $doc->bc_doc_number ?: '-' }}</span><br>
                <strong>Tgl. Dok. BC:</strong> {{ $doc->bc_doc_date?->format('d/m/Y') ?: '-' }}<br>
                <strong>Surat Jalan:</strong> <span class="mono">{{ $doc->deliveryOrder?->delivery_number ?: '-' }}</span>
            </td>
            <td width="50%">
                <strong>Tujuan:</strong> {{ $doc->destination_name ?: '-' }} ({{ $doc->destination_type }})<br>
                <strong>Armada / Kontainer:</strong> <span class="mono">{{ $doc->vehicle_no ?: '-' }} / {{ $doc->container_no ?: '-' }}</span><br>
                <strong>No. Segel:</strong> <span class="mono">{{ $doc->seal_no ?: '-' }}</span>
            </td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr>
                <th width="5%">#</th>
                <th width="16%">SKU</th>
                <th>Uraian Barang</th>
                <th width="12%">HS Code</th>
                <th width="8%">UOM</th>
                <th width="10%" class="right">Carton</th>
                <th width="13%" class="right">Qty</th>
                <th width="14%" class="right">Nilai</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($doc->items as $i => $row)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td class="mono">{{ $row->sku }}</td>
                    <td>{{ $row->item_name }}</td>
                    <td class="mono">{{ $row->hs_code ?: '-' }}</td>
                    <td>{{ $row->uom }}</td>
                    <td class="right mono">{{ $row->carton_count }}</td>
                    <td class="right mono">{{ number_format((float) $row->qty, 2) }}</td>
                    <td class="right mono">{{ $doc->currency_code }} {{ number_format((float) $row->amount, 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="8" style="text-align:center;">Tidak ada rincian item.</td></tr>
            @endforelse
        </tbody>
    </table>

    <table class="sign">
        <tr>
            <td width="33%">Dibuat (EXIM Staff)<br><br><br>( ____________ )</td>
            <td width="33%">Disetujui (EXIM Mgr)<br><br><br>( ____________ )</td>
            <td width="33%">Gate Out (Bea Cukai / WH)<br><br><br>( ____________ )</td>
        </tr>
    </table>
</body>
</html>