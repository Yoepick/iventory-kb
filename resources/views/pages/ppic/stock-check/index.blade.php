@extends('layouts.app')

@section('title', 'Cek Stok & Reservasi PPIC')
@section('page_title', 'Cek Stok & Reservasi (STOCK_CHECK)')
@section('page_subtitle', 'Handoff SO APPROVED → STOCK_CHECK, hitung BOM MRP (is_mrp_included = 1), dan reservasi stok')

@section('content')
@php
    $selectedSoCode = $selectedSo
        ? ($selectedSo->so_number ?? $selectedSo->code ?? ('SO-' . $selectedSo->id))
        : null;

    $hasNotesRoute = \Illuminate\Support\Facades\Route::has('ppic.stock-check.notes');
    $hasRevisionRoute = \Illuminate\Support\Facades\Route::has('ppic.stock-check.revision');

    $canNotes = (bool) ($abilities['notes'] ?? ($abilities['handoff'] ?? false));
    $canRevision = (bool) ($abilities['revision'] ?? ($abilities['handoff'] ?? false));
    $isNoteableStatus = $selectedSo && in_array($selectedSo->status, ['APPROVED', 'STOCK_CHECK'], true);
    $isRevisableStatus = $selectedSo && in_array($selectedSo->status, ['APPROVED', 'STOCK_CHECK', 'RESERVED'], true);
@endphp

