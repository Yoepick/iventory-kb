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
            @foreach (['ALL' => 'Semua', 'DRAFT' => 'Draft', 'PENDING_APPROVAL' => 'Pending APV', 'APPROVED' => 'Approved', 'REJECTED' => 'Rejected', 'DELIVERED' => 'Delivered'] as $k => $lbl)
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
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold {{ match($o->status) {
                                    'APPROVED' => 'bg-emerald-100 text-emerald-800',
                                    'PENDING_APPROVAL' => 'bg-amber-100 text-amber-800',
                                    'REJECTED', 'CANCELLED' => 'bg-rose-100 text-rose-800',
                                    default => 'bg-slate-100 text-slate-700',
                                } }}">{{ $o->status }}</span>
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
                               @if (in_array($o->status, ['DRAFT', 'REJECTED'], true))
                                @if ($abilities['update'] ?? false)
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

                                @if (($abilities['create'] ?? false) || ($abilities['update'] ?? false))
                                    <form action="{{ route('marketing.sales-orders.submit', $o) }}" method="POST" class="inline">
                                        @csrf
                                        <button
                                            type="submit"
                                            class="inline-flex items-center gap-1 px-2 py-1 rounded-lg text-amber-700 bg-amber-50/80 border border-amber-200/80 hover:bg-amber-100 font-semibold transition"
                                        >
                                            <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/>
                                            </svg>
                                            <span>Submit</span>
                                        </button>
                                    </form>
                                @endif
                            @endif

                            @if ($o->status === 'PENDING_APPROVAL')
                                @if ($abilities['approve'] ?? false)
                                    <form action="{{ route('marketing.sales-orders.approve', $o) }}" method="POST" class="inline">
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
                            @endif

                            @if (in_array($o->status, ['APPROVED', 'STOCK_CHECK'], true) && ($abilities['update'] ?? false))
                                <button
                                    type="button"
                                    @click="openRevise({{ $o->id }})"
                                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 font-semibold transition"
                                >
                                    <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                                    </svg>
                                    <span>Revisi</span>
                                </button>
                            @endif

                            @if (! in_array($o->status, ['DELIVERED', 'CANCELLED'], true) && ($abilities['cancel'] ?? false))
                                <form action="{{ route('marketing.sales-orders.cancel', $o) }}" method="POST" class="inline" onsubmit="return confirm('Batalkan SO ini?')">
                                    @csrf
                                    <button
                                        type="submit"
                                        class="inline-flex items-center gap-1 px-2 py-1 rounded-lg text-rose-600 hover:bg-rose-50 font-semibold transition"
                                    >
                                        <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/>
                                        </svg>
                                        <span>Cancel</span>
                                    </button>
                                </form>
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
            <div @click.outside="closeAllModals()" class="bg-white rounded-2xl max-w-4xl w-full overflow-hidden shadow-2xl text-xs my-auto">
                <div class="px-6 py-4 bg-slate-950 text-white font-bold flex justify-between">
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
                        <div class="sm:col-span-2">
                            <label class="font-semibold">Pelanggan</label>
                            <select name="customer_id" x-model="form.customer_id" @change="applyCustomerDefaults()" required class="mt-1 w-full rounded-xl border px-3 py-2 bg-white">
                                <template x-for="c in customers" :key="c.id"><option :value="c.id" x-text="`${c.code} — ${c.name}`"></option></template>
                            </select>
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
                            <span class="font-bold text-slate-800">Item Produk Jadi</span>
                            <button type="button" @click="addItem()" class="px-2.5 py-1 rounded-lg bg-indigo-600 text-white font-semibold">+ Baris Item</button>
                        </div>
                        <template x-for="(row, idx) in form.items" :key="idx">
                            <div class="grid grid-cols-12 gap-2 items-center">
                                <select :name="`items[${idx}][item_id]`" x-model="row.item_id" class="col-span-4 rounded-lg border bg-white px-2 py-1.5"><template x-for="it in items" :key="it.id"><option :value="it.id" x-text="`${it.sku} · ${it.name}`"></option></template></select>
                                <select :name="`items[${idx}][bom_header_id]`" x-model="row.bom_header_id" class="col-span-2 rounded-lg border bg-white px-2 py-1.5"><option value="">BOM Auto</option><template x-for="b in boms" :key="b.id"><option :value="b.id" x-text="b.bom_code"></option></template></select>
                                <select :name="`items[${idx}][unit_id]`" x-model="row.unit_id" class="col-span-1 rounded-lg border bg-white px-2 py-1.5"><template x-for="u in units" :key="u.id"><option :value="u.id" x-text="u.code"></option></template></select>
                                <input type="number" step="0.0001" :name="`items[${idx}][qty_order]`" x-model.number="row.qty_order" class="col-span-2 rounded-lg border bg-white px-2 py-1.5 font-mono" placeholder="Qty">
                                <input type="number" step="0.01" :name="`items[${idx}][unit_price]`" x-model.number="row.unit_price" class="col-span-2 rounded-lg border bg-white px-2 py-1.5 font-mono" placeholder="Harga">
                                <button type="button" @click="removeItem(idx)" class="col-span-1 text-rose-600 font-bold text-center">✕</button>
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
                    <span x-text="`Minta Revisi · ${reviseModal.soNumber}`"></span>
                    <button type="button" @click="closeAllModals()">✕</button>
                </div>
                <form :action="reviseModal.action" method="POST" class="p-5 space-y-3">
                    @csrf
                    <p class="text-slate-600">
                        SO akan dikembalikan ke status <strong>DRAFT</strong> dengan nomor revisi <strong class="text-amber-700">Rev-<span x-text="reviseModal.nextRev"></span></strong> dan notifikasi akan dikirim ke pembuat SO.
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
</div>

