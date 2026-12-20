<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bukti Material Issue {{ $workOrder->wo_number ?? ('WO-' . ($workOrder->id ?? '')) }} — PDF</title>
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
    $woNumber = $workOrder->wo_number ?? ('WO #' . ($workOrder->id ?? '-'));
    $soNumber = $workOrder->so_number ?? ($workOrder->sales_order_id ? ('SO #' . $workOrder->sales_order_id) : '-');
    $reservationsCollection = collect($reservations ?? []);
    $movementsCollection = collect($movements ?? []);
    $pendingRequestsCollection = collect($issueRequests ?? []);
    $totalIssuedQty = (float) $movementsCollection->sum(fn ($m) => abs((float) ($m->qty_delta ?? 0)));
    $totalReservedRemaining = (float) $reservationsCollection->where('status', 'RESERVED')->sum('qty_reserved');
    $consumedCount = (int) $reservationsCollection->where('status', 'CONSUMED')->count();
    $bcDocs = $reservationsCollection
        ->map(fn ($r) => $r->warehouseStock?->bc_doc_type)
        ->merge($movementsCollection->map(fn ($m) => $m->bc_doc_type ?? null))
        ->filter()
        ->unique()
        ->values();
    $backUrl = \Illuminate\Support\Facades\Route::has('warehouse.material-issue.index')
        ? route('warehouse.material-issue.index', ['wo_id' => $workOrder->id ?? null])
        : url()->previous();
