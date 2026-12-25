@extends('layouts.app')

@section('title', 'Pengaturan Notifikasi')
@section('page_title', 'Pengaturan Notifikasi Workflow')
@section('page_subtitle', 'Atur penerima alert per modul, event, role, permission, karyawan, atau work center')

@section('content')
<div
    class="space-y-4"
    x-data="{
        openModal: false,
        targetType: 'PERMISSION',
        editModal: false,
        editForm: {
            url: '',
            module: 'SALES_ORDER',
            event_type: '',
            target_type: 'PERMISSION',
            role_id: '',
            permission_code: '',
            employee_id: '',
            work_center_id: '',
            notify_actor: false,
            is_active: true,
            notes: ''
        }
    }"
    @open-edit-routing.window="
        editForm = {
            url: $event.detail.url || '',
            module: $event.detail.module || 'SALES_ORDER',
            event_type: $event.detail.event_type || '',
            target_type: $event.detail.target_type || 'PERMISSION',
            role_id: $event.detail.role_id ?? '',
            permission_code: $event.detail.permission_code ?? '',
            employee_id: $event.detail.employee_id ?? '',
            work_center_id: $event.detail.work_center_id ?? '',
            notify_actor: Boolean($event.detail.notify_actor),
            is_active: Boolean($event.detail.is_active),
            notes: $event.detail.notes || ''
        };
        editModal = true;
    "
