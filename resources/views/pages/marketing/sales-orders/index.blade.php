@extends('layouts.app')

@section('title', 'Sales Order (Marketing)')
@section('page_title', 'Sales Order (SO)')
@section('page_subtitle', 'Input PO Buyer, No. SO otomatis/manual, kalkulasi otomatis, approval bertingkat & handoff ke PPIC')

@section('content')
@php
    $payloadOrders = $orders->getCollection()->map(fn ($o) => [
        'id' => $o->id,
        'so_number' => $o->so_number,
        'buyer_po_no' => $o->buyer_po_no,
        'customer_id' => $o->customer_id,
        'customer_name' => $o->customer?->name,
        'currency_code' => $o->currency_code,
        'exchange_rate' => (float) $o->exchange_rate,
        'order_date' => $o->order_date?->format('Y-m-d'),
        'delivery_date' => $o->delivery_date?->format('Y-m-d'),
        'incoterms' => $o->incoterms,
        'bc_doc_type' => $o->bc_doc_type,
        'discount_percent' => (float) $o->discount_percent,
        'tax_percent' => (float) $o->tax_percent,
        'grand_total' => (float) $o->grand_total,
        'status' => $o->status,
        'revision_no' => (int) $o->revision_no,
        'notes' => $o->notes,
        'rejection_reason' => $o->rejection_reason,
        'items' => $o->items->map(fn ($it) => [
            'item_id' => $it->item_id,
            'bom_header_id' => $it->bom_header_id,
            'unit_id' => $it->unit_id,
            'qty_order' => (float) $it->qty_order,
            'unit_price' => (float) $it->unit_price,
            'sku' => $it->item?->sku,
            'name' => $it->item?->name,
            'uom' => $it->unit?->code,
            'line_total' => (float) $it->line_total,
        ])->values(),
        'logs' => $o->logs->map(fn ($l) => [
            'action' => $l->action,
            'note' => $l->note,
            'at' => (string) $l->created_at,
        ])->values(),
    ])->values();

    $canApproveSo = (bool) ($abilities['approve'] ?? false);
    $canUpdateSo = (bool) ($abilities['update'] ?? false);
    $canReviseSo = (bool) ($abilities['revision'] ?? false);
    $hasStockCheckRevRoute = \Illuminate\Support\Facades\Route::has('ppic.stock-check.revision');
    $stockCheckRevTemplate = $hasStockCheckRevRoute
        ? route('ppic.stock-check.revision', ['salesOrder' => '__SO__'])
        : '';

    $blockedCancelStatuses = [
        'STOCK_CHECK',
        'RESERVED',
        'IN_PRODUCTION',
        'PARTIAL_DELIVERED',
        'DELIVERED',
        'CANCELLED',
        'CANCEL_REQUESTED',
    ];
@endphp

<div
    x-data="salesOrderPage({
        orders: @js($payloadOrders),
        customers: @js($customers),
        currencies: @js($currencies),
        items: @js($items),
        units: @js($units),
        boms: @js($boms),
        abilities: @js($abilities),
        nextSoNumber: @js($nextSoNumber ?? 'SO-AUTO'),
        urls: {
            store: @js(route('marketing.sales-orders.store')),
            updateBase: @js(url('/marketing/sales-orders')),
            stockCheckRevTemplate: @js($stockCheckRevTemplate),
        },
    })"
    class="space-y-5"