@endphp

    <!-- Toolbar Cetak (Tidak ikut tercetak) -->
    <div class="no-print max-w-4xl mx-auto pt-5 px-4 flex items-center justify-between gap-3">
        <a href="{{ $backUrl }}"
           class="px-4 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-300 text-slate-700 font-semibold">
            &larr; Kembali ke Material Issue
        </a>
        <button type="button" onclick="window.print()"
                class="px-5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-semibold shadow-xs cursor-pointer">
            Cetak / Simpan PDF
        </button>
    </div>

    <!-- Lembar Dokumen Material Issue -->
    <div class="print-sheet max-w-4xl mx-auto my-5 bg-white border border-slate-200 rounded-2xl shadow-sm p-8 space-y-6">

        <!-- Header Dokumen -->
        <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-4 border-b border-slate-200 pb-5">
            <div>
                <p class="text-[11px] font-bold uppercase tracking-wider text-indigo-600">
                    IT Inventory Kawasan Berikat
                </p>
                <h1 class="text-xl font-extrabold text-slate-900 mt-0.5">BUKTI MATERIAL ISSUE WO</h1>
                <p class="text-[11px] text-slate-500 mt-1">Serah Terima Bahan Baku Gudang ke Lini Produksi &amp; Jejak Dokumen BC</p>
            </div>

            <div class="sm:text-right space-y-1">
                <p class="font-mono text-base font-extrabold text-slate-900">
                    {{ $woNumber }}
                </p>
                <p class="text-[11px] text-slate-600">
                    Status WO: <strong class="uppercase">{{ str_replace('_', ' ', (string) ($workOrder->status ?? '-')) }}</strong>
                </p>
                <p class="text-[11px] text-slate-500">
                    Dicetak: {{ now()->format('Y-m-d H:i') }}
                </p>
            </div>
        </div>

        <!-- Informasi Work Order & Ringkasan Issue -->
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-6 text-xs">
            <div class="p-4 rounded-xl bg-slate-50 border border-slate-200/80 space-y-1">
                <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Informasi Work Order &amp; Produk</p>
                <p class="font-bold text-slate-900 text-sm">
                    {{ $workOrder->item_sku ?? '-' }} — {{ $workOrder->item_name ?? '-' }}
                </p>
                <p class="text-slate-600">No. Sales Order: <span class="font-mono font-semibold">{{ $soNumber }}</span></p>
                <p class="text-slate-600">
                    Line / Work Center: <span class="font-mono">{{ $workOrder->line_code ?? '-' }}</span>
                    @if(!empty($workOrder->line_name))
                        <span class="text-slate-500">({{ $workOrder->line_name }})</span>
                    @endif
                </p>
                <p class="text-slate-600">
                    Qty Rencana WO: <strong class="font-mono">{{ number_format((float) ($workOrder->qty_planned ?? 0), 2) }}</strong>
                    · Selesai: <strong class="font-mono">{{ number_format((float) ($workOrder->qty_completed ?? 0), 2) }}</strong>
                </p>
            </div>

            <div class="p-4 rounded-xl bg-slate-50 border border-slate-200/80 space-y-1">
                <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Ringkasan Pengeluaran &amp; BC</p>
                <p class="text-slate-700">Dokumen BC Terkait: <strong class="font-mono">{{ $bcDocs->isNotEmpty() ? $bcDocs->implode(', ') : '-' }}</strong></p>
                <p class="text-slate-700">Total Mutasi Ter-Issue: <strong class="font-mono text-rose-700">-{{ number_format($totalIssuedQty, 4) }}</strong></p>
                <p class="text-slate-700">Reservasi Consumed: <strong class="font-mono">{{ $consumedCount }}</strong> item</p>
                <p class="text-slate-700">Sisa Reservasi Aktif: <strong class="font-mono text-emerald-700">{{ number_format($totalReservedRemaining, 4) }}</strong></p>
                <p class="text-slate-700">Petugas Cetak: <strong>{{ $printedByName ?? (auth()->user()?->employee?->name ?? auth()->user()?->name ?? '-') }}</strong></p>
            </div>
        </div>

        <!-- Tabel Status Reservasi Bahan Baku -->
        <div class="space-y-2">
            <h2 class="text-xs font-bold uppercase tracking-wider text-slate-600">1. Status Reservasi Bahan Baku</h2>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-slate-900 text-white text-[11px] uppercase">
                            <th class="py-2.5 px-3 w-10">#</th>
                            <th class="py-2.5 px-3">SKU &amp; Nama Komponen</th>
                            <th class="py-2.5 px-3">Gudang</th>
                            <th class="py-2.5 px-3 text-center">Dok. BC</th>
                            <th class="py-2.5 px-3 text-center">Status</th>
                            <th class="py-2.5 px-3 text-right">Sisa Reservasi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 border-b border-slate-200">
                        @forelse($reservationsCollection as $index => $res)
                            <tr>
                                <td class="py-2 px-3 text-slate-500">{{ $index + 1 }}</td>
                                <td class="py-2 px-3">
                                    <span class="font-mono font-bold text-slate-900">{{ $res->warehouseStock?->item?->sku ?? ('Res #' . $res->id) }}</span>
                                    <span class="text-slate-600"> — {{ $res->warehouseStock?->item?->name ?? '-' }}</span>
                                </td>
                                <td class="py-2 px-3 text-slate-600">{{ $res->warehouseStock?->warehouse?->name ?? '-' }}</td>
                                <td class="py-2 px-3 text-center font-mono text-[11px]">{{ $res->warehouseStock?->bc_doc_type ?? '-' }}</td>
                                <td class="py-2 px-3 text-center">
                                    <span class="font-mono font-bold text-[11px] {{ $res->status === 'CONSUMED' ? 'text-slate-600' : 'text-emerald-700' }}">
                                        {{ $res->status }}
                                    </span>
                                </td>
                                <td class="py-2 px-3 text-right font-mono font-semibold">{{ number_format((float) $res->qty_reserved, 4) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="py-4 px-3 text-center text-slate-400">Tidak ada data reservasi untuk WO ini.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Tabel Riwayat Mutasi ISSUE_WO -->
        <div class="space-y-2">
            <h2 class="text-xs font-bold uppercase tracking-wider text-slate-600">2. Riwayat Mutasi ISSUE_WO</h2>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-slate-800 text-white text-[11px] uppercase">
                            <th class="py-2.5 px-3 w-10">#</th>
                            <th class="py-2.5 px-3">Waktu</th>
                            <th class="py-2.5 px-3">SKU Komponen</th>
                            <th class="py-2.5 px-3 text-center">Dok. BC</th>
                            <th class="py-2.5 px-3 text-right">Saldo Sebelum</th>
                            <th class="py-2.5 px-3 text-right">Mutasi</th>
                            <th class="py-2.5 px-3 text-right">Saldo Sesudah</th>
                            <th class="py-2.5 px-3">Petugas</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 border-b border-slate-200">
                        @forelse($movementsCollection as $index => $mov)
                            <tr>
                                <td class="py-2 px-3 text-slate-500">{{ $index + 1 }}</td>
                                <td class="py-2 px-3 font-mono text-[11px] text-slate-500">{{ $mov->created_at ?? '-' }}</td>
                                <td class="py-2 px-3 font-mono font-bold text-slate-900">{{ $mov->item_sku ?? ('Item #' . ($mov->item_id ?? '-')) }}</td>
                                <td class="py-2 px-3 text-center font-mono text-[11px]">{{ $mov->bc_doc_type ?? '-' }}</td>
                                <td class="py-2 px-3 text-right font-mono">{{ number_format((float) ($mov->qty_before ?? 0), 2) }}</td>
                                <td class="py-2 px-3 text-right font-mono font-bold text-rose-700">{{ number_format((float) ($mov->qty_delta ?? 0), 4) }}</td>
                                <td class="py-2 px-3 text-right font-mono">{{ number_format((float) ($mov->qty_after ?? 0), 2) }}</td>
                                <td class="py-2 px-3 text-slate-700">{{ $mov->actor_name ?? '-' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="py-4 px-3 text-center text-slate-400">Belum ada mutasi ISSUE_WO tercatat.</td>
                            </tr>
                        @endforelse
                    </tbody>
                    @if($movementsCollection->isNotEmpty())
                        <tfoot class="text-xs bg-slate-50 border-t border-slate-200">
                            <tr>
                                <td colspan="5" class="py-2.5 px-3 text-right font-bold text-slate-700 uppercase">Total Keluar (ISSUE_WO)</td>
                                <td class="py-2.5 px-3 text-right font-mono font-extrabold text-indigo-700">-{{ number_format($totalIssuedQty, 4) }}</td>
                                <td colspan="2" class="py-2.5 px-3 text-slate-500">{{ $movementsCollection->count() }} transaksi</td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </div>

        @if($pendingRequestsCollection->isNotEmpty())
            <div class="space-y-2">
                <h2 class="text-xs font-bold uppercase tracking-wider text-slate-600">3. Riwayat Pengajuan Over-Issue</h2>
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="bg-amber-900 text-white text-[11px] uppercase">
                                <th class="py-2 px-3">No. Request</th>
                                <th class="py-2 px-3 text-right">Diminta</th>
                                <th class="py-2 px-3 text-right">Selisih</th>
                                <th class="py-2 px-3 text-center">Status</th>
                                <th class="py-2 px-3">Alasan / Catatan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200 border-b border-slate-200">
                            @foreach($pendingRequestsCollection as $req)
                                <tr>
                                    <td class="py-2 px-3 font-mono font-bold">{{ $req->request_no }}</td>
                                    <td class="py-2 px-3 text-right font-mono">{{ number_format((float) $req->requested_qty, 4) }}</td>
                                    <td class="py-2 px-3 text-right font-mono text-amber-700">+{{ number_format((float) $req->excess_qty, 4) }}</td>
                                    <td class="py-2 px-3 text-center font-mono font-bold">{{ $req->status }}</td>
                                    <td class="py-2 px-3 text-slate-600">{{ $req->reason ?? '-' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        <!-- Catatan & Tanda Tangan -->
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-6 pt-2 text-xs">
            <div class="space-y-1.5">
                <p class="font-bold text-slate-700">Catatan Serah Terima / Audit BC:</p>
                <p class="p-3 rounded-xl bg-slate-50 border border-slate-200 text-slate-600 min-h-[60px]">
                    {{ $notes ?? 'Barang dikeluarkan sesuai reservasi Work Order Kawasan Berikat. Harap verifikasi fisik & dokumen BC saat penerimaan di lini produksi.' }}
                </p>
            </div>

            <div class="grid grid-cols-3 gap-3 text-center pt-4">
                <div class="flex flex-col justify-between">
                    <p class="text-[11px] font-semibold text-slate-600">Admin Gudang</p>
                    <div class="pt-12">
                        <p class="text-[11px] font-bold text-slate-800 border-t border-slate-300 pt-1">
                            {{ !empty($warehouseIssuerName) ? "( {$warehouseIssuerName} )" : '( _________________ )' }}
                        </p>
                    </div>
                </div>
                <div class="flex flex-col justify-between">
                    <p class="text-[11px] font-semibold text-slate-600">Penerima Produksi</p>
                    <div class="pt-12">
                        <p class="text-[11px] font-bold text-slate-800 border-t border-slate-300 pt-1">
                            {{ !empty($productionReceiverName) ? "( {$productionReceiverName} )" : '( _________________ )' }}
                        </p>
                    </div>
                </div>
                <div class="flex flex-col justify-between">
                    <p class="text-[11px] font-semibold text-slate-600">Manager Gudang</p>
                    <div class="pt-12">
                        <p class="text-[11px] font-bold text-slate-800 border-t border-slate-300 pt-1">
                            {{ !empty($warehouseManagerName) ? "( {$warehouseManagerName} )" : '( _________________ )' }}
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>

</body>
</html>