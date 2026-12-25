@extends('layouts.app')

@section('title', 'Proses Pengajuan PR — Purchasing')
@section('page_title', 'Proses Pengajuan PR')
@section('page_subtitle', 'Antrian pengajuan PR dari PPIC, notifikasi masuk Purchasing, pemilihan supplier & model pembelian, pengajuan ke SPV/Manager, approve, dan reject')

@section('content')
@php
    $stats = array_merge([
        'submitted'        => 0,
        'in_review'        => 0,
        'pending_approval' => 0,
        'approved'         => 0,
        'rejected'         => 0,
    ], $stats ?? []);

    $unreadPrAlerts = (int) ($unreadPrAlerts ?? 0);
    $prNotifications = $prNotifications ?? collect();
    $suppliers = $suppliers ?? collect();
    $currencies = $currencies ?? collect();
    $supplierMap = $supplierMap ?? collect();
    $currencyMap = $currencyMap ?? collect();
    $status = $status ?? 'ALL';
    $search = $search ?? '';
    $selectedPr = $selectedPr ?? null;
    $requisitions = $requisitions ?? collect();

    $abilities = array_merge([
        'process'         => false,
        'select_supplier' => false,
        'submit_manager'  => false,
        'approve'         => false,
        'reject'          => false,
    ], $abilities ?? []);

    $selectedSupplierId = (int) ($selectedPr?->supplier_id ?? 0);
    $selectedCurrencyId = (int) ($selectedPr?->currency_id ?? 0);
    $persistedPaymentMode = strtoupper((string) ($selectedPr?->payment_mode ?? 'CREDIT'));
    $selectedPaymentMode = strtoupper((string) old('payment_mode', $persistedPaymentMode));
    $grandTotal = 0.0;

    if ($selectedPr) {
        foreach ($selectedPr->items as $row) {
            $qty = (float) $row->qty_requested;
            $price = (float) ($row->unit_price ?? $row->estimated_unit_price ?? 0);
            $disc = (float) ($row->discount_pct ?? 0);
            $tax = (float) ($row->tax_rate ?? 0);
            $lineTotal = (float) ($row->line_total ?? 0);
            if ($lineTotal <= 0 && $price > 0) {
                $lineTotal = ($qty * $price) * (1 - ($disc / 100)) * (1 + ($tax / 100));
            }
            $grandTotal += $lineTotal;
        }
    }

    $paymentTermsValue = (string) old('payment_terms', $selectedPr?->payment_terms ?? '');
    $expectedDeliveryValue = (string) old('expected_delivery_date', optional($selectedPr?->expected_delivery_date)->format('Y-m-d') ?? '');
    $estimatedDueDateText = 'Mengikuti PO / GRN';

    if ($selectedPaymentMode === 'CASH') {
        $estimatedDueDateText = 'CASH / CBD';
    } elseif (preg_match('/(\d+)/', $paymentTermsValue, $termMatch)) {
        $baseDate = $expectedDeliveryValue !== ''
            ? \Illuminate\Support\Carbon::parse($expectedDeliveryValue)
            : now();
        $estimatedDueDateText = $baseDate->copy()->addDays((int) $termMatch[1])->format('d/m/Y') . ' (est.)';
    }
@endphp