>
    {{-- KPI --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-2xl border p-4 shadow-sm"><p class="text-[11px] font-bold text-slate-500 uppercase">Total SO</p><p class="text-2xl font-extrabold mt-1">{{ $stats['total'] }}</p></div>
        <div class="bg-white rounded-2xl border p-4 shadow-sm"><p class="text-[11px] font-bold text-amber-700 uppercase">Menunggu Approval</p><p class="text-2xl font-extrabold mt-1 text-amber-700">{{ $stats['pending_approval'] }}</p></div>
        <div class="bg-white rounded-2xl border p-4 shadow-sm"><p class="text-[11px] font-bold text-indigo-700 uppercase">Approved / Proses PPIC</p><p class="text-2xl font-extrabold mt-1 text-indigo-700">{{ $stats['approved_active'] }}</p></div>
        <div class="bg-white rounded-2xl border p-4 shadow-sm"><p class="text-[11px] font-bold text-emerald-700 uppercase">Delivered</p><p class="text-2xl font-extrabold mt-1 text-emerald-700">{{ $stats['delivered'] }}</p></div>
    </div>

    {{-- Filter & CTA --}}
    <form method="GET" class="bg-white rounded-2xl border p-4 shadow-sm flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap gap-1.5">
            @foreach ([
                'ALL' => 'Semua',
                'DRAFT' => 'Draft',
                'PENDING_APPROVAL' => 'Pending APV',
                'PENDING_MKT_APPROVAL' => 'Pending Rev MKT',
                'REVISION_REQUESTED' => 'Revisi Diminta',
                'REVISION_REJECTED' => 'Revisi Ditolak',
                'APPROVED' => 'Approved',
                'STOCK_CHECK' => 'Stock Check',
                'RESERVED' => 'Reserved',
                'IN_PRODUCTION' => 'In Production',
                'READY_TO_SHIP' => 'Ready to Ship',
                'PARTIAL_DELIVERED' => 'Partial Deliv.',
                'REJECTED' => 'Rejected',
                'CANCEL_REQUESTED' => 'Req. Cancel',
                'CANCELLED' => 'Cancelled',
                'DELIVERED' => 'Delivered',
            ] as $k => $lbl)
                <button type="submit" name="status" value="{{ $k }}" class="px-3 py-1.5 rounded-xl text-xs font-semibold {{ $status === $k ? 'bg-slate-950 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}">{{ $lbl }}</button>
            @endforeach
        </div>
        <div class="flex gap-2">
            <input type="text" name="q" value="{{ $search }}" placeholder="Cari SO / PO Buyer / Customer..." class="text-xs rounded-xl border px-3 py-2 w-60">
            <button class="px-3.5 py-2 rounded-xl border text-xs font-semibold">Cari</button>
            @if ($abilities['create'] ?? false)
                <button type="button" @click="openForm()" class="px-4 py-2 rounded-xl bg-gradient-to-r from-indigo-600 to-cyan-600 text-white text-xs font-semibold shadow-sm">+ Buat SO</button>
            @endif
        </div>
    </form>

    {{-- Table --}}
    <div class="bg-white rounded-2xl border shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-950 text-slate-200 uppercase text-[10px]">
                    <tr>
                        <th class="px-4 py-3">SO / PO Buyer</th>
                        <th class="px-4 py-3">Pelanggan</th>
                        <th class="px-4 py-3">BC / Incoterms</th>
                        <th class="px-4 py-3">Delivery</th>
                        <th class="px-4 py-3 text-right">Grand Total</th>
                        <th class="px-4 py-3 text-center">Status</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($orders as $o)
                        @php $soStatus = strtoupper((string) ($o->status ?? '')); @endphp
                        <tr class="hover:bg-indigo-50/40">
                            <td class="px-4 py-3">
                                <p class="font-mono font-bold text-slate-900">
                                    {{ $o->so_number }}
                                    @if($o->revision_no > 0)
                                        <span class="ml-1 px-1.5 py-0.5 rounded bg-indigo-100 text-indigo-700 text-[10px] font-bold">Rev-{{ $o->revision_no }}</span>
                                    @endif
                                </p>
                                <p class="font-mono text-[11px] text-slate-500">PO: {{ $o->buyer_po_no }}</p>
                            </td>
                            <td class="px-4 py-3 font-semibold text-slate-800">{{ $o->customer?->name }}</td>
                            <td class="px-4 py-3 font-mono text-[11px]">{{ $o->bc_doc_type }} · {{ $o->incoterms }}</td>
                            <td class="px-4 py-3 font-mono">{{ $o->delivery_date?->format('d/m/Y') }}</td>
                            <td class="px-4 py-3 text-right font-mono font-bold text-indigo-700">{{ $o->currency_code }} {{ number_format($o->grand_total, 2) }}</td>
                            <td class="px-4 py-3 text-center">
                                <span class="px-2.5 py-0.5 rounded-full border text-[10px] font-bold {{ match($soStatus) {
                                    'APPROVED', 'RESERVED' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                    'DELIVERED' => 'bg-emerald-100 text-emerald-800 border-emerald-300',
                                    'PARTIAL_DELIVERED' => 'bg-teal-50 text-teal-700 border-teal-200',
                                    'READY_TO_SHIP' => 'bg-violet-50 text-violet-700 border-violet-200',
                                    'IN_PRODUCTION' => 'bg-indigo-50 text-indigo-700 border-indigo-200',
                                    'STOCK_CHECK' => 'bg-sky-50 text-sky-700 border-sky-200',
                                    'PENDING_APPROVAL', 'PENDING_MKT_APPROVAL' => 'bg-amber-50 text-amber-700 border-amber-200',
                                    'REVISION_REQUESTED', 'REVISION_REJECTED' => 'bg-orange-50 text-orange-700 border-orange-200',
                                    'REJECTED', 'CANCELLED', 'CANCEL_REQUESTED' => 'bg-rose-50 text-rose-700 border-rose-200',
                                    default => 'bg-slate-100 text-slate-700 border-slate-200',
                                } }}">{{ $soStatus }}</span>
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap space-x-1.5">
                                <a
                                    href="{{ route('marketing.sales-orders.pdf', $o) }}"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    title="Buka & cetak PDF Sales Order"
                                    class="inline-flex items-center gap-1 px-2 py-1 rounded-lg text-slate-700 bg-slate-100/80 border border-slate-200/80 hover:bg-slate-200/80 font-semibold transition"
                                >
                                    <svg class="w-3.5 h-3.5 shrink-0 text-slate-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/>
                                    </svg>
                                    <span>Cetak PDF</span>
                                </a>

                                <button
                                    type="button"
                                    @click="openDetail({{ $o->id }})"
                                    title="Lihat item & riwayat workflow SO"
                                    class="inline-flex items-center gap-1 px-2 py-1 rounded-lg text-cyan-700 bg-cyan-50/80 border border-cyan-200/80 hover:bg-cyan-100 font-semibold transition"
                                >
                                    <svg class="w-3.5 h-3.5 shrink-0 text-cyan-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                    </svg>
                                    <span>Detail</span>
                                </button>

                                @if (in_array($soStatus, ['DRAFT', 'REJECTED', 'REVISION_REQUESTED', 'REVISION_REJECTED'], true))
                                    @if ($canUpdateSo)
                                        <button
                                            type="button"
                                            @click="openForm({{ $o->id }})"
                                            class="inline-flex items-center gap-1 px-2 py-1 rounded-lg text-indigo-600 hover:bg-indigo-50 font-semibold transition"
                                        >
                                            <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                            </svg>
                                            <span>Edit</span>
                                        </button>
                                    @endif

                                    @if (($abilities['create'] ?? false) || $canUpdateSo)
                                        @php
                                            $submitAction = in_array($soStatus, ['REVISION_REQUESTED', 'REVISION_REJECTED'], true) && \Illuminate\Support\Facades\Route::has('marketing.sales-orders.revision.submit')
                                                ? route('marketing.sales-orders.revision.submit', $o)
                                                : route('marketing.sales-orders.submit', $o);
                                        @endphp
                                        <form action="{{ $submitAction }}" method="POST" class="inline">
                                            @csrf
                                            <button
                                                type="submit"
                                                class="inline-flex items-center gap-1 px-2 py-1 rounded-lg text-amber-700 bg-amber-50/80 border border-amber-200/80 hover:bg-amber-100 font-semibold transition"
                                            >
                                                <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/>
                                                </svg>
                                                <span>{{ in_array($soStatus, ['REVISION_REQUESTED', 'REVISION_REJECTED'], true) ? 'Kirim Revisi' : 'Submit' }}</span>
                                            </button>
                                        </form>
                                    @endif
                                @endif

                                @if ($canApproveSo && in_array($soStatus, ['PENDING_APPROVAL', 'PENDING_MKT_APPROVAL'], true))
                                    @php
                                        $approveAction = $soStatus === 'PENDING_MKT_APPROVAL' && \Illuminate\Support\Facades\Route::has('marketing.sales-orders.revision.approve')
                                            ? route('marketing.sales-orders.revision.approve', $o)
                                            : route('marketing.sales-orders.approve', $o);
                                    @endphp
                                    <form action="{{ $approveAction }}" method="POST" class="inline">
                                        @csrf
                                        <button
                                            type="submit"
                                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-semibold shadow-sm shadow-emerald-600/20 transition"
                                        >
                                            <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                            </svg>
                                            <span>Approve</span>
                                        </button>
                                    </form>

                                    <button
                                        type="button"
                                        @click="openReject({{ $o->id }})"
                                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-rose-600 hover:bg-rose-700 text-white font-semibold shadow-sm shadow-rose-600/20 transition"
                                    >
                                        <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                                        </svg>
                                        <span>Reject</span>
                                    </button>

                                    @if ($canReviseSo)
                                        <button
                                            type="button"
                                            @click="openRevise({{ $o->id }})"
                                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-amber-100 hover:bg-amber-200 text-amber-900 border border-amber-300 font-semibold transition"
                                        >
                                            <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                                            </svg>
                                            <span>Revisi</span>
                                        </button>
                                    @endif
                                @elseif ($canReviseSo && in_array($soStatus, ['APPROVED', 'STOCK_CHECK', 'RESERVED'], true))
                                    <button
                                        type="button"
                                        @click="openRevise({{ $o->id }})"
                                        title="{{ $soStatus === 'RESERVED' ? 'Revisi SO akan melepas reservasi stok aktif' : 'Ajukan revisi SO' }}"
                                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 font-semibold transition"
                                    >
                                        <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                                        </svg>
                                        <span>{{ $soStatus === 'RESERVED' ? 'Revisi & Release' : 'Revisi' }}</span>
                                    </button>
                                @endif

                                @if (! in_array($soStatus, $blockedCancelStatuses, true) && ($abilities['cancel'] ?? false))
                                    <button
                                        type="button"
                                        @click="openCancel({{ $o->id }})"
                                        class="inline-flex items-center gap-1 px-2 py-1 rounded-lg text-rose-600 hover:bg-rose-50 font-semibold transition"
                                    >
                                        <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/>
                                        </svg>
                                        <span>Cancel</span>
                                    </button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-4 py-8 text-center text-slate-400">Belum ada Sales Order.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('partials.pagination', ['paginator' => $orders, 'showPerPage' => false])
    </div>

    {{-- Modal Create / Edit SO --}}
    <template x-teleport="body">
        <div x-cloak x-show="formModal.open" class="inv-modal-backdrop flex items-center justify-center p-4 overflow-y-auto">
            <div @click.outside="closeAllModals()" class="bg-white rounded-2xl max-w-4xl w-full overflow-visible shadow-2xl text-xs my-auto">
                <div class="px-6 py-4 bg-slate-950 text-white font-bold flex justify-between rounded-t-2xl">
                    <span x-text="formModal.isEdit ? `Edit Sales Order · ${form.so_number}` : 'Buat Sales Order Baru'"></span>
                    <button type="button" @click="closeAllModals()">✕</button>
                </div>
                <form :action="formModal.action" method="POST" class="p-6 space-y-4">
                    @csrf
                    <template x-if="formModal.isEdit"><input type="hidden" name="_method" value="PUT"></template>

                    <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
                        <div>
                            <label class="font-semibold">No. SO <span class="text-[10px] text-slate-400 font-normal">(Auto jika kosong)</span></label>
                            <input
                                type="text"
                                name="so_number"
                                x-model="form.so_number"
                                :readonly="formModal.isEdit"
                                :placeholder="nextSoNumber"
                                class="mt-1 w-full rounded-xl border px-3 py-2 uppercase font-mono bg-slate-50"
                            >
                        </div>
                        <div>
                            <label class="font-semibold">No. PO Buyer</label>
                            <input type="text" name="buyer_po_no" x-model="form.buyer_po_no" required class="mt-1 w-full rounded-xl border px-3 py-2 uppercase font-mono">
                        </div>

                        {{-- Searchable Combo Box: Pelanggan --}}
                        <div class="sm:col-span-2 relative" @click.outside="customerCombo.open = false">
                            <label class="font-semibold">Pelanggan</label>
                            <input type="hidden" name="customer_id" :value="form.customer_id" required>
                            <div class="relative mt-1">
                                <input
                                    type="text"
                                    x-model="customerCombo.query"
                                    @focus="customerCombo.open = true; filterCustomers()"
                                    @input="customerCombo.open = true; filterCustomers(); syncCustomerExact()"
                                    @keydown.down.prevent="moveCustomer(1)"
                                    @keydown.up.prevent="moveCustomer(-1)"
                                    @keydown.enter.prevent="commitCustomer()"
                                    @keydown.escape="customerCombo.open = false"
                                    placeholder="Ketik kode / nama pelanggan..."
                                    autocomplete="off"
                                    class="w-full rounded-xl border px-3 py-2 pr-8 bg-white"
                                >
                                <button
                                    type="button"
                                    @click="customerCombo.open = !customerCombo.open; if (customerCombo.open) filterCustomers()"
                                    class="absolute inset-y-0 right-0 px-2.5 text-slate-400 hover:text-slate-700 text-[10px]"
                                    tabindex="-1"
                                >▾</button>
                            </div>
                            <div
                                x-cloak
                                x-show="customerCombo.open"
                                x-transition.opacity.duration.100ms
                                class="absolute z-[10010] mt-1 max-h-56 w-full overflow-y-auto rounded-xl border border-slate-200 bg-white shadow-xl divide-y divide-slate-50"
                            >
                                <template x-for="(opt, cIdx) in customerCombo.filtered" :key="'cust-' + opt.value + '-' + cIdx">
                                    <button
                                        type="button"
                                        @mousedown.prevent="selectCustomer(opt)"
                                        @mouseenter="customerCombo.active = cIdx"
                                        class="w-full text-left px-3 py-2 transition truncate"
                                        :class="cIdx === customerCombo.active ? 'bg-indigo-600 text-white' : (opt.value === String(form.customer_id) ? 'bg-indigo-50 text-indigo-900 font-semibold' : 'text-slate-700 hover:bg-slate-50')"
                                        x-text="opt.label"
                                    ></button>
                                </template>
                                <div x-show="customerCombo.filtered.length === 0" class="px-3 py-2.5 text-slate-400 italic">
                                    Pelanggan tidak ditemukan.
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 sm:grid-cols-5 gap-3">
                        <div><label class="font-semibold">Currency</label><select name="currency_code" x-model="form.currency_code" class="mt-1 w-full rounded-xl border px-3 py-2 bg-white font-mono"><template x-for="cur in currencies" :key="cur.code"><option :value="cur.code" x-text="cur.code"></option></template></select></div>
                        <div><label class="font-semibold">Kurs</label><input type="number" step="0.000001" name="exchange_rate" x-model="form.exchange_rate" required class="mt-1 w-full rounded-xl border px-3 py-2 font-mono"></div>
                        <div><label class="font-semibold">Tgl Order</label><input type="date" name="order_date" x-model="form.order_date" required class="mt-1 w-full rounded-xl border px-3 py-2"></div>
                        <div><label class="font-semibold">Target Kirim</label><input type="date" name="delivery_date" x-model="form.delivery_date" required class="mt-1 w-full rounded-xl border px-3 py-2"></div>
                        <div><label class="font-semibold">Incoterms / BC</label>
                            <div class="flex gap-1 mt-1">
                                <select name="incoterms" x-model="form.incoterms" class="w-1/2 rounded-xl border px-2 py-2 bg-white"><option>LOCO</option><option>EXW</option><option>FOB</option><option>CIF</option><option>DDP</option></select>
                                <select name="bc_doc_type" x-model="form.bc_doc_type" class="w-1/2 rounded-xl border px-2 py-2 bg-white"><option>NON_BC</option><option>BC_27</option><option>BC_30</option><option>BC_41</option></select>
                            </div>
                        </div>
                    </div>

                    <div class="border rounded-xl p-3 bg-slate-50 space-y-2">
                        <div class="flex justify-between items-center">
                            <span class="font-bold text-slate-800">Item Produk Jadi (FG / BOM Aktif)</span>
                            <button type="button" @click="addItem()" class="px-2.5 py-1 rounded-lg bg-indigo-600 text-white font-semibold">+ Baris Item</button>
                        </div>
                        <template x-for="(row, idx) in form.items" :key="row._key">
                            <div class="grid grid-cols-12 gap-2 items-start">
                                <div class="col-span-4 relative" @click.outside="row.comboOpen = false">
                                    <input type="hidden" :name="`items[${idx}][item_id]`" :value="row.item_id" required>
                                    <div class="relative">
                                        <input
                                            type="text"
                                            x-model="row.query"
                                            @focus="row.comboOpen = true; filterRow(row)"
                                            @input="row.comboOpen = true; filterRow(row); syncRowExact(row)"
                                            @keydown.down.prevent="moveRow(row, 1)"
                                            @keydown.up.prevent="moveRow(row, -1)"
                                            @keydown.enter.prevent="commitRow(row)"
                                            @keydown.escape="row.comboOpen = false"
                                            placeholder="Ketik SKU / nama item FG..."
                                            autocomplete="off"
                                            class="w-full rounded-lg border bg-white px-2.5 py-1.5 pr-7"
                                        >
                                        <button
                                            type="button"
                                            @click="row.comboOpen = !row.comboOpen; if (row.comboOpen) filterRow(row)"
                                            class="absolute inset-y-0 right-0 px-2 text-slate-400 hover:text-slate-700 text-[10px]"
                                            tabindex="-1"
                                        >▾</button>
                                    </div>
                                    <div
                                        x-cloak
                                        x-show="row.comboOpen"
                                        x-transition.opacity.duration.100ms
                                        class="absolute z-[10010] mt-1 max-h-52 w-full overflow-y-auto rounded-xl border border-slate-200 bg-white shadow-xl divide-y divide-slate-50"
                                    >
                                        <template x-for="(opt, iIdx) in row.filtered" :key="'itm-' + row._key + '-' + opt.value + '-' + iIdx">
                                            <button
                                                type="button"
                                                @mousedown.prevent="selectRowOption(row, opt)"
                                                @mouseenter="row.active = iIdx"
                                                class="w-full text-left px-3 py-1.5 transition truncate"
                                                :class="iIdx === row.active ? 'bg-indigo-600 text-white' : (opt.value === String(row.item_id) ? 'bg-indigo-50 text-indigo-900 font-semibold' : 'text-slate-700 hover:bg-slate-50')"
                                                x-text="opt.label"
                                            ></button>
                                        </template>
                                        <div x-show="row.filtered.length === 0" class="px-3 py-2 text-slate-400 italic">
                                            Item tidak ditemukan.
                                        </div>
                                    </div>
                                </div>

                                <select :name="`items[${idx}][bom_header_id]`" x-model="row.bom_header_id" class="col-span-2 rounded-lg border bg-white px-2 py-1.5"><option value="">BOM Auto</option><template x-for="b in boms" :key="b.id"><option :value="b.id" x-text="b.bom_code"></option></template></select>
                                <select :name="`items[${idx}][unit_id]`" x-model="row.unit_id" class="col-span-1 rounded-lg border bg-white px-2 py-1.5"><template x-for="u in units" :key="u.id"><option :value="u.id" x-text="u.code"></option></template></select>
                                <input type="number" step="0.0001" :name="`items[${idx}][qty_order]`" x-model.number="row.qty_order" class="col-span-2 rounded-lg border bg-white px-2 py-1.5 font-mono" placeholder="Qty">
                                <input type="number" step="0.01" :name="`items[${idx}][unit_price]`" x-model.number="row.unit_price" class="col-span-2 rounded-lg border bg-white px-2 py-1.5 font-mono" placeholder="Harga">
                                <button type="button" @click="removeItem(idx)" class="col-span-1 py-1.5 text-rose-600 font-bold text-center">✕</button>
                            </div>
                        </template>
                    </div>

                    <div>
                        <label class="font-semibold">Catatan</label>
                        <textarea name="notes" rows="2" x-model="form.notes" class="mt-1 w-full rounded-xl border px-3 py-2" placeholder="Catatan tambahan / instruksi pengiriman..."></textarea>
                    </div>

                    <div class="flex flex-wrap items-end justify-between gap-4 bg-slate-50 rounded-xl p-4 border">
                        <div class="flex gap-3">
                            <div><label class="font-semibold">Diskon %</label><input type="number" step="0.01" name="discount_percent" x-model.number="form.discount_percent" class="mt-1 w-24 rounded-lg border bg-white px-2.5 py-1.5 font-mono"></div>
                            <div><label class="font-semibold">PPN %</label><input type="number" step="0.01" name="tax_percent" x-model.number="form.tax_percent" class="mt-1 w-24 rounded-lg border bg-white px-2.5 py-1.5 font-mono"></div>
                        </div>
                        <div class="text-right font-mono space-y-0.5">
                            <p class="text-slate-500">Subtotal: <span x-text="computedTotals().subtotal.toFixed(2)"></span></p>
                            <p class="text-sm font-extrabold text-indigo-700">Grand Total: <span x-text="`${form.currency_code} ${computedTotals().grandTotal.toFixed(2)}`"></span></p>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-3 pt-2">
                        <div class="flex items-center gap-4">
                            <label class="flex items-center gap-1.5"><input type="checkbox" name="submit_now" value="1" class="rounded"><span>Submit Approval</span></label>
                            <template x-if="!formModal.isEdit && abilities.create_approve && abilities.approve">
                                <label class="flex items-center gap-1.5 text-emerald-700 font-semibold"><input type="checkbox" name="direct_approve" value="1" class="rounded"><span>Direct Approve</span></label>
                            </template>
                        </div>
                        <div class="flex gap-2">
                            <button type="button" @click="closeAllModals()" class="px-4 py-2 rounded-xl border">Batal</button>
                            <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 text-white font-semibold">Simpan SO</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </template>

    {{-- Modal Detail & Log --}}
    <template x-teleport="body">
        <div x-cloak x-show="detailModal.open" class="inv-modal-backdrop flex items-center justify-center p-4 overflow-y-auto">
            <div @click.outside="closeAllModals()" class="bg-white rounded-2xl max-w-2xl w-full overflow-hidden shadow-2xl text-xs my-auto">
                <div class="px-6 py-4 bg-slate-950 text-white font-bold flex justify-between">
                    <span x-text="`${detailModal.data?.so_number || ''}${detailModal.data?.revision_no ? ' · Rev-' + detailModal.data.revision_no : ''} · ${detailModal.data?.customer_name || ''}`"></span>
                    <button type="button" @click="closeAllModals()">✕</button>
                </div>
                <div class="p-6 space-y-4" x-if="detailModal.data">
                    <template x-if="detailModal.data.rejection_reason">
                        <div class="rounded-xl border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-amber-900">
                            <span class="font-bold">Catatan Penolakan / Revisi:</span> <span x-text="detailModal.data.rejection_reason"></span>
                        </div>
                    </template>
                    <div class="border rounded-xl overflow-hidden">
                        <table class="w-full text-left">
                            <thead class="bg-slate-50 text-[10px] uppercase"><tr><th class="px-3 py-2">Item</th><th class="px-3 py-2 text-right">Qty</th><th class="px-3 py-2 text-right">Harga</th><th class="px-3 py-2 text-right">Total</th></tr></thead>
                            <tbody class="divide-y">
                                <template x-for="it in detailModal.data.items" :key="it.item_id + it.uom">
                                    <tr><td class="px-3 py-2" x-text="`${it.sku} · ${it.name}`"></td><td class="px-3 py-2 text-right font-mono" x-text="`${it.qty_order} ${it.uom}`"></td><td class="px-3 py-2 text-right font-mono" x-text="it.unit_price"></td><td class="px-3 py-2 text-right font-mono font-bold" x-text="it.line_total"></td></tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                    <div class="space-y-1.5">
                        <p class="font-bold text-slate-700">Riwayat Workflow</p>
                        <template x-for="(lg, i) in detailModal.data.logs" :key="i">
                            <div class="flex justify-between bg-slate-50 rounded-lg px-3 py-2 border">
                                <span><strong x-text="lg.action"></strong> — <span x-text="lg.note"></span></span>
                                <span class="font-mono text-[10px] text-slate-400" x-text="lg.at"></span>
                            </div>
                        </template>
                    </div>
                </div>
            </div>
        </div>
    </template>

    {{-- Modal Revisi SO --}}
    <template x-teleport="body">
        <div x-cloak x-show="reviseModal.open" class="inv-modal-backdrop flex items-center justify-center p-4">
            <div @click.outside="closeAllModals()" class="bg-white rounded-2xl max-w-md w-full overflow-hidden shadow-2xl text-xs">
                <div class="px-5 py-3.5 bg-amber-950 text-white font-bold flex justify-between">
                    <span x-text="`${reviseModal.releasesReservation ? 'Revisi & Release Reservasi' : 'Minta Revisi'} · ${reviseModal.soNumber}`"></span>
                    <button type="button" @click="closeAllModals()">✕</button>
                </div>
                <form :action="reviseModal.action" method="POST" class="p-5 space-y-3">
                    @csrf
                    <p class="text-slate-600" x-show="!reviseModal.releasesReservation">
                        SO akan dikembalikan ke alur revisi dengan nomor <strong class="text-amber-700">Rev-<span x-text="reviseModal.nextRev"></span></strong> dan notifikasi akan dikirim ke tim terkait.
                    </p>
                    <p class="text-amber-900 bg-amber-50 border border-amber-200 rounded-xl px-3 py-2" x-show="reviseModal.releasesReservation">
                        SO berstatus <strong>RESERVED</strong>: pengajuan revisi (<strong class="text-amber-700">Rev-<span x-text="reviseModal.nextRev"></span></strong>) akan melepas reservasi stok aktif otomatis.
                    </p>
                    <div>
                        <label class="font-semibold">Alasan / Catatan Revisi</label>
                        <textarea name="reason" rows="3" required class="mt-1 w-full rounded-xl border px-3 py-2" placeholder="Contoh: Koreksi qty item / sesuaikan target delivery buyer"></textarea>
                    </div>
                    <div class="flex justify-end gap-2">
                        <button type="button" @click="closeAllModals()" class="px-4 py-2 rounded-xl border">Batal</button>
                        <button type="submit" class="px-4 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white font-semibold">Kirim Revisi</button>
                    </div>
                </form>
            </div>
        </div>
    </template>

    {{-- Modal Reject --}}
    <template x-teleport="body">
        <div x-cloak x-show="rejectModal.open" class="inv-modal-backdrop flex items-center justify-center p-4">
            <div @click.outside="closeAllModals()" class="bg-white rounded-2xl max-w-md w-full overflow-hidden shadow-2xl text-xs">
                <div class="px-5 py-3.5 bg-rose-950 text-white font-bold flex justify-between">
                    <span>Tolak Sales Order</span>
                    <button type="button" @click="closeAllModals()">✕</button>
                </div>
                <form :action="rejectModal.action" method="POST" class="p-5 space-y-3">
                    @csrf
                    <label class="font-semibold">Alasan Penolakan</label>
                    <textarea name="reason" rows="3" required class="w-full rounded-xl border px-3 py-2" placeholder="Contoh: Credit limit melebihi batas / harga di bawah HPP"></textarea>
                    <div class="flex justify-end gap-2">
                        <button type="button" @click="closeAllModals()" class="px-4 py-2 rounded-xl border">Batal</button>
                        <button type="submit" class="px-4 py-2 rounded-xl bg-rose-600 text-white font-semibold">Kirim Reject</button>
                    </div>
                </form>
            </div>
        </div>
    </template>

    {{-- Modal Cancel SO --}}
    <template x-teleport="body">
        <div x-cloak x-show="cancelModal.open" class="inv-modal-backdrop flex items-center justify-center p-4">
            <div @click.outside="closeAllModals()" class="bg-white rounded-2xl max-w-md w-full overflow-hidden shadow-2xl text-xs">
                <div class="px-5 py-3.5 bg-slate-950 text-white font-bold flex justify-between">
                    <span x-text="`Batalkan SO · ${cancelModal.soNumber}`"></span>
                    <button type="button" @click="closeAllModals()">✕</button>
                </div>
                <form :action="cancelModal.action" method="POST" class="p-5 space-y-3">
                    @csrf
                    <p class="text-slate-600">
                        Pembatalan SO yang sudah disetujui akan mengajukan approval batal dan memberi tahu tim terkait.
                    </p>
                    <div>
                        <label class="font-semibold">Alasan Pembatalan</label>
                        <textarea name="reason" rows="3" required class="mt-1 w-full rounded-xl border px-3 py-2" placeholder="Contoh: PO buyer dibatalkan / perubahan jadwal produksi"></textarea>
                    </div>
                    <div class="flex justify-end gap-2">
                        <button type="button" @click="closeAllModals()" class="px-4 py-2 rounded-xl border">Batal</button>
                        <button type="submit" class="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white font-semibold">Konfirmasi Cancel</button>
                    </div>
                </form>
            </div>
        </div>
    </template>
