@extends('layouts.app')

@section('title', 'BC Keluar (Outbound)')
@section('page_title', 'BC Keluar (Outbound)')
@section('page_subtitle', 'Pencatatan dokumen pabean keluar (BC 3.0 / BC 2.7 / BC 4.1), approval EXIM, dan release Gate Out')

@section('content')
@php
    $highlightId = (int) request()->query('highlight', 0);
    $jsonFlags = JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP;
@endphp

<div x-data="bcOutboundPage()" @keydown.escape.window="closeModal()" class="space-y-5">
    @if ($errors->any())
        <div class="bg-rose-50 border border-rose-200 text-rose-800 rounded-2xl p-4 text-xs space-y-1">
            <p class="font-bold">Validasi gagal:</p>
            <ul class="list-disc list-inside">
                @foreach ($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-2xl border p-4 shadow-sm">
            <p class="text-[11px] font-bold text-amber-700 uppercase">Draft / Menunggu Approval</p>
            <p class="text-2xl font-extrabold mt-1 text-amber-700">{{ number_format($summary['pending_approval']) }}</p>
        </div>
        <div class="bg-white rounded-2xl border p-4 shadow-sm">
            <p class="text-[11px] font-bold text-indigo-700 uppercase">Approved Siap Gate Out</p>
            <p class="text-2xl font-extrabold mt-1 text-indigo-700">{{ number_format($summary['ready_release']) }}</p>
        </div>
        <div class="bg-white rounded-2xl border p-4 shadow-sm">
            <p class="text-[11px] font-bold text-emerald-700 uppercase">Released Hari Ini</p>
            <p class="text-2xl font-extrabold mt-1 text-emerald-700">{{ number_format($summary['released_today']) }}</p>
        </div>
        <div class="bg-white rounded-2xl border p-4 shadow-sm">
            <p class="text-[11px] font-bold text-slate-700 uppercase">Total Qty Released (Bulan Ini)</p>
            <p class="text-2xl font-extrabold mt-1 text-slate-900 font-mono">{{ number_format($summary['total_qty_month'], 2) }}</p>
        </div>
    </div>

    <div class="bg-white rounded-2xl border p-4 shadow-sm flex flex-wrap items-center justify-between gap-3">
        <form method="GET" class="flex flex-wrap gap-2">
            <select name="status" class="text-xs rounded-xl border px-3 py-2">
                <option value="">Semua Status</option>
                @foreach (['DRAFT', 'SUBMITTED', 'APPROVED', 'RELEASED', 'CANCELLED'] as $st)
                    <option value="{{ $st }}" @selected($status === $st)>{{ $st }}</option>
                @endforeach
            </select>
            <input type="text" name="q" value="{{ $search }}" placeholder="Cari No. BC / Aju / Nopol / Kontainer..." class="text-xs rounded-xl border px-3 py-2 w-64">
            <button type="submit" class="px-4 py-2 rounded-xl bg-slate-900 text-white text-xs font-semibold">Filter</button>
        </form>

        @if ($canCreate)
            <button type="button" @click="openCreate()" class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold">
                + Buat Dokumen BC Keluar
            </button>
        @endif
    </div>

    <div class="bg-white rounded-2xl border shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-950 text-slate-200 uppercase text-[10px]">
                    <tr>
                        <th class="px-4 py-3">No. BC Internal</th>
                        <th class="px-4 py-3">Dokumen Pabean</th>
                        <th class="px-4 py-3">Surat Jalan / Tujuan</th>
                        <th class="px-4 py-3">Armada / Kontainer</th>
                        <th class="px-4 py-3 text-right">Carton / Qty</th>
                        <th class="px-4 py-3 text-center">Status</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($documents as $doc)
                        @php
                            $badge = match($doc->status) {
                                'RELEASED'  => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                'APPROVED'  => 'bg-indigo-50 text-indigo-700 border-indigo-200',
                                'SUBMITTED' => 'bg-sky-50 text-sky-700 border-sky-200',
                                'CANCELLED' => 'bg-rose-50 text-rose-700 border-rose-200',
                                default     => 'bg-amber-50 text-amber-700 border-amber-200',
                            };
                        @endphp
                        <tr class="hover:bg-indigo-50/40 {{ $highlightId === (int) $doc->id ? 'bg-indigo-50/80 ring-1 ring-inset ring-indigo-300' : '' }}">
                            <td class="px-4 py-3">
                                <p class="font-mono font-bold text-slate-900">{{ $doc->bc_number }}</p>
                                <p class="text-[11px] text-slate-500">{{ $doc->created_at?->format('d/m/Y H:i') }}</p>
                            </td>
                            <td class="px-4 py-3">
                                <p class="font-mono font-semibold text-indigo-700">{{ $doc->bc_doc_type }}</p>
                                <p class="text-[11px] text-slate-600">{{ $doc->bc_doc_number ?: 'Belum terbit' }}</p>
                            </td>
                            <td class="px-4 py-3">
                                <p class="font-mono font-semibold">{{ $doc->deliveryOrder?->delivery_number ?? '-' }}</p>
                                <p class="text-[11px] text-slate-500">{{ $doc->destination_name ?: '-' }}</p>
                            </td>
                            <td class="px-4 py-3 font-mono">
                                <p>{{ $doc->vehicle_no ?: '-' }}</p>
                                <p class="text-[11px] text-slate-500">{{ $doc->container_no ?: '-' }}</p>
                            </td>
                            <td class="px-4 py-3 text-right font-mono">
                                <p class="font-bold">{{ $doc->total_cartons }} CTN</p>
                                <p class="text-[11px] text-emerald-700">{{ number_format((float) $doc->total_qty, 2) }}</p>
                            </td>
                            <td class="px-4 py-3 text-center">
                                <span class="px-2.5 py-0.5 rounded-full border text-[10px] font-bold {{ $badge }}">{{ $doc->status }}</span>
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap space-x-1">
                                <a href="{{ route('customs.outbound.pdf', $doc) }}" target="_blank" rel="noopener noreferrer"
                                   class="inline-flex px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 border text-slate-700 font-semibold">PDF</a>
                                @if (in_array($doc->status, ['DRAFT', 'SUBMITTED'], true) && $canApprove)
                                    <form action="{{ route('customs.outbound.approve', $doc) }}" method="POST" class="inline">
                                        @csrf
                                        <button type="submit" class="px-2.5 py-1 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white font-semibold">Approve</button>
                                    </form>
                                @endif
                                @if ($doc->status === 'APPROVED' && $canRelease)
                                    <form action="{{ route('customs.outbound.release', $doc) }}" method="POST" class="inline"
                                          onsubmit="return confirm('Release / Gate Out {{ $doc->bc_number }}?');">
                                        @csrf
                                        <button type="submit" class="px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-semibold">Gate Out</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-4 py-8 text-center text-slate-400">Belum ada dokumen BC Keluar.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t">{{ $documents->links() }}</div>
    </div>

    {{-- Modal Create BC Outbound --}}
    <template x-teleport="body">
        <div x-cloak x-show="modalOpen" class="inv-modal-backdrop flex items-center justify-center p-4 overflow-y-auto">
            <div @click.outside="closeModal()" class="bg-white rounded-2xl max-w-xl w-full shadow-2xl overflow-hidden text-xs my-auto">
                <div class="px-6 py-4 bg-slate-950 text-white font-bold flex justify-between items-center">
                    <span>Buat Dokumen BC Keluar</span>
                    <button type="button" @click="closeModal()">✕</button>
                </div>
                <form action="{{ route('customs.outbound.store') }}" method="POST" class="p-6 space-y-4">
                    @csrf
                    <div>
                        <label class="font-semibold">Surat Jalan (Delivery Order)</label>
                        <select name="delivery_order_id" required class="mt-1 w-full rounded-xl border px-3 py-2">
                            <option value="">-- Pilih Surat Jalan --</option>
                            @foreach ($eligibleDeliveries as $do)
                                <option value="{{ $do->id }}">
                                    {{ $do->delivery_number }} · {{ $do->salesOrder?->so_number ?? '-' }} · {{ $do->total_cartons }} CTN ({{ number_format((float) $do->total_qty, 2) }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label class="font-semibold">Jenis Dok. BC</label>
                            <select name="bc_doc_type" class="mt-1 w-full rounded-xl border px-3 py-2">
                                @foreach (['BC30', 'BC27', 'BC41', 'BC25', 'NON_BC'] as $t)
                                    <option value="{{ $t }}">{{ $t }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="font-semibold">No. Dok. BC / Aju</label>
                            <input type="text" name="bc_doc_number" class="mt-1 w-full rounded-xl border px-3 py-2 font-mono">
                        </div>
                        <div>
                            <label class="font-semibold">Tgl Dok. BC</label>
                            <input type="date" name="bc_doc_date" value="{{ now()->format('Y-m-d') }}" class="mt-1 w-full rounded-xl border px-3 py-2">
                        </div>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label class="font-semibold">Tipe Tujuan</label>
                            <select name="destination_type" class="mt-1 w-full rounded-xl border px-3 py-2">
                                <option value="EXPORT">EXPORT</option>
                                <option value="KB_TO_KB">KB_TO_KB</option>
                                <option value="DOMESTIC">DOMESTIC</option>
                            </select>
                        </div>
                        <div>
                            <label class="font-semibold">No. Kontainer</label>
                            <input type="text" name="container_no" class="mt-1 w-full rounded-xl border px-3 py-2 font-mono">
                        </div>
                        <div>
                            <label class="font-semibold">No. Segel (Seal)</label>
                            <input type="text" name="seal_no" class="mt-1 w-full rounded-xl border px-3 py-2 font-mono">
                        </div>
                    </div>
                    <div>
                        <label class="font-semibold">Tujuan / Pelabuhan</label>
                        <input type="text" name="destination_name" class="mt-1 w-full rounded-xl border px-3 py-2">
                    </div>
                    <div>
                        <label class="font-semibold">Catatan</label>
                        <textarea name="notes" rows="2" class="mt-1 w-full rounded-xl border px-3 py-2"></textarea>
                    </div>
                    <label class="flex items-center gap-2 text-indigo-700 font-semibold">
                        <input type="checkbox" name="submit_now" value="1" checked class="rounded">
                        <span>Langsung Submit &amp; kirim notifikasi approval EXIM</span>
                    </label>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="closeModal()" class="px-4 py-2 rounded-xl border">Batal</button>
                        <button type="submit" class="px-5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-semibold">Simpan Dokumen</button>
                    </div>
                </form>
            </div>
        </div>
    </template>
</div>

<script>
function bcOutboundPage() {
    return {
        modalOpen: false,
        openCreate() {
            this.modalOpen = true;
            window.dispatchEvent(new CustomEvent('inv-modal-toggle', { detail: { open: true } }));
        },
        closeModal() {
            if (!this.modalOpen) return;
            this.modalOpen = false;
            window.dispatchEvent(new CustomEvent('inv-modal-toggle', { detail: { open: false } }));
        },
    };
}
</script>
@endsection