<div class="space-y-5" x-data="{ rejectOpen: false }">
    @if ($errors->any())
        <div class="rounded-2xl bg-rose-50 border border-rose-200 px-4 py-3 text-xs text-rose-700">
            <ul class="list-disc list-inside space-y-0.5">
                @foreach ($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- KPI Ringkas --}}
    <div class="grid grid-cols-2 md:grid-cols-6 gap-3 text-xs">
        <div class="bg-white rounded-2xl border p-3.5">
            <p class="text-[10px] font-bold text-slate-500 uppercase">Menunggu Proses</p>
            <p class="text-xl font-extrabold text-amber-600 mt-1">{{ $stats['submitted'] }}</p>
        </div>
        <div class="bg-white rounded-2xl border p-3.5">
            <p class="text-[10px] font-bold text-slate-500 uppercase">Sedang Diproses</p>
            <p class="text-xl font-extrabold text-indigo-600 mt-1">{{ $stats['in_review'] }}</p>
        </div>
        <div class="bg-white rounded-2xl border p-3.5">
            <p class="text-[10px] font-bold text-slate-500 uppercase">Ajukan SPV/Mgr</p>
            <p class="text-xl font-extrabold text-sky-600 mt-1">{{ $stats['pending_approval'] }}</p>
        </div>
        <div class="bg-white rounded-2xl border p-3.5">
            <p class="text-[10px] font-bold text-slate-500 uppercase">Disetujui</p>
            <p class="text-xl font-extrabold text-emerald-600 mt-1">{{ $stats['approved'] }}</p>
        </div>
        <div class="bg-white rounded-2xl border p-3.5">
            <p class="text-[10px] font-bold text-slate-500 uppercase">Ditolak</p>
            <p class="text-xl font-extrabold text-rose-600 mt-1">{{ $stats['rejected'] }}</p>
        </div>
        <div class="bg-white rounded-2xl border p-3.5">
            <p class="text-[10px] font-bold text-slate-500 uppercase">Notif Belum Dibaca</p>
            <p class="text-xl font-extrabold text-slate-900 mt-1">{{ $unreadPrAlerts }}</p>
        </div>
    </div>

    {{-- Panel Notifikasi Pengajuan PR --}}
    <div class="bg-white rounded-2xl border p-4 shadow-sm space-y-2.5 text-xs">
        <div class="flex items-center justify-between">
            <span class="font-bold text-slate-800">Notifikasi Pengajuan PR (PURCHASING)</span>
            <a href="{{ route('alerts.index', ['module' => 'PURCHASING']) }}" class="text-indigo-600 font-semibold hover:underline">Buka Alert Center</a>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
            @forelse ($prNotifications as $notif)
                <div class="rounded-xl border px-3 py-2 flex items-start justify-between gap-2 {{ empty($notif->read_at) ? 'bg-amber-50/70 border-amber-200' : 'bg-slate-50 border-slate-200' }}">
                    <div class="min-w-0">
                        <p class="font-bold text-slate-900 truncate">{{ $notif->title }}</p>
                        <p class="text-[11px] text-slate-600">{{ $notif->message }}</p>
                        @if (! empty($notif->action_url))
                            <a href="{{ $notif->action_url }}" class="inline-block mt-1 text-[10px] font-semibold text-indigo-600 hover:underline">
                                Buka PR →
                            </a>
                        @endif
                    </div>
                    <span class="text-[10px] font-mono text-slate-400 shrink-0">{{ empty($notif->read_at) ? 'BARU' : 'DIBACA' }}</span>
                </div>
            @empty
                <p class="text-slate-400 text-[11px]">Belum ada notifikasi PR untuk akun Anda.</p>
            @endforelse
        </div>
    </div>

    {{-- Filter --}}
    <form method="GET" class="bg-white rounded-2xl border p-4 shadow-sm flex flex-wrap items-center gap-2 text-xs">
        <select name="status" class="rounded-xl border px-3 py-2 bg-white font-semibold">
            <option value="ALL" @selected($status === 'ALL')>Semua Antrian</option>
            <option value="SUBMITTED" @selected($status === 'SUBMITTED')>SUBMITTED</option>
            <option value="IN_REVIEW" @selected($status === 'IN_REVIEW')>IN_REVIEW</option>
            <option value="PENDING_APPROVAL" @selected($status === 'PENDING_APPROVAL')>PENDING_APPROVAL</option>
            <option value="APPROVED" @selected($status === 'APPROVED')>APPROVED</option>
            <option value="REJECTED" @selected($status === 'REJECTED')>REJECTED</option>
        </select>
        <input type="text" name="q" value="{{ $search }}" placeholder="Cari No. PR / No. SO..." class="rounded-xl border px-3 py-2 w-56">
        <button type="submit" class="px-4 py-2 rounded-xl bg-slate-900 text-white font-semibold hover:bg-slate-800">Filter</button>
    </form>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        {{-- List PR --}}
        <div class="lg:col-span-5 bg-white rounded-2xl border shadow-sm overflow-hidden">
            <div class="divide-y divide-slate-100">
                @forelse ($requisitions as $pr)
                    @php
                        $prSupplier = $supplierMap->get((int) ($pr->supplier_id ?? 0));
                        $prMode = strtoupper((string) ($pr->payment_mode ?? ''));
                    @endphp
                    <a href="{{ route('purchasing.pr.index', array_merge(request()->except('page'), ['pr_id' => $pr->id])) }}"
                       class="block px-4 py-3 text-xs {{ ($selectedPr?->id === $pr->id) ? 'bg-indigo-50 border-l-4 border-indigo-600' : 'hover:bg-slate-50' }}">
                        <div class="flex items-center justify-between">
                            <span class="font-mono font-bold text-slate-900">{{ $pr->pr_number }}</span>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-800">{{ $pr->status }}</span>
                        </div>
                        <p class="text-[11px] text-slate-500 mt-1">
                            {{ $pr->items_count }} item · SO: {{ $pr->salesOrder?->so_number ?? 'Non-SO' }}
                            @if ($prSupplier)
                                · <span class="text-indigo-700 font-semibold">{{ $prSupplier->name }}</span>
                            @endif
                            @if ($prMode !== '')
                                · <span class="font-mono font-semibold text-slate-700">{{ $prMode === 'CASH' ? 'TUNAI' : 'KREDIT' }}</span>
                            @endif
                        </p>
                    </a>
                @empty
                    <div class="p-6 text-center text-xs text-slate-400">Tidak ada pengajuan PR.</div>
                @endforelse
            </div>
            @if (method_exists($requisitions, 'links'))
                <div class="p-3 border-t">{{ $requisitions->links() }}</div>
            @endif
        </div>

        {{-- Detail, Pemilihan Supplier & Aksi Proses --}}
        <div class="lg:col-span-7">
            @if ($selectedPr)
                @php
                    $headerSup = $supplierMap->get($selectedSupplierId);
                    $headerCur = $currencyMap->get($selectedCurrencyId);
                    $canEditSupplier = in_array($selectedPr->status, ['SUBMITTED', 'IN_REVIEW', 'PENDING_APPROVAL'], true) && $abilities['select_supplier'];
                    $canSubmitManager = in_array($selectedPr->status, ['SUBMITTED', 'IN_REVIEW'], true) && $abilities['submit_manager'];
                    $canApproveOrReject = in_array($selectedPr->status, ['SUBMITTED', 'IN_REVIEW', 'PENDING_APPROVAL'], true);
                @endphp
                <div class="bg-white rounded-2xl border p-5 shadow-sm space-y-5 text-xs">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h2 class="text-lg font-extrabold font-mono text-slate-900">{{ $selectedPr->pr_number }}</h2>
                            <p class="text-slate-500">
                                Status: <strong>{{ $selectedPr->status }}</strong>
                                · Diajukan oleh: {{ $selectedPr->submittedBy?->name ?? '-' }}
                                · Estimasi Total: <strong class="font-mono text-slate-900">{{ $headerCur?->code ?? 'IDR' }} {{ number_format($grandTotal, 2) }}</strong>
                            </p>
                            @if ($headerSup)
                                <p class="text-indigo-700 mt-1 font-semibold">
                                    Supplier Utama: {{ $headerSup->name }}
                                    · Pembelian: {{ $persistedPaymentMode === 'CASH' ? 'TUNAI (CASH)' : 'KREDIT (CREDIT)' }}
                                    @if (! empty($selectedPr->supply_origin))
                                        · {{ $selectedPr->supply_origin }}
                                    @endif
                                    @if (! empty($selectedPr->bc_doc_type))
                                        · {{ $selectedPr->bc_doc_type }}
                                    @endif
                                    · Jatuh Tempo: <span class="font-mono">{{ $estimatedDueDateText }}</span>
                                </p>
                            @endif
                            @if (! empty($selectedPr->rejection_reason))
                                <p class="text-rose-700 mt-1">Alasan Tolak: {{ $selectedPr->rejection_reason }}</p>
                            @endif
                        </div>

                        <div class="flex flex-wrap gap-2">
                            @if ($selectedPr->status === 'SUBMITTED' && $abilities['process'])
                                <form action="{{ route('purchasing.pr.review', $selectedPr) }}" method="POST">
                                    @csrf
                                    <button type="submit" class="px-3.5 py-2 rounded-xl bg-indigo-600 text-white font-bold hover:bg-indigo-700">Mulai Proses</button>
                                </form>
                            @endif
                            @if ($canSubmitManager)
                                <form action="{{ route('purchasing.pr.submit-manager', $selectedPr) }}" method="POST">
                                    @csrf
                                    <button type="submit" class="px-3.5 py-2 rounded-xl bg-sky-600 text-white font-bold hover:bg-sky-700">Ajukan ke SPV / Manager</button>
                                </form>
                            @endif
                            @if ($canApproveOrReject && $abilities['approve'])
                                <form action="{{ route('purchasing.pr.approve', $selectedPr) }}" method="POST">
                                    @csrf
                                    <button type="submit" class="px-3.5 py-2 rounded-xl bg-emerald-600 text-white font-bold hover:bg-emerald-700">Approve PR</button>
                                </form>
                            @endif
                            @if ($canApproveOrReject && $abilities['reject'])
                                <button type="button" @click="rejectOpen = true" class="px-3.5 py-2 rounded-xl bg-rose-600 text-white font-bold hover:bg-rose-700">Reject PR</button>
                            @endif
                            @if (\Illuminate\Support\Facades\Route::has('purchasing.pr.pdf'))
                                <a href="{{ route('purchasing.pr.pdf', $selectedPr) }}" target="_blank"
                                   class="px-3.5 py-2 rounded-xl border border-slate-300 bg-white text-slate-800 font-bold hover:bg-slate-50">
                                    PDF PR
                                </a>
                            @endif
                        </div>
                    </div>

                    {{-- Form Pemilihan Supplier, Model Pembelian, Harga & Dokumen --}}
                    <form action="{{ route('purchasing.pr.select-supplier', $selectedPr) }}" method="POST" class="rounded-2xl border border-slate-200 bg-slate-50/60 p-4 space-y-4">
                        @csrf
                        <div class="flex items-center justify-between">
                            <h3 class="font-extrabold text-slate-800 uppercase text-[11px]">Pemilihan Supplier, Model Pembelian &amp; Harga</h3>
                            @if (! $canEditSupplier)
                                <span class="text-[10px] font-mono text-slate-500">Mode Baca</span>
                            @endif
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                            <div>
                                <label class="block font-semibold text-slate-700 mb-1">Supplier Utama *</label>
                                <select name="supplier_id" @disabled(! $canEditSupplier) required class="w-full rounded-xl border px-3 py-2 bg-white">
                                    <option value="">-- Pilih Supplier --</option>
                                    @foreach ($suppliers as $sup)
                                        <option value="{{ $sup->id }}" @selected($selectedSupplierId === (int) $sup->id)>
                                            {{ $sup->code ?? $sup->supplier_code ?? '' }} {{ $sup->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div>
                                <label class="block font-semibold text-slate-700 mb-1">Model Pembelian *</label>
                                <select name="payment_mode" @disabled(! $canEditSupplier) required class="w-full rounded-xl border px-3 py-2 bg-white font-semibold">
                                    <option value="CASH" @selected($selectedPaymentMode === 'CASH')>TUNAI (CASH)</option>
                                    <option value="CREDIT" @selected($selectedPaymentMode === 'CREDIT')>KREDIT (CREDIT / TOP)</option>
                                </select>
                            </div>

                            <div>
                                <label class="block font-semibold text-slate-700 mb-1">Termin Pembayaran</label>
                                <input type="text" name="payment_terms" value="{{ $paymentTermsValue }}"
                                       @disabled(! $canEditSupplier) placeholder="CASH / TOP 30 Hari"
                                       class="w-full rounded-xl border px-3 py-2 bg-white">
                            </div>

                            <div>
                                <label class="block font-semibold text-slate-700 mb-1">Mata Uang</label>
                                <select name="currency_id" @disabled(! $canEditSupplier) class="w-full rounded-xl border px-3 py-2 bg-white">
                                    <option value="">Default / IDR</option>
                                    @foreach ($currencies as $cur)
                                        <option value="{{ $cur->id }}" @selected($selectedCurrencyId === (int) $cur->id)>
                                            {{ $cur->code }} {{ $cur->name ? '· ' . $cur->name : '' }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div>
                                <label class="block font-semibold text-slate-700 mb-1">Kurs (Exchange Rate)</label>
                                <input type="number" step="0.000001" min="0.000001" name="exchange_rate"
                                       value="{{ old('exchange_rate', $selectedPr->exchange_rate ?? 1) }}"
                                       @disabled(! $canEditSupplier) class="w-full rounded-xl border px-3 py-2 bg-white font-mono">
                            </div>

                            <div>
                                <label class="block font-semibold text-slate-700 mb-1">Asal Pengadaan</label>
                                <select name="supply_origin" @disabled(! $canEditSupplier) class="w-full rounded-xl border px-3 py-2 bg-white">
                                    <option value="LOCAL" @selected(($selectedPr->supply_origin ?? 'LOCAL') === 'LOCAL')>LOCAL (Dalam Negeri)</option>
                                    <option value="IMPORT" @selected(($selectedPr->supply_origin ?? '') === 'IMPORT')>IMPORT (Luar Negeri)</option>
                                </select>
                            </div>

                            <div>
                                <label class="block font-semibold text-slate-700 mb-1">Rencana Dokumen BC</label>
                                <input type="text" name="bc_doc_type" value="{{ old('bc_doc_type', $selectedPr->bc_doc_type ?? '') }}"
                                       @disabled(! $canEditSupplier) placeholder="BC 4.0 / BC 2.3 / NON_BC"
                                       class="w-full rounded-xl border px-3 py-2 bg-white font-mono">
                            </div>

                            <div>
                                <label class="block font-semibold text-slate-700 mb-1">Target Kirim</label>
                                <input type="date" name="expected_delivery_date"
                                       value="{{ $expectedDeliveryValue }}"
                                       @disabled(! $canEditSupplier) class="w-full rounded-xl border px-3 py-2 bg-white">
                            </div>

                            <div>
                                <label class="block font-semibold text-slate-700 mb-1">Incoterms / No. RFQ</label>
                                <div class="grid grid-cols-2 gap-1.5">
                                    <input type="text" name="incoterms" value="{{ old('incoterms', $selectedPr->incoterms ?? '') }}"
                                           @disabled(! $canEditSupplier) placeholder="FOB/CIF"
                                           class="w-full rounded-xl border px-2.5 py-2 bg-white">
                                    <input type="text" name="quotation_ref" value="{{ old('quotation_ref', $selectedPr->quotation_ref ?? '') }}"
                                           @disabled(! $canEditSupplier) placeholder="RFQ-..."
                                           class="w-full rounded-xl border px-2.5 py-2 bg-white">
                                </div>
                            </div>
                        </div>

                        <div class="overflow-x-auto rounded-xl border bg-white">
                            <table class="w-full text-left text-[11px]">
                                <thead class="bg-slate-900 text-slate-200 uppercase text-[10px]">
                                    <tr>
                                        <th class="px-3 py-2">Item</th>
                                        <th class="px-3 py-2 text-right">Qty PR</th>
                                        <th class="px-3 py-2">Supplier Baris (Split)</th>
                                        <th class="px-3 py-2 text-right">Harga</th>
                                        <th class="px-3 py-2 text-right">Disc %</th>
                                        <th class="px-3 py-2 text-right">PPN %</th>
                                        <th class="px-3 py-2 text-right">Lead (Hari)</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    @foreach ($selectedPr->items as $row)
                                        @php
                                            $rowSupId = (int) ($row->supplier_id ?? $selectedSupplierId);
                                            $rowPrice = (float) ($row->unit_price ?? $row->estimated_unit_price ?? 0);
                                        @endphp
                                        <tr>
                                            <td class="px-3 py-2 font-mono">
                                                <strong>{{ $row->item?->sku }}</strong>
                                                <span class="text-slate-600">· {{ $row->item?->name }}</span>
                                            </td>
                                            <td class="px-3 py-2 text-right font-mono font-bold">{{ number_format((float) $row->qty_requested, 2) }}</td>
                                            <td class="px-3 py-2">
                                                <select name="items[{{ $row->id }}][supplier_id]" @disabled(! $canEditSupplier) class="rounded-lg border px-2 py-1 bg-white w-40">
                                                    <option value="">Ikut Header</option>
                                                    @foreach ($suppliers as $sup)
                                                        <option value="{{ $sup->id }}" @selected($rowSupId === (int) $sup->id)>{{ $sup->name }}</option>
                                                    @endforeach
                                                </select>
                                            </td>
                                            <td class="px-3 py-2 text-right">
                                                <input type="number" step="0.01" min="0" name="items[{{ $row->id }}][unit_price]"
                                                       value="{{ old("items.{$row->id}.unit_price", $rowPrice) }}"
                                                       @disabled(! $canEditSupplier) class="w-24 rounded-lg border px-2 py-1 text-right font-mono">
                                            </td>
                                            <td class="px-3 py-2 text-right">
                                                <input type="number" step="0.01" min="0" max="100" name="items[{{ $row->id }}][discount_pct]"
                                                       value="{{ old("items.{$row->id}.discount_pct", $row->discount_pct ?? 0) }}"
                                                       @disabled(! $canEditSupplier) class="w-16 rounded-lg border px-2 py-1 text-right font-mono">
                                            </td>
                                            <td class="px-3 py-2 text-right">
                                                <input type="number" step="0.01" min="0" max="100" name="items[{{ $row->id }}][tax_rate]"
                                                       value="{{ old("items.{$row->id}.tax_rate", $row->tax_rate ?? 0) }}"
                                                       @disabled(! $canEditSupplier) class="w-16 rounded-lg border px-2 py-1 text-right font-mono">
                                            </td>
                                            <td class="px-3 py-2 text-right">
                                                <input type="number" min="0" max="365" name="items[{{ $row->id }}][lead_time_days]"
                                                       value="{{ old("items.{$row->id}.lead_time_days", $row->lead_time_days ?? '') }}"
                                                       @disabled(! $canEditSupplier) class="w-16 rounded-lg border px-2 py-1 text-right font-mono">
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        @if ($canEditSupplier)
                            <div class="flex justify-end">
                                <button type="submit" class="px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold">
                                    Simpan Pilihan Supplier, Pembelian &amp; Harga
                                </button>
                            </div>
                        @endif
                    </form>
                </div>
            @else
                <div class="bg-white rounded-2xl border p-8 text-center text-xs text-slate-400">
                    Pilih pengajuan PR di sebelah kiri untuk melihat detail.
                </div>
            @endif
        </div>
    </div>

    {{-- Modal Reject --}}
    @if ($selectedPr && $abilities['reject'])
        <template x-teleport="body">
            <div x-cloak x-show="rejectOpen" @keydown.escape.window="rejectOpen = false" class="fixed inset-0 z-50 bg-slate-950/60 flex items-center justify-center p-4">
                <div @click.outside="rejectOpen = false" class="bg-white rounded-2xl border max-w-md w-full p-5 space-y-3 text-xs shadow-2xl">
                    <h3 class="font-bold text-slate-900">Tolak / Minta Revisi {{ $selectedPr->pr_number }}</h3>
                    <form action="{{ route('purchasing.pr.reject', $selectedPr) }}" method="POST" class="space-y-3">
                        @csrf
                        <textarea name="rejection_reason" rows="3" required class="w-full rounded-xl border px-3 py-2" placeholder="Alasan penolakan..."></textarea>
                        <div class="flex justify-end gap-2">
                            <button type="button" @click="rejectOpen = false" class="px-3 py-1.5 rounded-xl border">Batal</button>
                            <button type="submit" class="px-4 py-1.5 rounded-xl bg-rose-600 text-white font-bold hover:bg-rose-700">Kirim Reject</button>
                        </div>
                    </form>
                </div>
            </div>
        </template>
    @endif
</div>
@endsection