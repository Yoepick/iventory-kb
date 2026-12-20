@extends('layouts.app')

@section('title', 'Material Issue Gudang')
@section('page_title', 'Material Issue Gudang')
@section('page_subtitle', 'Pengeluaran Bahan Baku Kawasan Berikat · Direct Issue & Approval Over-Issue Manager Gudang')

@push('styles')
<style>
    .mi-select {
        appearance: none;
        -webkit-appearance: none;
        border: 1px solid rgb(203 213 225 / 0.95);
        background-color: #ffffff;
        background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='14' height='14' viewBox='0 0 20 20' fill='none'%3E%3Cpath d='M5 7.5L10 12.5L15 7.5' stroke='%2364748b' stroke-width='1.75' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E");
        background-repeat: no-repeat;
        background-position: right 0.75rem center;
        background-size: 0.875rem 0.875rem;
        padding-right: 2.25rem;
        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
    }
    .mi-input {
        border: 1px solid rgb(203 213 225 / 0.95);
        background-color: #ffffff;
        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
    }
</style>
@endpush

@section('content')
<div
    class="space-y-5"
    x-data="{
        issueModalOpen: false,
        activeResId: '',
        activeLabel: '',
        activeMaxQty: 0,
        issueQty: '',
        reason: '',
        get isExcess() {
            return Number(this.issueQty || 0) > Number(this.activeMaxQty || 0) + 0.00001;
        },
        openIssue(res) {
            this.activeResId = String(res.id);
            this.activeLabel = res.label;
            this.activeMaxQty = Number(res.qty || 0);
            this.issueQty = this.activeMaxQty > 0 ? String(this.activeMaxQty) : '';
            this.reason = '';
            this.issueModalOpen = true;
            window.dispatchEvent(new CustomEvent('inv-modal-toggle', { detail: { open: true } }));
        },
        closeIssue() {
            this.issueModalOpen = false;
            window.dispatchEvent(new CustomEvent('inv-modal-toggle', { detail: { open: false } }));
        }
    }"
    @keydown.escape.window="if (issueModalOpen) closeIssue()"