<div class="space-y-5" x-data="{ notesOpen: false, revisionOpen: false }">
    @if ($errors->any())
        <div class="rounded-2xl bg-rose-50 border border-rose-200 px-4 py-3 text-xs text-rose-700">
            <ul class="list-disc list-inside space-y-0.5">
                @foreach ($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Filter Bar --}}
    <form method="GET" class="bg-white rounded-2xl border p-4 shadow-sm flex flex-wrap items-center gap-3 text-xs">
        <select name="status" class="rounded-xl border px-3 py-2 bg-white font-semibold">
            <option value="ALL" @selected($statusFilter === 'ALL')>Semua Status (APPROVED / STOCK_CHECK / RESERVED)</option>
            <option value="APPROVED" @selected($statusFilter === 'APPROVED')>APPROVED (Siap Handoff)</option>
            <option value="STOCK_CHECK" @selected($statusFilter === 'STOCK_CHECK')>STOCK_CHECK</option>
            <option value="RESERVED" @selected($statusFilter === 'RESERVED')>RESERVED</option>
        </select>
        <input type="text" name="q" value="{{ $search }}" placeholder="Cari kode SO..." class="rounded-xl border px-3 py-2 w-56">
        <button type="submit" class="px-4 py-2 rounded-xl bg-slate-900 text-white font-semibold hover:bg-slate-800">Filter</button>
    </form>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        {{-- Daftar SO --}}
        <div class="lg:col-span-5 bg-white rounded-2xl border shadow-sm overflow-hidden">
            <div class="px-4 py-3 bg-slate-950 text-white text-xs font-bold flex items-center justify-between">
                <span>Antrian Sales Order</span>
                <span class="px-2 py-0.5 rounded-full bg-indigo-500/30 text-indigo-200 text-[10px]">{{ $orders->total() }}</span>
            </div>
            <div class="divide-y divide-slate-100">
                @forelse ($orders as $so)
                    @php
                        $ev = $evaluations[$so->id] ?? ['shortage_lines' => 0, 'total_bom_lines' => 0];
                        $isActive = $selectedSo && (int) $selectedSo->id === (int) $so->id;
                        $soCode = $so->so_number ?? $so->code ?? ('SO-' . $so->id);
                    @endphp
                    <a
                        href="{{ route('ppic.stock-check.index', array_merge(request()->except('page'), ['so_id' => $so->id])) }}"
                        class="block px-4 py-3 text-xs transition {{ $isActive ? 'bg-indigo-50/80 border-l-4 border-indigo-600' : 'hover:bg-slate-50' }}"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-mono font-bold text-slate-900">{{ $soCode }}</span>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold
                                {{ $so->status === 'RESERVED' ? 'bg-emerald-100 text-emerald-800' : ($so->status === 'STOCK_CHECK' ? 'bg-amber-100 text-amber-800' : 'bg-indigo-100 text-indigo-800') }}">
                                {{ $so->status }}
                            </span>
                        </div>
                        <div class="mt-1 flex items-center justify-between text-[11px] text-slate-500">
                            <span>BOM: {{ $ev['total_bom_lines'] }} item</span>
                            <span class="{{ $ev['shortage_lines'] > 0 ? 'text-rose-600 font-semibold' : 'text-emerald-700 font-semibold' }}">
                                {{ $ev['shortage_lines'] > 0 ? "Kurang {$ev['shortage_lines']} item" : 'MRP Cukup' }}
                            </span>
                        </div>
                    </a>
                @empty
                    <div class="p-6 text-center text-xs text-slate-400">Belum ada SO berstatus APPROVED / STOCK_CHECK / RESERVED.</div>
                @endforelse
            </div>
            <div class="p-3 border-t border-slate-100">
                {{ $orders->links() }}
            </div>
        </div>

        {{-- Detail Evaluasi BOM MRP & Aksi --}}
        <div class="lg:col-span-7 space-y-4">
            @if ($selectedSo && $selectedEval)
                <div class="bg-white rounded-2xl border p-5 shadow-sm space-y-4">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <p class="text-[11px] font-bold uppercase text-indigo-600">Evaluasi BOM MRP (is_mrp_included = 1)</p>
                            <h2 class="text-lg font-extrabold text-slate-900">{{ $selectedSoCode }}</h2>
                            <p class="text-xs text-slate-500">Gudang IT, Listrik/Non-Produksi, dan Sparepart otomatis tidak dihitung.</p>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            @if ($canNotes && $isNoteableStatus)
                                <button
                                    type="button"
                                    @if ($hasNotesRoute)
                                        @click="notesOpen = true"
                                    @else
                                        disabled
                                        title="Route ppic.stock-check.notes belum terdaftar"
                                    @endif
                                    class="px-3.5 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-slate-800 text-xs font-bold shadow-sm transition disabled:opacity-50 disabled:cursor-not-allowed"
                                >
                                    Catatan Evaluasi
                                </button>
                            @endif

                            @if ($canRevision && $isRevisableStatus)
                                <button
                                    type="button"
                                    @if ($hasRevisionRoute)
                                        @click="revisionOpen = true"
                                    @else
                                        disabled
                                        title="Route ppic.stock-check.revision belum terdaftar"
                                    @endif
                                    class="px-3.5 py-2 rounded-xl border border-amber-300 bg-amber-50 hover:bg-amber-100 text-amber-900 text-xs font-bold shadow-sm transition disabled:opacity-50 disabled:cursor-not-allowed"
                                >
                                    Minta Revisi SO
                                </button>
                            @endif

                            @if (($abilities['handoff'] ?? false) && $isNoteableStatus)
                                <form action="{{ route('ppic.stock-check.handoff', $selectedSo) }}" method="POST">
                                    @csrf
                                    <button type="submit" class="px-3.5 py-2 rounded-xl bg-amber-500 hover:bg-amber-600 text-slate-950 text-xs font-bold shadow-sm transition">
                                        Handoff → STOCK_CHECK
                                    </button>
                                </form>
                            @endif

                            @if (($abilities['reserve'] ?? false) && $selectedSo->status === 'STOCK_CHECK' && $selectedEval['can_reserve_all'])
                                <form action="{{ route('ppic.stock-check.reserve', $selectedSo) }}" method="POST">
                                    @csrf
                                    <button type="submit" class="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-sm transition">
                                        Reservasi Penuh MRP
                                    </button>
                                </form>
                            @endif
                        </div>
                    </div>

                    {{-- Mini KPI --}}
                    <div class="grid grid-cols-3 gap-3 text-xs">
                        <div class="rounded-xl bg-slate-50 border p-3">
                            <p class="text-[10px] font-bold text-slate-500 uppercase">Total Kebutuhan</p>
                            <p class="text-lg font-extrabold text-slate-900 mt-0.5 tabular-nums">{{ number_format($selectedEval['total_required_qty'], 2) }}</p>
                        </div>
                        <div class="rounded-xl bg-cyan-50/70 border border-cyan-100 p-3">
                            <p class="text-[10px] font-bold text-cyan-800 uppercase">Stok MRP Tersedia</p>
                            <p class="text-lg font-extrabold text-cyan-900 mt-0.5 tabular-nums">{{ number_format($selectedEval['total_available_qty'], 2) }}</p>
                        </div>
                        <div class="rounded-xl {{ $selectedEval['total_shortage_qty'] > 0 ? 'bg-rose-50 border-rose-200' : 'bg-emerald-50 border-emerald-200' }} border p-3">
                            <p class="text-[10px] font-bold uppercase {{ $selectedEval['total_shortage_qty'] > 0 ? 'text-rose-700' : 'text-emerald-700' }}">Shortage</p>
                            <p class="text-lg font-extrabold mt-0.5 tabular-nums {{ $selectedEval['total_shortage_qty'] > 0 ? 'text-rose-700' : 'text-emerald-700' }}">
                                {{ number_format($selectedEval['total_shortage_qty'], 2) }}
                            </p>
                        </div>
                    </div>

                    {{-- Tabel BOM --}}
                    <div class="overflow-x-auto rounded-xl border">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-slate-900 text-slate-200 uppercase text-[10px]">
                                <tr>
                                    <th class="px-3 py-2.5">Material / SKU</th>
                                    <th class="px-3 py-2.5 text-right">Butuh</th>
                                    <th class="px-3 py-2.5 text-right">Avail MRP</th>
                                    <th class="px-3 py-2.5 text-right">Shortage</th>
                                    <th class="px-3 py-2.5">Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @forelse ($selectedEval['lines'] as $line)
                                    <tr>
                                        <td class="px-3 py-2.5">
                                            <p class="font-mono font-bold text-indigo-700">{{ $line['item_sku'] }}</p>
                                            <p class="text-slate-800">{{ $line['item_name'] }}</p>
                                            @if (!empty($line['sources']))
                                                <div class="mt-1 flex flex-wrap gap-1">
                                                    @foreach ($line['sources'] as $src)
                                                        <span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 font-mono text-[10px]">
                                                            {{ $src['warehouse_code'] ?: '-' }} · {{ $src['bc_doc_type'] ?: 'NON_BC' }}: {{ number_format((float) $src['available'], 2) }}
                                                        </span>
                                                    @endforeach
                                                </div>
                                            @endif
                                        </td>
                                        <td class="px-3 py-2.5 text-right font-mono tabular-nums">{{ number_format($line['required_qty'], 2) }}</td>
                                        <td class="px-3 py-2.5 text-right font-mono tabular-nums text-cyan-800">{{ number_format($line['available_qty'], 2) }}</td>
                                        <td class="px-3 py-2.5 text-right font-mono tabular-nums font-bold {{ $line['shortage_qty'] > 0 ? 'text-rose-600' : 'text-emerald-700' }}">
                                            {{ number_format($line['shortage_qty'], 2) }}
                                        </td>
                                        <td class="px-3 py-2.5">
                                            @if ($line['is_enough'])
                                                <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-bold">CUKUP</span>
                                            @else
                                                <span class="px-2 py-0.5 rounded-full bg-rose-100 text-rose-800 text-[10px] font-bold">KURANG (PR)</span>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="px-3 py-6 text-center text-slate-400">Tidak ada baris BOM yang terdeteksi untuk SO ini.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                {{-- Riwayat Handoff & Cek Stok --}}
                <div class="bg-white rounded-2xl border p-5 shadow-sm">
                    <h3 class="text-xs font-extrabold uppercase text-slate-700 mb-3">Log Handoff & Cek Stok</h3>
                    <div class="divide-y divide-slate-100 text-xs">
                        @forelse ($logs as $lg)
                            <div class="py-2.5 flex items-center justify-between gap-3">
                                <div>
                                    <p class="font-semibold text-slate-800">
                                        {{ $lg->status_from }} → <span class="text-indigo-700">{{ $lg->status_to }}</span>
                                        <span class="ml-1 px-1.5 py-0.5 rounded bg-slate-100 font-mono text-[10px]">{{ $lg->outcome }}</span>
                                    </p>
                                    <p class="text-[11px] text-slate-500">{{ $lg->notes }} · oleh {{ $lg->checkedBy?->name ?? 'Sistem' }}</p>
                                </div>
                                <span class="text-[11px] font-mono text-slate-400 whitespace-nowrap">{{ $lg->checked_at?->format('d/m/Y H:i') }}</span>
                            </div>
                        @empty
                            <p class="text-slate-400 text-center py-3">Belum ada log cek stok untuk SO ini.</p>
                        @endforelse
                    </div>
                </div>
            @else
                <div class="bg-white rounded-2xl border p-8 text-center text-xs text-slate-400">
                    Pilih Sales Order di sebelah kiri untuk melihat evaluasi BOM MRP.
                </div>
            @endif
        </div>
    </div>

    {{-- Modal Catatan Evaluasi --}}
    @if ($selectedSo && $canNotes && $isNoteableStatus && $hasNotesRoute)
        <template x-teleport="body">
            <div
                x-cloak
                x-show="notesOpen"
                @keydown.escape.window="notesOpen = false"
                class="fixed inset-0 z-50 bg-slate-950/60 flex items-center justify-center p-4 overflow-y-auto overscroll-contain"
            >
                <div @click.outside="notesOpen = false" class="bg-white rounded-2xl border max-w-md w-full overflow-hidden shadow-2xl">
                    <div class="px-5 py-3.5 bg-slate-950 text-white flex items-center justify-between text-xs font-bold">
                        <span>Catatan Evaluasi · {{ $selectedSoCode }}</span>
                        <button type="button" @click="notesOpen = false" class="text-slate-400 hover:text-white">✕</button>
                    </div>

                    <form action="{{ route('ppic.stock-check.notes', $selectedSo) }}" method="POST" class="p-5 space-y-4 text-xs">
                        @csrf
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Catatan Evaluasi PPIC</label>
                            <textarea name="notes" rows="3" required class="w-full rounded-xl border px-3 py-2" placeholder="Catatan BOM, ketersediaan gudang, atau rencana alokasi...">{{ old('notes') }}</textarea>
                        </div>
                        <div class="flex justify-end gap-2">
                            <button type="button" @click="notesOpen = false" class="px-4 py-2 rounded-xl border text-slate-600 font-semibold">Batal</button>
                            <button type="submit" class="px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-semibold">Simpan Catatan</button>
                        </div>
                    </form>
                </div>
            </div>
        </template>
    @endif

    {{-- Modal Minta Revisi SO --}}
    @if ($selectedSo && $canRevision && $isRevisableStatus && $hasRevisionRoute)
        <template x-teleport="body">
            <div
                x-cloak
                x-show="revisionOpen"
                @keydown.escape.window="revisionOpen = false"
                class="fixed inset-0 z-50 bg-slate-950/60 flex items-center justify-center p-4 overflow-y-auto overscroll-contain"
            >
                <div @click.outside="revisionOpen = false" class="bg-white rounded-2xl border max-w-md w-full overflow-hidden shadow-2xl">
                    <div class="px-5 py-3.5 bg-amber-950 text-white flex items-center justify-between text-xs font-bold">
                        <span>Minta Revisi SO · {{ $selectedSoCode }}</span>
                        <button type="button" @click="revisionOpen = false" class="text-amber-200 hover:text-white">✕</button>
                    </div>

                    <form action="{{ route('ppic.stock-check.revision', $selectedSo) }}" method="POST" class="p-5 space-y-4 text-xs">
                        @csrf
                        <p class="text-[11px] text-slate-600 bg-amber-50 border border-amber-200 rounded-xl px-3 py-2">
                            PPIC tidak mengubah qty SO secara langsung. Jika SO sudah <strong>RESERVED</strong>, reservasi aktif akan dilepas otomatis.
                        </p>
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Alasan Revisi SO</label>
                            <textarea name="reason" rows="3" required class="w-full rounded-xl border px-3 py-2" placeholder="Contoh: Qty item tidak sesuai BOM, perlu konfirmasi ulang buyer...">{{ old('reason') }}</textarea>
                        </div>
                        <div class="flex justify-end gap-2">
                            <button type="button" @click="revisionOpen = false" class="px-4 py-2 rounded-xl border text-slate-600 font-semibold">Batal</button>
                            <button type="submit" class="px-4 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white font-semibold">Kirim Revisi SO</button>
                        </div>
                    </form>
                </div>
            </div>
        </template>
    @endif
</div>
@endsection