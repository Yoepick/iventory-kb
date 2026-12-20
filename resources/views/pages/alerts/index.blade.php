@extends('layouts.app')

@section('title', 'Pusat Notifikasi')
@section('page_title', 'Pusat Notifikasi')
@section('page_subtitle', 'Seluruh riwayat & antrean notifikasi workflow untuk akun Anda')

@section('content')
<div
    class="space-y-5"
    x-data="{
        selectedId: null,
        selectedItem: null,
        openDetail(item) {
            this.selectedItem = item;
            this.selectedId = item.id;
            window.dispatchEvent(new CustomEvent('inv-modal-toggle', { detail: { open: true } }));
        },
        closeDetail() {
            this.selectedId = null;
            this.selectedItem = null;
            window.dispatchEvent(new CustomEvent('inv-modal-toggle', { detail: { open: false } }));
        },
        async markSingleRead(id, redirectUrl = '') {
            const token = document.querySelector('meta[name=\'csrf-token\']')?.content || '';
            try {
                const res = await fetch(`{{ url('/alerts') }}/${encodeURIComponent(id)}/read`, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': token,
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                });
                if (res.ok) {
                    window.dispatchEvent(new CustomEvent('inv-alerts-refresh'));
                    if (redirectUrl && (redirectUrl.startsWith('/') || redirectUrl.startsWith(window.location.origin))) {
                        window.location.href = redirectUrl;
                        return;
                    }
                    window.location.reload();
                }
            } catch (_) {}
        }
    }"
