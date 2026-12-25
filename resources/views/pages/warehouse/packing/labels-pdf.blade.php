<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Label Karton — {{ $packing->packing_number }}</title>
    <style>
        @page { size: A4; margin: 10mm; }
        body { font-family: Arial, sans-serif; color: #0f172a; margin: 0; padding: 12px; }
        .no-print { margin-bottom: 12px; }
        .grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 10px; }
        .label {
            border: 2px solid #0f172a;
            border-radius: 6px;
            padding: 10px 12px;
            page-break-inside: avoid;
            font-size: 11px;
        }
        .label-head {
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 1.5px solid #0f172a;
            padding-bottom: 6px;
            margin-bottom: 8px;
        }
        .carton-no { font-size: 16px; font-weight: bold; }
        .badge {
            font-size: 10px;
            font-weight: bold;
            padding: 2px 6px;
            border: 1px solid #0f172a;
            border-radius: 4px;
        }
        .row { display: flex; justify-content: space-between; margin-bottom: 3px; }
        .mono { font-family: monospace; font-weight: bold; }
        .barcode-box {
            margin-top: 8px;
            padding: 6px;
            text-align: center;
            border: 1px dashed #475569;
            background: #f8fafc;
            font-family: monospace;
            font-size: 12px;
            letter-spacing: 1px;
        }
        @media print { .no-print { display: none; } body { padding: 0; } }
    </style>
</head>
<body>
    <div class="no-print">
        <button onclick="window.print()">Cetak Label Karton</button>
    </div>

    <div class="grid">
        @foreach ($packing->cartons as $carton)
            <div class="label">
                <div class="label-head">
                    <div>
                        <div style="font-size: 9px; color: #475569;">{{ $packing->packing_number }}</div>
                        <div class="carton-no">{{ $carton->carton_no }}</div>
                    </div>
                    <div class="badge">{{ $carton->status }}</div>
                </div>

                <div class="row">
                    <span>SO / WO:</span>
                    <span class="mono">{{ $packing->salesOrder?->so_number ?? '-' }} / {{ $packing->workOrder?->wo_number ?? '-' }}</span>
                </div>
                <div class="row">
                    <span>Gudang / Rak:</span>
                    <span class="mono">{{ $packing->warehouse?->code ?? '-' }} / {{ $carton->rack_location ?? '-' }}</span>
                </div>
                <div class="row">
                    <span>Dok. BC:</span>
                    <span class="mono">{{ $packing->bc_doc_type ?? '-' }}</span>
                </div>

                <div style="margin-top: 6px; border-top: 1px solid #cbd5e1; padding-top: 5px;">
                    @foreach ($carton->items as $ci)
                        <div class="row">
                            <span>{{ $ci->item?->sku }} — {{ \Illuminate\Support\Str::limit($ci->item?->name, 22) }}</span>
                            <span class="mono">{{ number_format((float) $ci->qty, 2) }} pcs</span>
                        </div>
                    @endforeach
                </div>

                <div class="row" style="margin-top: 5px; font-size: 10px; color: #334155;">
                    <span>NW: {{ number_format((float) $carton->net_weight, 2) }} kg · GW: {{ number_format((float) $carton->gross_weight, 2) }} kg</span>
                    <span>{{ $carton->dimension_cm ?? '-' }}</span>
                </div>

                <div class="barcode-box">{{ $carton->barcode }}</div>
            </div>
        @endforeach
    </div>
</body>
</html>