</div>

<script>
let soItemUid = 1;

function salesOrderPage(cfg) {
    const customers = Array.isArray(cfg.customers) ? cfg.customers : [];
    const items = Array.isArray(cfg.items) ? cfg.items : [];
    const boms = Array.isArray(cfg.boms) ? cfg.boms : [];
    const dCust = customers[0]?.id ?? '';
    const dItem = items[0]?.id ?? '';
    const dUnit = cfg.units?.[0]?.id ?? '';
    const today = new Date().toISOString().slice(0, 10);

    const customerOptions = customers.map((c) => ({
        value: String(c.id),
        label: `${c.code} — ${c.name}`,
    }));

    const itemOptions = items.map((it) => ({
        value: String(it.id),
        label: `${it.sku} · ${it.name}`,
    }));

    const matchQuery = (label, rawQuery) => {
        const tokens = (rawQuery || '').toLowerCase().trim().split(/\s+/).filter(Boolean);
        if (!tokens.length) return true;
        const hay = label.toLowerCase();
        return tokens.every((t) => hay.includes(t));
    };

    const sortByRelevance = (list, rawQuery) => {
        const q = (rawQuery || '').toLowerCase().trim();
        if (!q) return list;
        return [...list].sort((a, b) => {
            const aStarts = a.label.toLowerCase().startsWith(q) ? 0 : 1;
            const bStarts = b.label.toLowerCase().startsWith(q) ? 0 : 1;
            if (aStarts !== bStarts) return aStarts - bStarts;
            return a.label.localeCompare(b.label);
        });
    };

    const makeItemRow = (row = {}) => {
        const itemId = String(row.item_id ?? dItem ?? '');
        const found = itemOptions.find((o) => o.value === itemId);
        const matchedBom = row.bom_header_id
            ? String(row.bom_header_id)
            : String(boms.find((b) => String(b.finished_item_id) === itemId)?.id ?? '');

        return {
            _key: soItemUid++,
            item_id: itemId,
            query: found ? found.label : (row.sku ? `${row.sku} · ${row.name || ''}` : ''),
            comboOpen: false,
            filtered: itemOptions.slice(0, 50),
            active: 0,
            bom_header_id: matchedBom,
            unit_id: row.unit_id ?? dUnit,
            qty_order: Number(row.qty_order ?? 100),
            unit_price: Number(row.unit_price ?? 0),
        };
    };

    const emptyForm = () => ({
        so_number: '',
        buyer_po_no: '', customer_id: String(dCust), currency_code: 'IDR', exchange_rate: 1,
        order_date: today, delivery_date: today, incoterms: 'LOCO', bc_doc_type: 'NON_BC',
        discount_percent: 0, tax_percent: 11, notes: '',
        items: [makeItemRow({ qty_order: 100, unit_price: 0 })],
    });

    return {
        orders: cfg.orders || [],
        customers,
        customerOptions,
        currencies: cfg.currencies || [],
        items,
        itemOptions,
        units: cfg.units || [],
        boms,
        abilities: cfg.abilities || {},
        nextSoNumber: cfg.nextSoNumber || 'SO-AUTO',
        urls: cfg.urls,
        form: emptyForm(),
        customerCombo: {
            query: customerOptions[0]?.label || '',
            open: false,
            filtered: customerOptions.slice(0, 50),
            active: 0,
        },
        formModal: { open: false, isEdit: false, action: '' },
        detailModal: { open: false, data: null },
        reviseModal: { open: false, action: '', soNumber: '', nextRev: 1, releasesReservation: false },
        rejectModal: { open: false, action: '' },
        cancelModal: { open: false, action: '', soNumber: '' },

        syncModalLock() {
            const anyOpen = this.formModal.open || this.detailModal.open || this.reviseModal.open || this.rejectModal.open || this.cancelModal.open;
            window.dispatchEvent(new CustomEvent('inv-modal-toggle', { detail: { open: anyOpen } }));
        },
        closeAllModals() {
            this.formModal.open = false;
            this.detailModal.open = false;
            this.reviseModal.open = false;
            this.rejectModal.open = false;
            this.cancelModal.open = false;
            this.syncModalLock();
        },
        addItem() {
            this.form.items.push(makeItemRow({ qty_order: 1, unit_price: 0 }));
        },
        removeItem(i) {
            if (this.form.items.length > 1) this.form.items.splice(i, 1);
        },

        filterCustomers() {
            const q = this.customerCombo.query || '';
            const matched = this.customerOptions.filter((o) => matchQuery(o.label, q));
            this.customerCombo.filtered = sortByRelevance(matched, q).slice(0, 50);
            this.customerCombo.active = 0;
        },
        syncCustomerExact() {
            const q = (this.customerCombo.query || '').toLowerCase().trim();
            const exact = this.customerOptions.find((o) => o.label.toLowerCase() === q);
            if (exact) {
                this.form.customer_id = exact.value;
                this.applyCustomerDefaults();
            } else {
                this.form.customer_id = '';
            }
        },
        selectCustomer(opt) {
            this.form.customer_id = opt.value;
            this.customerCombo.query = opt.label;
            this.customerCombo.open = false;
            this.applyCustomerDefaults();
        },
        moveCustomer(delta) {
            if (!this.customerCombo.filtered.length) return;
            this.customerCombo.active = (this.customerCombo.active + delta + this.customerCombo.filtered.length) % this.customerCombo.filtered.length;
        },
        commitCustomer() {
            if (this.customerCombo.open && this.customerCombo.filtered[this.customerCombo.active]) {
                this.selectCustomer(this.customerCombo.filtered[this.customerCombo.active]);
            }
        },

        filterRow(row) {
            const q = row.query || '';
            const matched = this.itemOptions.filter((o) => matchQuery(o.label, q));
            row.filtered = sortByRelevance(matched, q).slice(0, 50);
            row.active = 0;
        },
        syncRowExact(row) {
            const q = (row.query || '').toLowerCase().trim();
            const exact = this.itemOptions.find((o) => o.label.toLowerCase() === q);
            row.item_id = exact ? exact.value : '';
            if (exact) {
                const matchedBom = this.boms.find((b) => String(b.finished_item_id) === String(exact.value));
                row.bom_header_id = matchedBom ? String(matchedBom.id) : '';
            }
        },
        selectRowOption(row, opt) {
            row.item_id = opt.value;
            row.query = opt.label;
            row.comboOpen = false;

            const matchedBom = this.boms.find((b) => String(b.finished_item_id) === String(opt.value));
            row.bom_header_id = matchedBom ? String(matchedBom.id) : '';
        },
        moveRow(row, delta) {
            if (!row.filtered.length) return;
            row.active = (row.active + delta + row.filtered.length) % row.filtered.length;
        },
        commitRow(row) {
            if (row.comboOpen && row.filtered[row.active]) {
                this.selectRowOption(row, row.filtered[row.active]);
            }
        },

        applyCustomerDefaults() {
            const c = this.customers.find(x => Number(x.id) === Number(this.form.customer_id));
            if (!c) return;
            if (c.currency_code) this.form.currency_code = c.currency_code;
            this.form.discount_percent = Number(c.discount_percent || 0);
            if (c.is_bonded_zone) this.form.bc_doc_type = 'BC_27';
        },
        computedTotals() {
            const subtotal = this.form.items.reduce((s, r) => s + (Number(r.qty_order || 0) * Number(r.unit_price || 0)), 0);
            const disc = subtotal * (Number(this.form.discount_percent || 0) / 100);
            const afterDisc = Math.max(0, subtotal - disc);
            const tax = afterDisc * (Number(this.form.tax_percent || 0) / 100);
            return { subtotal, grandTotal: afterDisc + tax };
        },
        openForm(id = null) {
            this.closeAllModals();
            if (id) {
                const o = this.orders.find(x => Number(x.id) === Number(id));
                if (!o) return;
                const mappedItems = (o.items && o.items.length)
                    ? o.items.map((r) => makeItemRow(r))
                    : [makeItemRow({ qty_order: 100, unit_price: 0 })];
                this.formModal = { open: true, isEdit: true, action: `${this.urls.updateBase}/${o.id}` };
                this.form = { ...emptyForm(), ...o, customer_id: String(o.customer_id), items: mappedItems };
                const cOpt = this.customerOptions.find((x) => x.value === String(o.customer_id));
                this.customerCombo.query = cOpt ? cOpt.label : (o.customer_name || '');
            } else {
                this.formModal = { open: true, isEdit: false, action: this.urls.store };
                this.form = emptyForm();
                this.applyCustomerDefaults();
                const cOpt = this.customerOptions.find((x) => x.value === String(this.form.customer_id));
                this.customerCombo.query = cOpt ? cOpt.label : '';
            }
            this.syncModalLock();
        },
        openDetail(id) {
            const o = this.orders.find(x => Number(x.id) === Number(id));
            if (!o) return;
            this.closeAllModals();
            this.detailModal = { open: true, data: o };
            this.syncModalLock();
        },
        openRevise(id) {
            const o = this.orders.find(x => Number(x.id) === Number(id));
            if (!o) return;
            const status = String(o.status || '').toUpperCase();
            const isPostApproval = ['APPROVED', 'STOCK_CHECK', 'RESERVED'].includes(status);
            const action = (isPostApproval && this.urls.stockCheckRevTemplate)
                ? this.urls.stockCheckRevTemplate.replace('__SO__', String(o.id))
                : `${this.urls.updateBase}/${o.id}/revise`;

            this.closeAllModals();
            this.reviseModal = {
                open: true,
                action,
                soNumber: o.so_number,
                nextRev: Number(o.revision_no || 0) + 1,
                releasesReservation: status === 'RESERVED',
            };
            this.syncModalLock();
        },
        openReject(id) {
            const o = this.orders.find(x => Number(x.id) === Number(id));
            const status = String(o?.status || '').toUpperCase();
            const action = status === 'PENDING_MKT_APPROVAL'
                ? `${this.urls.updateBase}/${id}/revision/reject`
                : `${this.urls.updateBase}/${id}/reject`;

            this.closeAllModals();
            this.rejectModal = { open: true, action };
            this.syncModalLock();
        },
        openCancel(id) {
            const o = this.orders.find(x => Number(x.id) === Number(id));
            if (!o) return;
            this.closeAllModals();
            this.cancelModal = {
                open: true,
                action: `${this.urls.updateBase}/${o.id}/cancel`,
                soNumber: o.so_number,
            };
            this.syncModalLock();
        },
    };
}
</script>
@endsection