>
    {{-- Ringkasan --}}
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
        <a href="{{ route('alerts.index', ['state' => 'all']) }}" class="rounded-2xl bg-white border p-4 shadow-sm transition {{ $state === 'all' ? 'border-indigo-500 ring-2 ring-indigo-500/15' : 'border-slate-200/80 hover:border-slate-300' }}">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Total</p>
            <p class="text-2xl font-bold text-slate-900 mt-1">{{ $counts['all'] }}</p>
        </a>
        <a href="{{ route('alerts.index', ['state' => 'unread']) }}" class="rounded-2xl bg-white border p-4 shadow-sm transition {{ $state === 'unread' ? 'border-indigo-500 ring-2 ring-indigo-500/15' : 'border-slate-200/80 hover:border-slate-300' }}">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Belum Dibaca</p>
            <p class="text-2xl font-bold text-indigo-600 mt-1">{{ $counts['unread'] }}</p>
        </a>
        <a href="{{ route('alerts.index', ['state' => 'read']) }}" class="rounded-2xl bg-white border p-4 shadow-sm transition {{ $state === 'read' ? 'border-indigo-500 ring-2 ring-indigo-500/15' : 'border-slate-200/80 hover:border-slate-300' }}">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Sudah Dibaca</p>
            <p class="text-2xl font-bold text-emerald-600 mt-1">{{ $counts['read'] }}</p>
        </a>
        <a href="{{ route('alerts.index', ['state' => 'unread', 'severity' => 'warning']) }}" class="rounded-2xl bg-white border p-4 shadow-sm transition {{ $severity === 'warning' ? 'border-amber-500 ring-2 ring-amber-500/15' : 'border-slate-200/80 hover:border-slate-300' }}">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Warning Aktif</p>
            <p class="text-2xl font-bold text-amber-600 mt-1">{{ $counts['warning'] }}</p>
        </a>
        <a href="{{ route('alerts.index', ['state' => 'unread', 'severity' => 'danger']) }}" class="rounded-2xl bg-white border p-4 shadow-sm transition {{ $severity === 'danger' ? 'border-rose-500 ring-2 ring-rose-500/15' : 'border-slate-200/80 hover:border-slate-300' }}">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Danger Aktif</p>
            <p class="text-2xl font-bold text-rose-600 mt-1">{{ $counts['danger'] }}</p>
        </a>
    </div>

    {{-- Filter & Aksi Massal --}}
    <div class="rounded-2xl bg-white border border-slate-200/80 p-4 shadow-sm flex flex-wrap items-center justify-between gap-3">
        <form method="GET" class="flex flex-wrap items-center gap-2">
            <select name="state" class="rounded-xl border-slate-200 text-xs font-medium text-slate-700">
                <option value="all" @selected($state === 'all')>Semua Status</option>
                <option value="unread" @selected($state === 'unread')>Belum Dibaca</option>
                <option value="read" @selected($state === 'read')>Sudah Dibaca</option>
            </select>
            <select name="module" class="rounded-xl border-slate-200 text-xs font-medium text-slate-700">
                <option value="ALL">Semua Modul</option>
                @foreach($modules as $mod)
                    <option value="{{ $mod }}" @selected($module === $mod)>{{ $mod }}</option>
                @endforeach
            </select>
            <select name="severity" class="rounded-xl border-slate-200 text-xs font-medium text-slate-700">
                <option value="all">Semua Severity</option>
                @foreach(['info', 'success', 'warning', 'danger'] as $sev)
                    <option value="{{ $sev }}" @selected($severity === $sev)>{{ strtoupper($sev) }}</option>
                @endforeach
            </select>
            <input type="text" name="q" value="{{ $search }}" placeholder="Cari judul, pesan, event..." class="rounded-xl border-slate-200 text-xs w-56">
            <button type="submit" class="px-3.5 py-2 rounded-xl bg-slate-900 text-white text-xs font-semibold hover:bg-slate-800 transition">Terapkan</button>
            @if($state !== 'all' || ($module !== '' && $module !== 'ALL') || ($severity !== '' && $severity !== 'all') || $search !== '')
                <a href="{{ route('alerts.index') }}" class="px-3 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600 hover:bg-slate-50">Reset</a>
            @endif
        </form>

        @if($counts['unread'] > 0)
            <form method="POST" action="{{ route('alerts.read-all') }}">
                @csrf
                <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 text-white text-xs font-semibold hover:bg-indigo-500 shadow-sm shadow-indigo-600/20 transition">
                    Tandai Semua Dibaca ({{ $counts['unread'] }})
                </button>
            </form>
        @endif
    </div>

    {{-- Daftar Notifikasi --}}
    <div class="rounded-2xl bg-white border border-slate-200/80 shadow-sm overflow-hidden divide-y divide-slate-100">
        @forelse($alerts as $row)
            @php
                $isUnread = empty($row->read_at);
                $sev = strtolower((string) ($row->severity ?? 'info'));
                $payload = [
                    'id'         => $row->id,
                    'title'      => $row->title,
                    'message'    => $row->message,
                    'module'     => strtoupper((string) ($row->module ?? '')),
                    'event_type' => $row->event_type ?? '',
                    'severity'   => $sev,
                    'action_url' => $row->action_url ?? '',
                    'read_at'    => $row->read_at,
                    'created_at' => $row->created_at,
                    'meta'       => $row->meta ?? null,
                ];
            @endphp
            <div class="px-5 py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3 transition {{ $isUnread ? 'bg-indigo-50/35 hover:bg-indigo-50/60' : 'hover:bg-slate-50/70' }}">
                <div class="flex items-start gap-3 min-w-0 flex-1">
                    <span class="mt-1.5 h-2.5 w-2.5 rounded-full shrink-0 {{ $isUnread ? match($sev) {
                        'danger' => 'bg-rose-500',
                        'warning' => 'bg-amber-400',
                        'success' => 'bg-emerald-500',
                        default => 'bg-indigo-500',
                    } : 'bg-slate-300' }}"></span>

                    <div class="min-w-0 flex-1 space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <p class="text-sm font-bold text-slate-900">{{ $row->title }}</p>
                            @if($row->module)
                                <span class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 text-[10px] font-mono uppercase">{{ $row->module }}</span>
                            @endif
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase {{ match($sev) {
                                'danger' => 'bg-rose-100 text-rose-700',
                                'warning' => 'bg-amber-100 text-amber-700',
                                'success' => 'bg-emerald-100 text-emerald-700',
                                default => 'bg-indigo-100 text-indigo-700',
                            } }}">{{ $sev }}</span>
                            @if($isUnread)
                                <span class="px-2 py-0.5 rounded-full bg-indigo-600 text-white text-[10px] font-semibold">BARU</span>
                            @endif
                        </div>
                        <p class="text-xs text-slate-600 leading-relaxed">{{ $row->message }}</p>
                        <p class="text-[11px] text-slate-400 font-mono">
                            {{ $row->created_at }}
                            @if($row->read_at) · Dibaca: {{ $row->read_at }} @endif
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-2 shrink-0">
                    <button
                        type="button"
                        @click='openDetail(@json($payload))'
                        class="px-3 py-1.5 rounded-xl border border-slate-200 text-xs font-semibold text-slate-700 hover:bg-slate-100 transition"
                    >
                        Detail
                    </button>

                    @if($isUnread)
                        <button
                            type="button"
                            @click="markSingleRead({{ $row->id }}, @js($row->action_url ?? ''))"
                            class="px-3 py-1.5 rounded-xl bg-indigo-600 text-white text-xs font-semibold hover:bg-indigo-500 transition"
                        >
                            {{ !empty($row->action_url) ? 'Buka & Baca' : 'Tandai Dibaca' }}
                        </button>
                    @elseif(!empty($row->action_url))
                        <a href="{{ $row->action_url }}" class="px-3 py-1.5 rounded-xl bg-slate-900 text-white text-xs font-semibold hover:bg-slate-800 transition">
                            Buka Modul
                        </a>
                    @endif
                </div>
            </div>
        @empty
            <div class="p-12 text-center text-xs text-slate-400">
                Tidak ada notifikasi yang cocok dengan filter akun Anda.
            </div>
        @endforelse
    </div>

    <div>
        {{ $alerts->links() }}
    </div>

    {{-- Modal Detail Notifikasi --}}
    <div x-cloak x-show="selectedId !== null" class="inv-modal-backdrop flex items-center justify-center p-4">
        <div @click.outside="closeDetail()" class="bg-white rounded-2xl max-w-lg w-full p-5 shadow-2xl border border-slate-200 space-y-4">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <p class="text-[10px] font-mono uppercase text-slate-400" x-text="`${selectedItem?.module || 'SYSTEM'} · ${selectedItem?.event_type || ''}`"></p>
                    <h3 class="text-base font-bold text-slate-900 mt-0.5" x-text="selectedItem?.title"></h3>
                </div>
                <button type="button" @click="closeDetail()" class="text-slate-400 hover:text-slate-700">✕</button>
            </div>
            <p class="text-xs text-slate-700 leading-relaxed whitespace-pre-line" x-text="selectedItem?.message"></p>
            <template x-if="selectedItem?.meta">
                <pre class="rounded-xl bg-slate-950 text-slate-200 p-3 text-[11px] overflow-x-auto" x-text="typeof selectedItem.meta === 'string' ? selectedItem.meta : JSON.stringify(selectedItem.meta, null, 2)"></pre>
            </template>
            <div class="flex items-center justify-end gap-2 pt-2">
                <button type="button" @click="closeDetail()" class="px-3.5 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600">Tutup</button>
                <template x-if="selectedItem && !selectedItem.read_at">
                    <button type="button" @click="markSingleRead(selectedItem.id, selectedItem.action_url || '')" class="px-4 py-2 rounded-xl bg-indigo-600 text-white text-xs font-semibold hover:bg-indigo-500">
                        Tandai Dibaca
                    </button>
                </template>
            </div>
        </div>
    </div>
</div>
@endsection