<script>
function salesOrderPage(cfg) {
    const dCust = cfg.customers?.[0]?.id ?? '';
    const dItem = cfg.items?.[0]?.id ?? '';
    const dUnit = cfg.units?.[0]?.id ?? '';
    const today = new Date().toISOString().slice(0, 10);

    const emptyForm = () => ({
        so_number: '',
        buyer_po_no: '', customer_id: dCust, currency_code: 'IDR', exchange_rate: 1,
        order_date: today, delivery_date: today, incoterms: 'LOCO', bc_doc_type: 'NON_BC',
        discount_percent: 0, tax_percent: 11, notes: '',
        items: [{ item_id: dItem, bom_header_id: '', unit_id: dUnit, qty_order: 100, unit_price: 0 }],
    });

    return {
        orders: cfg.orders || [], customers: cfg.customers || [], currencies: cfg.currencies || [],
        items: cfg.items || [], units: cfg.units || [], boms: cfg.boms || [], abilities: cfg.abilities || {},
        nextSoNumber: cfg.nextSoNumber || 'SO-AUTO',
        urls: cfg.urls, form: emptyForm(),
        formModal: { open: false, isEdit: false, action: '' },
        detailModal: { open: false, data: null },
        reviseModal: { open: false, action: '', soNumber: '', nextRev: 1 },
        rejectModal: { open: false, action: '' },
        syncModalLock() {
            const anyOpen = this.formModal.open || this.detailModal.open || this.reviseModal.open || this.rejectModal.open;
            window.dispatchEvent(new CustomEvent('inv-modal-toggle', { detail: { open: anyOpen } }));
        },
        closeAllModals() {
            this.formModal.open = false;
            this.detailModal.open = false;
            this.reviseModal.open = false;
            this.rejectModal.open = false;
            this.syncModalLock();
        },
        addItem() { this.form.items.push({ item_id: dItem, bom_header_id: '', unit_id: dUnit, qty_order: 1, unit_price: 0 }); },
        removeItem(i) { if (this.form.items.length > 1) this.form.items.splice(i, 1); },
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
                this.formModal = { open: true, isEdit: true, action: `${this.urls.updateBase}/${o.id}` };
                this.form = { ...emptyForm(), ...o, items: o.items.length ? o.items : emptyForm().items };
            } else {
                this.formModal = { open: true, isEdit: false, action: this.urls.store };
                this.form = emptyForm();
                this.applyCustomerDefaults();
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
            this.closeAllModals();
            this.reviseModal = {
                open: true,
                action: `${this.urls.updateBase}/${o.id}/revise`,
                soNumber: o.so_number,
                nextRev: Number(o.revision_no || 0) + 1,
            };
            this.syncModalLock();
        },
        openReject(id) {
            this.closeAllModals();
            this.rejectModal = { open: true, action: `${this.urls.updateBase}/${id}/reject` };
            this.syncModalLock();
        },
    };
}
</script>
@endsection