>
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 bg-white p-4 rounded-2xl border border-slate-200/80 shadow-sm">
        <form id="alertRoutingFilterForm" method="GET" action="{{ route('master.alert-routing.index') }}" class="flex flex-wrap items-center gap-2">
            <input type="hidden" name="per_page" id="filterPerPage" value="{{ $perPage }}">

            <select name="module" onchange="this.form.submit()" class="h-9 px-3 rounded-xl border border-slate-200 bg-slate-50 text-xs font-medium text-slate-700">
                <option value="">Semua Modul</option>
                @foreach (array_keys($eventCatalog) as $mod)
                    <option value="{{ $mod }}" @selected($module === $mod)>{{ $mod }}</option>
                @endforeach
            </select>

            <select name="target_type" onchange="this.form.submit()" class="h-9 px-3 rounded-xl border border-slate-200 bg-slate-50 text-xs font-medium text-slate-700">
                <option value="">Semua Target</option>
                <option value="ROLE" @selected(($targetType ?? '') === 'ROLE')>ROLE</option>
                <option value="PERMISSION" @selected(($targetType ?? '') === 'PERMISSION')>PERMISSION</option>
                <option value="EMPLOYEE" @selected(($targetType ?? '') === 'EMPLOYEE')>EMPLOYEE</option>
            </select>

            <select name="status" onchange="this.form.submit()" class="h-9 px-3 rounded-xl border border-slate-200 bg-slate-50 text-xs font-medium text-slate-700">
                <option value="">Semua Status</option>
                <option value="active" @selected(($status ?? '') === 'active')>Aktif</option>
                <option value="inactive" @selected(($status ?? '') === 'inactive')>Nonaktif</option>
            </select>

            <input type="text" name="q" value="{{ $search }}" placeholder="Cari event / permission / catatan..." class="h-9 px-3 rounded-xl border border-slate-200 bg-slate-50 text-xs w-56 focus:outline-none focus:ring-2 focus:ring-indigo-500/20">
            <button type="submit" class="h-9 px-4 rounded-xl bg-slate-900 text-white text-xs font-semibold hover:bg-slate-800 transition">Filter</button>

            @if ($module || ($targetType ?? '') || ($status ?? '') || $search)
                <a href="{{ route('master.alert-routing.index', ['per_page' => $perPage]) }}" class="h-9 px-3 rounded-xl border border-slate-200 text-slate-500 hover:text-slate-800 text-xs font-medium inline-flex items-center">Reset</a>
            @endif
        </form>

        <button type="button" @click="openModal = true" class="h-9 px-4 rounded-xl bg-indigo-600 text-white text-xs font-semibold hover:bg-indigo-700 transition inline-flex items-center gap-2 shrink-0">
            <span>+ Tambah Aturan</span>
        </button>
    </div>

    <div id="alertRoutingTableWrapper">
        @include('pages.master.alert-routing._table')
    </div>

    {{-- Modal Tambah Aturan --}}
    <div x-cloak x-show="openModal" class="inv-modal-backdrop flex items-center justify-center p-4" @keydown.escape.window="openModal = false">
        <div @click.outside="openModal = false" class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-lg overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
                <h3 class="text-sm font-bold text-slate-900">Tambah Aturan Routing Notifikasi</h3>
                <button type="button" @click="openModal = false" class="text-slate-400 hover:text-slate-700 text-xs">✕</button>
            </div>

            <form method="POST" action="{{ route('master.alert-routing.store') }}" class="p-5 space-y-3 text-xs">
                @csrf

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Modul</label>
                        <select name="module" required class="w-full h-9 px-3 rounded-xl border border-slate-200 bg-slate-50">
                            @foreach (array_keys($eventCatalog) as $mod)
                                <option value="{{ $mod }}">{{ $mod }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Event Type</label>
                        <input type="text" name="event_type" required list="eventCatalogList" placeholder="WO_COMPLETED_FOR_QC" class="w-full h-9 px-3 rounded-xl border border-slate-200 bg-slate-50 font-mono">
                        <datalist id="eventCatalogList">
                            @foreach ($eventCatalog as $evList)
                                @foreach ($evList as $ev)
                                    <option value="{{ $ev }}">
                                @endforeach
                            @endforeach
                        </datalist>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Tipe Target</label>
                        <select name="target_type" x-model="targetType" class="w-full h-9 px-3 rounded-xl border border-slate-200 bg-slate-50">
                            <option value="PERMISSION">PERMISSION</option>
                            <option value="ROLE">ROLE</option>
                            <option value="EMPLOYEE">EMPLOYEE</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Work Center (Opsional)</label>
                        <select name="work_center_id" class="w-full h-9 px-3 rounded-xl border border-slate-200 bg-slate-50">
                            <option value="">Semua Line</option>
                            @foreach ($workCenters as $wc)
                                <option value="{{ $wc->id }}">{{ $wc->code }} — {{ $wc->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div x-show="targetType === 'PERMISSION'">
                    <label class="block font-semibold text-slate-700 mb-1">Permission Code</label>
                    <input type="text" name="permission_code" list="permissionCodeList" placeholder="ppic.view" class="w-full h-9 px-3 rounded-xl border border-slate-200 bg-slate-50 font-mono">
                    <datalist id="permissionCodeList">
                        @foreach ($permissions as $perm)
                            <option value="{{ $perm->code }}">
                        @endforeach
                    </datalist>
                </div>

                <div x-show="targetType === 'ROLE'">
                    <label class="block font-semibold text-slate-700 mb-1">Role</label>
                    <select name="role_id" class="w-full h-9 px-3 rounded-xl border border-slate-200 bg-slate-50">
                        <option value="">-- Pilih Role --</option>
                        @foreach ($roles as $role)
                            <option value="{{ $role->id }}">{{ $role->code }} — {{ $role->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div x-show="targetType === 'EMPLOYEE'">
                    <label class="block font-semibold text-slate-700 mb-1">Karyawan</label>
                    <select name="employee_id" class="w-full h-9 px-3 rounded-xl border border-slate-200 bg-slate-50">
                        <option value="">-- Pilih Karyawan --</option>
                        @foreach ($employees as $emp)
                            <option value="{{ $emp->id }}">{{ $emp->name }} ({{ $emp->email }})</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Catatan</label>
                    <textarea name="notes" rows="2" class="w-full p-3 rounded-xl border border-slate-200 bg-slate-50" placeholder="Keterangan aturan..."></textarea>
                </div>

                <div class="flex items-center gap-5 pt-1">
                    <label class="inline-flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" name="notify_actor" value="1" class="rounded border-slate-300 text-indigo-600">
                        <span>Notifikasi ke pelaku aksi (actor)</span>
                    </label>
                    <label class="inline-flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" name="is_active" value="1" checked class="rounded border-slate-300 text-indigo-600">
                        <span>Aktif</span>
                    </label>
                </div>

                <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2">
                    <button type="button" @click="openModal = false" class="h-9 px-4 rounded-xl border border-slate-200 text-slate-600 font-medium">Batal</button>
                    <button type="submit" class="h-9 px-4 rounded-xl bg-indigo-600 text-white font-semibold hover:bg-indigo-700">Simpan</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal Edit Aturan --}}
    <div x-cloak x-show="editModal" class="inv-modal-backdrop flex items-center justify-center p-4" @keydown.escape.window="editModal = false">
        <div @click.outside="editModal = false" class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-lg overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
                <h3 class="text-sm font-bold text-slate-900">Edit Aturan Routing Notifikasi</h3>
                <button type="button" @click="editModal = false" class="text-slate-400 hover:text-slate-700 text-xs">✕</button>
            </div>

            <form method="POST" :action="editForm.url" class="p-5 space-y-3 text-xs">
                @csrf
                @method('PUT')

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Modul</label>
                        <select name="module" x-model="editForm.module" required class="w-full h-9 px-3 rounded-xl border border-slate-200 bg-slate-50">
                            @foreach (array_keys($eventCatalog) as $mod)
                                <option value="{{ $mod }}">{{ $mod }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Event Type</label>
                        <input type="text" name="event_type" x-model="editForm.event_type" required list="eventCatalogList" class="w-full h-9 px-3 rounded-xl border border-slate-200 bg-slate-50 font-mono">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Tipe Target</label>
                        <select name="target_type" x-model="editForm.target_type" class="w-full h-9 px-3 rounded-xl border border-slate-200 bg-slate-50">
                            <option value="PERMISSION">PERMISSION</option>
                            <option value="ROLE">ROLE</option>
                            <option value="EMPLOYEE">EMPLOYEE</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Work Center (Opsional)</label>
                        <select name="work_center_id" x-model="editForm.work_center_id" class="w-full h-9 px-3 rounded-xl border border-slate-200 bg-slate-50">
                            <option value="">Semua Line</option>
                            @foreach ($workCenters as $wc)
                                <option value="{{ $wc->id }}">{{ $wc->code }} — {{ $wc->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div x-show="editForm.target_type === 'PERMISSION'">
                    <label class="block font-semibold text-slate-700 mb-1">Permission Code</label>
                    <input type="text" name="permission_code" x-model="editForm.permission_code" list="permissionCodeList" class="w-full h-9 px-3 rounded-xl border border-slate-200 bg-slate-50 font-mono">
                </div>

                <div x-show="editForm.target_type === 'ROLE'">
                    <label class="block font-semibold text-slate-700 mb-1">Role</label>
                    <select name="role_id" x-model="editForm.role_id" class="w-full h-9 px-3 rounded-xl border border-slate-200 bg-slate-50">
                        <option value="">-- Pilih Role --</option>
                        @foreach ($roles as $role)
                            <option value="{{ $role->id }}">{{ $role->code }} — {{ $role->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div x-show="editForm.target_type === 'EMPLOYEE'">
                    <label class="block font-semibold text-slate-700 mb-1">Karyawan</label>
                    <select name="employee_id" x-model="editForm.employee_id" class="w-full h-9 px-3 rounded-xl border border-slate-200 bg-slate-50">
                        <option value="">-- Pilih Karyawan --</option>
                        @foreach ($employees as $emp)
                            <option value="{{ $emp->id }}">{{ $emp->name }} ({{ $emp->email }})</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Catatan</label>
                    <textarea name="notes" x-model="editForm.notes" rows="2" class="w-full p-3 rounded-xl border border-slate-200 bg-slate-50"></textarea>
                </div>

                <div class="flex items-center gap-5 pt-1">
                    <label class="inline-flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" name="notify_actor" value="1" x-model="editForm.notify_actor" class="rounded border-slate-300 text-indigo-600">
                        <span>Notifikasi ke pelaku aksi (actor)</span>
                    </label>
                    <label class="inline-flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" name="is_active" value="1" x-model="editForm.is_active" class="rounded border-slate-300 text-indigo-600">
                        <span>Aktif</span>
                    </label>
                </div>

                <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2">
                    <button type="button" @click="editModal = false" class="h-9 px-4 rounded-xl border border-slate-200 text-slate-600 font-medium">Batal</button>
                    <button type="submit" class="h-9 px-4 rounded-xl bg-indigo-600 text-white font-semibold hover:bg-indigo-700">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(() => {
    const wrapper = document.getElementById('alertRoutingTableWrapper');
    const filterForm = document.getElementById('alertRoutingFilterForm');
    const perPageHidden = document.getElementById('filterPerPage');
    if (!wrapper) return;

    async function loadPage(url) {
        try {
            const res = await fetch(url, {
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
            });
            if (!res.ok) {
                window.location.href = url;
                return;
            }
            const data = await res.json();
            if (data.html_table) {
                wrapper.innerHTML = data.html_table;
                window.history.replaceState({}, '', url);
                bindTableEvents();
            }
        } catch (_) {
            window.location.href = url;
        }
    }

    function bindTableEvents() {
        wrapper.querySelectorAll('[data-page-link]').forEach((link) => {
            link.addEventListener('click', (e) => {
                e.preventDefault();
                loadPage(link.href);
            });
        });

        const perPageSelect = wrapper.querySelector('[data-per-page-select]');
        if (perPageSelect) {
            perPageSelect.addEventListener('change', () => {
                const url = new URL(window.location.href);
                url.searchParams.set('per_page', perPageSelect.value);
                url.searchParams.delete('page');
                if (perPageHidden) perPageHidden.value = perPageSelect.value;
                loadPage(url.toString());
            });
        }

        const jumpForm = wrapper.querySelector('[data-jump-page-form]');
        if (jumpForm) {
            jumpForm.addEventListener('submit', (e) => {
                e.preventDefault();
                const formData = new FormData(jumpForm);
                const params = new URLSearchParams(formData);
                const url = `${jumpForm.action}?${params.toString()}`;
                loadPage(url);
            });
        }
    }

    if (filterForm && perPageHidden) {
        filterForm.addEventListener('submit', () => {
            const currentSelect = wrapper.querySelector('[data-per-page-select]');
            if (currentSelect) perPageHidden.value = currentSelect.value;
        });
    }

    bindTableEvents();
})();
</script>
@endpush