>
    {{-- KPI --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        <div class="rounded-2xl bg-white border border-slate-200/90 p-4 shadow-sm">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">WO Menunggu Issue</p>
            <p class="text-2xl font-bold text-indigo-600 mt-1">{{ $stats['ready_wo'] }}</p>
        </div>
        <div class="rounded-2xl bg-white border border-slate-200/90 p-4 shadow-sm">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Approval Over-Issue</p>
            <p class="text-2xl font-bold text-amber-600 mt-1">{{ $stats['pending_approvals'] }}</p>
        </div>
        <div class="rounded-2xl bg-white border border-slate-200/90 p-4 shadow-sm">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Reservasi Aktif</p>
            <p class="text-2xl font-bold text-emerald-600 mt-1">{{ $stats['reserved_lines'] }}</p>
        </div>
        <div class="rounded-2xl bg-white border border-slate-200/90 p-4 shadow-sm">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Sudah Consumed</p>
            <p class="text-2xl font-bold text-slate-900 mt-1">{{ $stats['consumed_lines'] }}</p>
        </div>
    </div>

    {{-- Filter --}}
    <div class="rounded-2xl bg-white border border-slate-200/90 p-4 shadow-sm flex flex-wrap items-center justify-between gap-3">
        <form method="GET" class="flex flex-wrap items-center gap-2">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <select name="wo_status" class="mi-select rounded-xl px-3 py-2 text-xs font-medium text-slate-700">
                <option value="ACTIVE" @selected($woStatus === 'ACTIVE')>Siap Issue &amp; Aktif</option>
                <option value="SCHEDULED" @selected($woStatus === 'SCHEDULED')>SCHEDULED</option>
                <option value="IN_PROGRESS" @selected($woStatus === 'IN_PROGRESS')>IN_PROGRESS</option>
                <option value="COMPLETED" @selected($woStatus === 'COMPLETED')>COMPLETED</option>
                <option value="ALL" @selected($woStatus === 'ALL')>Semua WO</option>
            </select>
            <select name="bc" class="mi-select rounded-xl px-3 py-2 text-xs font-medium text-slate-700">
                <option value="ALL">Semua Dok. BC</option>
                @foreach($bcTypes as $bc)
                    <option value="{{ $bc }}" @selected($bcFilter === $bc)>{{ $bc }}</option>
                @endforeach
            </select>
            <input type="text" name="q" value="{{ $search }}" placeholder="Cari WO, SO, SKU..." class="mi-input rounded-xl px-3 py-2 text-xs w-52">
            <button type="submit" class="px-3.5 py-2 rounded-xl bg-slate-900 text-white text-xs font-semibold hover:bg-slate-800">Filter</button>
        </form>
    </div>

    @if ($errors->any())
        <div class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs text-rose-700">
            {{ $errors->first() }}
        </div>
    @endif

    <div class="grid grid-cols-1 xl:grid-cols-12 gap-5">
        {{-- Antrean WO --}}
        <div class="xl:col-span-5 rounded-2xl bg-white border border-slate-200/90 shadow-sm overflow-hidden">
            <div class="px-4 py-3 border-b border-slate-100 flex items-center justify-between">
                <h2 class="text-sm font-bold text-slate-800">Antrean Work Order</h2>
                <span class="text-xs text-slate-400">{{ $workOrders->total() }} WO</span>
            </div>
            <div class="divide-y divide-slate-100">
                @forelse($workOrders as $wo)
                    @php $isSel = $selectedWo && (int) $selectedWo->id === (int) $wo->id; @endphp
                    <a
                        href="{{ route('warehouse.material-issue.index', array_merge(request()->except('page'), ['wo_id' => $wo->id])) }}"
                        class="block px-4 py-3 transition {{ $isSel ? 'bg-indigo-50/60 border-l-4 border-indigo-600' : 'hover:bg-slate-50' }}"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-mono font-bold text-slate-900">{{ $wo->wo_number }}</span>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $wo->status === 'SCHEDULED' ? 'bg-indigo-100 text-indigo-700' : ($wo->status === 'IN_PROGRESS' ? 'bg-amber-100 text-amber-700' : 'bg-emerald-100 text-emerald-700') }}">{{ $wo->status }}</span>
                        </div>
                        <p class="text-xs text-slate-600 mt-1 truncate">{{ $wo->item_sku }} — {{ $wo->item_name }}</p>
                        <p class="text-[11px] text-slate-400 mt-0.5">SO: {{ $wo->so_number ?? ('#' . $wo->sales_order_id) }} · Qty: {{ number_format((float) $wo->qty_planned, 2) }}</p>
                    </a>
                @empty
                    <div class="p-8 text-center text-xs text-slate-400">Tidak ada WO pada antrean gudang.</div>
                @endforelse
            </div>
            <div class="px-4 py-3 border-t border-slate-100">{{ $workOrders->links() }}</div>
        </div>

        {{-- Kanan: Tabs Reservasi / Approval Over-Issue + Mutasi --}}
        <div class="xl:col-span-7 space-y-5">
            @if ($selectedWo)
                @php
                    $pdfUrl = \Illuminate\Support\Facades\Route::has('warehouse.material-issue.pdf')
                        ? route('warehouse.material-issue.pdf', array_filter([
                            'workOrderId' => $selectedWo->id,
                            'bc' => ($bcFilter !== '' && $bcFilter !== 'ALL') ? $bcFilter : null,
                        ]))
                        : null;
                @endphp
                <div class="rounded-2xl bg-white border border-slate-200/90 shadow-sm overflow-hidden">
                    <div class="px-4 py-3 border-b border-slate-100 flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h3 class="text-sm font-bold text-slate-800">{{ $selectedWo->wo_number }}</h3>
                            <p class="text-[11px] text-slate-500">Kelola reservasi bahan baku &amp; approval over-issue</p>
                        </div>
                        <div class="flex flex-wrap items-center gap-1.5">
                            @if ($pdfUrl)
                                <a
                                    href="{{ $pdfUrl }}"
                                    target="_blank"
                                    rel="noopener"
                                    class="px-3 py-1.5 rounded-xl border border-indigo-200 bg-indigo-50 text-indigo-700 hover:bg-indigo-100 text-xs font-semibold transition inline-flex items-center gap-1"
                                >
                                    <span>Cetak PDF</span>
                                </a>
                            @endif
                            <a href="{{ route('warehouse.material-issue.index', ['wo_id' => $selectedWo->id, 'tab' => 'reservations']) }}" class="px-3 py-1.5 rounded-xl text-xs font-semibold {{ $tab === 'reservations' ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-600' }}">Reservasi</a>
                            <a href="{{ route('warehouse.material-issue.index', ['wo_id' => $selectedWo->id, 'tab' => 'approvals']) }}" class="px-3 py-1.5 rounded-xl text-xs font-semibold {{ $tab === 'approvals' ? 'bg-amber-600 text-white' : 'bg-amber-50 text-amber-700' }}">
                                Approval ({{ $approvalRequests->where('status', 'PENDING')->count() }})
                            </a>
                        </div>
                    </div>

                    @if ($tab === 'reservations')
                        <div class="p-4 divide-y divide-slate-100">
                            @forelse($reservations as $res)
                                @php
                                    $sku = $res->warehouseStock?->item?->sku ?? 'SKU';
                                    $bc = $res->warehouseStock?->bc_doc_type ?? 'BC';
                                    $wh = $res->warehouseStock?->warehouse?->name ?? 'Gudang';
                                    $payload = [
                                        'id'    => $res->id,
                                        'label' => "#{$res->id} · {$sku} ({$bc} · {$wh})",
                                        'qty'   => (float) $res->qty_reserved,
                                    ];
                                @endphp
                                <div class="py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs">
                                    <div class="min-w-0">
                                        <p class="font-semibold text-slate-900">{{ $sku }} <span class="ml-1.5 px-1.5 py-0.5 rounded bg-slate-100 border border-slate-200/80 font-mono text-[10px] text-slate-700">{{ $bc }}</span></p>
                                        <p class="text-[11px] text-slate-500">{{ $wh }} · Sisa Reservasi: <span class="font-mono font-semibold text-slate-800">{{ number_format((float) $res->qty_reserved, 4) }}</span></p>
                                    </div>
                                    <div class="flex items-center gap-2 shrink-0">
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $res->status === 'CONSUMED' ? 'bg-slate-200 text-slate-700' : 'bg-emerald-100 text-emerald-700' }}">{{ $res->status }}</span>
                                        @if($canIssue && $res->status === 'RESERVED' && (float) $res->qty_reserved > 0)
                                            <button
                                                type="button"
                                                @click='openIssue(@json($payload))'
                                                class="px-3 py-1.5 rounded-xl bg-emerald-600 text-white text-xs font-semibold hover:bg-emerald-500 transition"
                                            >
                                                Issue Bahan
                                            </button>
                                        @endif
                                    </div>
                                </div>
                            @empty
                                <p class="py-6 text-center text-xs text-slate-400">Tidak ada reservasi untuk WO ini.</p>
                            @endforelse
                        </div>
                    @else
                        <div class="p-4 divide-y divide-slate-100">
                            @forelse($approvalRequests as $req)
                                <div class="py-3 space-y-2 text-xs">
                                    <div class="flex items-center justify-between gap-2">
                                        <div>
                                            <span class="font-mono font-bold text-slate-900">{{ $req->request_no }}</span>
                                            <span class="ml-2 text-slate-500">Oleh: {{ $req->requester_name ?? 'Admin Gudang' }}</span>
                                        </div>
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ match($req->status) {
                                            'EXECUTED', 'APPROVED' => 'bg-emerald-100 text-emerald-700',
                                            'REJECTED' => 'bg-rose-100 text-rose-700',
                                            default => 'bg-amber-100 text-amber-700'
                                        } }}">{{ $req->status }}</span>
                                    </div>
                                    <p class="text-slate-600 font-mono text-[11px]">
                                        Diminta: {{ number_format((float) $req->requested_qty, 4) }} · Sisa Res: {{ number_format((float) $req->reserved_qty_snapshot, 4) }} · Excess: <strong class="text-amber-700">+{{ number_format((float) $req->excess_qty, 4) }}</strong>
                                    </p>
                                    <p class="text-slate-600">Alasan: {{ $req->reason }}</p>
                                    @if($req->status === 'PENDING' && $canApprove)
                                        <div class="flex flex-wrap items-center gap-2 pt-1">
                                            <form method="POST" action="{{ route('warehouse.material-issue.approve', $req->id) }}" class="flex items-center gap-2">
                                                @csrf
                                                <input type="text" name="notes" placeholder="Catatan approval..." class="mi-input rounded-xl px-2.5 py-1.5 text-xs w-44">
                                                <button type="submit" class="px-3 py-1.5 rounded-xl bg-emerald-600 text-white text-xs font-semibold hover:bg-emerald-500">Approve &amp; Issue</button>
                                            </form>
                                            <form method="POST" action="{{ route('warehouse.material-issue.reject', $req->id) }}">
                                                @csrf
                                                <button type="submit" class="px-3 py-1.5 rounded-xl border border-rose-200 text-rose-600 text-xs font-semibold hover:bg-rose-50">Reject</button>
                                            </form>
                                        </div>
                                    @elseif($req->approval_notes)
                                        <p class="text-[11px] text-slate-400">Catatan Manager ({{ $req->approver_name ?? 'Manager' }}): {{ $req->approval_notes }}</p>
                                    @endif
                                </div>
                            @empty
                                <p class="py-6 text-center text-xs text-slate-400">Belum ada pengajuan over-issue.</p>
                            @endforelse
                        </div>
                    @endif
                </div>

                {{-- Riwayat Mutasi ISSUE_WO --}}
                <div class="rounded-2xl bg-white border border-slate-200/90 shadow-sm p-4 space-y-3">
                    <h3 class="text-sm font-bold text-slate-800">Riwayat Mutasi ISSUE_WO</h3>
                    <div class="divide-y divide-slate-100 text-xs">
                        @forelse($movements as $mv)
                            <div class="py-2.5 flex items-center justify-between gap-3">
                                <div>
                                    <p class="font-semibold text-slate-800">{{ $mv->sku ?? 'SKU' }} <span class="text-[10px] font-mono text-slate-500">({{ $mv->bc_doc_type ?? 'BC' }})</span></p>
                                    <p class="text-[11px] text-slate-500">Saldo: {{ number_format((float) $mv->qty_before, 2) }} → {{ number_format((float) $mv->qty_after, 2) }} · Oleh: {{ $mv->actor_name ?? 'Sistem' }}</p>
                                </div>
                                <span class="font-mono font-bold text-rose-600">{{ number_format((float) $mv->qty_delta, 4) }}</span>
                            </div>
                        @empty
                            <p class="py-4 text-center text-slate-400">Belum ada mutasi ISSUE_WO untuk WO ini.</p>
                        @endforelse
                    </div>
                </div>
            @endif
        </div>
    </div>

    {{-- Modal Issue / Request Over-Issue (Teleport ke body) --}}
    @if ($selectedWo)
        <template x-teleport="body">
            <div
                x-cloak
                x-show="issueModalOpen"
                x-transition.opacity.duration.150ms
                class="fixed inset-0 z-[9999] bg-slate-950/55 backdrop-blur-sm flex items-center justify-center p-4"
                role="dialog"
                aria-modal="true"
            >
                <div @click.outside="closeIssue()" class="bg-white rounded-2xl max-w-md w-full p-5 shadow-2xl border border-slate-200 space-y-4">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <h3 class="text-sm font-bold text-slate-900">Keluarkan Bahan Baku (ISSUE_WO)</h3>
                            <p class="text-[11px] font-mono text-slate-500 mt-0.5">{{ $selectedWo->wo_number }}</p>
                        </div>
                        <button type="button" @click="closeIssue()" class="h-8 w-8 rounded-lg border border-slate-200 text-slate-400 hover:text-slate-700 flex items-center justify-center">✕</button>
                    </div>

                    <form method="POST" action="{{ route('warehouse.material-issue.store', $selectedWo->id) }}" class="space-y-4">
                        @csrf
                        <input type="hidden" name="reservation_id" :value="activeResId">

                        <div class="rounded-xl bg-slate-50 border border-slate-200/80 p-3 text-xs space-y-1">
                            <p class="font-semibold text-slate-800" x-text="activeLabel"></p>
                            <p class="text-slate-500 font-mono">Sisa reservasi: <strong x-text="activeMaxQty.toFixed(4)"></strong></p>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Qty Dikeluarkan</label>
                            <input
                                type="number"
                                step="0.0001"
                                min="0.0001"
                                name="issue_qty"
                                x-model="issueQty"
                                required
                                class="mi-input w-full rounded-xl px-3 py-2 text-xs font-mono"
                            >
                            <p x-show="isExcess" x-cloak class="mt-1.5 text-[11px] font-semibold text-amber-700">
                                Qty melebihi sisa reservasi — akan dikirim sebagai pengajuan Approval Manager Gudang.
                            </p>
                        </div>

                        <div x-show="isExcess" x-cloak>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Alasan Over-Issue (Wajib)</label>
                            <input
                                type="text"
                                name="reason"
                                x-model="reason"
                                :required="isExcess"
                                placeholder="Contoh: Scrap cutting melebihi toleransi..."
                                class="mi-input w-full rounded-xl px-3 py-2 text-xs"
                            >
                        </div>

                        <div class="flex justify-end gap-2 pt-2">
                            <button type="button" @click="closeIssue()" class="px-3.5 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600">Batal</button>
                            <button
                                type="submit"
                                class="px-4 py-2 rounded-xl text-white text-xs font-semibold transition"
                                :class="isExcess ? 'bg-amber-600 hover:bg-amber-500' : 'bg-emerald-600 hover:bg-emerald-500'"
                                x-text="isExcess ? 'Ajukan Approval' : 'Konfirmasi Issue'"
                            ></button>
                        </div>
                    </form>
                </div>
            </div>
        </template>
    @endif
</div>
@endsection