@extends('layouts.app')

@section('title', 'Master Supplier')
@section('page_title', 'Master Supplier')
@section('page_subtitle', 'Kelola pemasok lokal/import/KB, lead time, termin, rekening bank, export CSV & aksi massal')

@section('content')
@php
    $authUser = auth()->user();
    $authEmp = $authUser instanceof \App\Models\Employee
        ? $authUser
        : ($authUser?->employee ?? $authUser);

    if ($authEmp && method_exists($authEmp, 'loadMissing')) {
        $authEmp->loadMissing('jobLevel.roles.permissions');
    }

    $hasSupplierPerm = function (string $action) use ($authEmp, $abilities): bool {
        if (isset($abilities) && array_key_exists($action, $abilities) && (bool) $abilities[$action]) {
            return true;
        }
        if (
            \App\Support\PermissionGate::allows('supplier', $action)
            || \App\Support\PermissionGate::allows('suppliers', $action)
        ) {
            return true;
        }
        if (! $authEmp) {
            return false;
        }
        if (method_exists($authEmp, 'hasRole') && $authEmp->hasRole('SUPER_ADMIN')) {
            return true;
        }

        $codes = match ($action) {
            'view'   => ['menu.suppliers.view', 'suppliers.view', 'supplier.view', 'suppliers.all', 'supplier.all', 'menu.master.view'],
            'create' => ['suppliers.create', 'supplier.create', 'suppliers.all', 'supplier.all'],
            'update' => ['suppliers.update', 'supplier.update', 'suppliers.all', 'supplier.all'],
            'delete' => ['suppliers.delete', 'supplier.delete', 'suppliers.all', 'supplier.all'],
            'export' => ['suppliers.export', 'supplier.export', 'suppliers.view', 'suppliers.all', 'supplier.all'],
            'bulk'   => ['suppliers.bulk', 'supplier.bulk', 'suppliers.update', 'suppliers.all', 'supplier.all'],
            default  => ["suppliers.{$action}", "supplier.{$action}", 'suppliers.all', 'supplier.all'],
        };

        if (method_exists($authEmp, 'hasPermission')) {
            foreach ($codes as $code) {
                if ($authEmp->hasPermission($code)) {
                    return true;
                }
            }
        }

        $roleCodes = collect($authEmp->jobLevel?->roles ?? [])
            ->flatMap(fn ($r) => $r->permissions ?? collect())
            ->map(fn ($p) => strtolower((string) ($p->code ?? '')))
            ->filter();

        return $roleCodes->intersect(array_map('strtolower', $codes))->isNotEmpty();
    };

    $canCreateSupplier = $hasSupplierPerm('create');
    $canUpdateSupplier = $hasSupplierPerm('update');
    $canDeleteSupplier = $hasSupplierPerm('delete');
    $canExportSupplier = $hasSupplierPerm('export');
    $canBulkSupplier   = $hasSupplierPerm('bulk') || $canUpdateSupplier || $canDeleteSupplier;

    $supplierPayload = $suppliers->getCollection()->map(function ($s) {
        return [
            'id' => $s->id,
            'code' => $s->code,
            'name' => $s->name,
            'supplier_type' => $s->supplier_type,
            'type_label' => $s->typeLabel(),
            'tax_id' => $s->tax_id,
            'nib_license' => $s->nib_license,
            'bc_registration_no' => $s->bc_registration_no,
            'contact_person' => $s->contact_person,
            'phone' => $s->phone,
            'email' => $s->email,
            'country' => $s->country,
            'city' => $s->city,
            'postal_code' => $s->postal_code,
            'address' => $s->address,
            'pickup_address' => $s->pickup_address,
            'currency_code' => $s->currency_code,
            'currency_symbol' => $s->currency?->symbol ?? '',
            'payment_terms_days' => (int) $s->payment_terms_days,
            'lead_time_days' => (int) $s->lead_time_days,
            'credit_limit' => (float) $s->credit_limit,
            'bank_name' => $s->bank_name,
            'bank_account_no' => $s->bank_account_no,
            'bank_account_name' => $s->bank_account_name,
            'is_bonded_zone' => (bool) $s->is_bonded_zone,
            'is_active' => (bool) $s->is_active,
            'notes' => $s->notes,
        ];
    })->values();

    $defaultCurrency = $currencies->firstWhere('is_base', true)?->code ?? ($currencies->first()?->code ?? 'IDR');
@endphp

<div
    x-data="supplierMaster({
        suppliers: @js($supplierPayload),
        currencies: @js($currencies),
        defaultCurrency: @js($defaultCurrency),
        canCreate: @js($canCreateSupplier),
        canUpdate: @js($canUpdateSupplier),
        canDelete: @js($canDeleteSupplier),
        urls: {
            store: @js(route('master.suppliers.store')),
            updateBase: @js(url('/master/suppliers')),
        },
        flashToast: @js(session('toast')),
    })"
    x-init="init()"
    :class="(modal.open || detailModal.open) ? 'space-y-5 pointer-events-none select-none transition-opacity duration-200' : 'space-y-5 transition-opacity duration-200'"
>
    @if ($errors->any())
        <div class="rounded-2xl bg-rose-50/90 border border-rose-200 px-4 py-3 text-xs text-rose-700 shadow-sm">
            <p class="font-bold mb-1">Periksa kembali input Anda:</p>
            <ul class="list-disc list-inside space-y-0.5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- KPI Strip --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="relative overflow-hidden bg-white rounded-2xl border border-slate-200/90 p-4 shadow-sm">
            <div class="absolute inset-x-0 top-0 h-1 bg-slate-950"></div>
            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Total Supplier</p>
            <p class="text-2xl font-extrabold text-slate-900 mt-2">{{ $stats['total'] }}</p>
        </div>
        <div class="relative overflow-hidden bg-white rounded-2xl border border-slate-200/90 p-4 shadow-sm">
            <div class="absolute inset-x-0 top-0 h-1 bg-emerald-500"></div>
            <p class="text-[11px] font-bold uppercase tracking-wider text-emerald-700">Aktif</p>
            <p class="text-2xl font-extrabold text-slate-900 mt-2">{{ $stats['active'] }}</p>
        </div>
        <div class="relative overflow-hidden bg-white rounded-2xl border border-slate-200/90 p-4 shadow-sm">
            <div class="absolute inset-x-0 top-0 h-1 bg-cyan-600"></div>
            <p class="text-[11px] font-bold uppercase tracking-wider text-cyan-700">Kawasan Berikat</p>
            <p class="text-2xl font-extrabold text-slate-900 mt-2">{{ $stats['bonded'] }}</p>
        </div>
        <div class="relative overflow-hidden bg-white rounded-2xl border border-slate-200/90 p-4 shadow-sm">
            <div class="absolute inset-x-0 top-0 h-1 bg-indigo-600"></div>
            <p class="text-[11px] font-bold uppercase tracking-wider text-indigo-700">Rata-rata Lead Time</p>
            <p class="text-2xl font-extrabold text-slate-900 mt-2 font-mono">{{ $stats['avg_lead_time'] }} <span class="text-xs font-sans text-slate-500">hari</span></p>
        </div>
    </div>

    {{-- Filter & Action Bar --}}
    <form method="GET" action="{{ route('master.suppliers.index') }}" class="bg-white rounded-2xl border border-slate-200/90 p-4 shadow-sm flex flex-wrap items-center justify-between gap-3">
        <input type="hidden" name="per_page" value="{{ $perPage }}">
        <div class="flex flex-wrap items-center gap-2">
            @foreach (['ALL' => 'Semua', 'ACTIVE' => 'Aktif', 'BONDED' => 'Kawasan Berikat', 'INACTIVE' => 'Nonaktif'] as $val => $label)
                <button
                    type="submit"
                    name="status"
                    value="{{ $val }}"
                    class="px-3.5 py-1.5 rounded-xl text-xs font-semibold transition {{ $status === $val ? 'bg-slate-950 text-white shadow-sm' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}"
                >{{ $label }}</button>
            @endforeach

            <select name="type" onchange="this.form.submit()" class="text-xs rounded-xl border border-slate-200 bg-slate-50/70 px-3 py-1.5 text-slate-700 focus:outline-none focus:border-indigo-500">
                <option value="ALL" @selected($type === 'ALL')>Semua Tipe</option>
                <option value="DOMESTIC" @selected($type === 'DOMESTIC')>Domestik</option>
                <option value="IMPORT" @selected($type === 'IMPORT')>Import</option>
                <option value="BONDED_ZONE" @selected($type === 'BONDED_ZONE')>Kawasan Berikat</option>
                <option value="SUBCON" @selected($type === 'SUBCON')>Subkon</option>
            </select>
        </div>

        <div class="flex flex-wrap items-center gap-2.5 flex-1 sm:flex-initial justify-end">
            <input
                type="text"
                name="q"
                value="{{ $search }}"
                placeholder="Cari kode, nama, PIC, kota, NPWP..."
                class="text-xs rounded-xl border border-slate-200 bg-slate-50/60 focus:bg-white px-3.5 py-2 w-full sm:w-64 focus:outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20"
            >
            <button type="submit" class="px-3.5 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold">
                Filter
            </button>

            @if ($canExportSupplier)
                <a
                    href="{{ route('master.suppliers.export.csv', request()->query()) }}"
                    class="px-3.5 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold"
                >Export CSV</a>
            @endif

            @if ($canCreateSupplier)
                <button
                    type="button"
                    @click="openModal()"
                    class="px-4 py-2 rounded-xl bg-gradient-to-r from-indigo-600 to-cyan-600 hover:from-indigo-500 hover:to-cyan-500 text-white text-xs font-semibold shadow-md shadow-indigo-600/20 transition"
                >+ Supplier</button>
            @endif
        </div>
    </form>

    {{-- Bulk Action Bar --}}
    @if ($canBulkSupplier)
    <form
        x-cloak
        x-show="selectedIds.length > 0"
        action="{{ route('master.suppliers.bulk') }}"
        method="POST"
        class="flex flex-wrap items-center justify-between gap-2 bg-indigo-50 border border-indigo-200 rounded-2xl px-4 py-2.5 text-xs"
    >
        @csrf
        <div class="flex items-center gap-2">
            <span class="font-bold text-indigo-950" x-text="selectedIds.length + ' supplier dipilih'"></span>
            <template x-for="id in selectedIds" :key="id">
                <input type="hidden" name="ids[]" :value="id">
            </template>
        </div>
        <div class="flex items-center gap-2">
            @if ($canUpdateSupplier)
                <button type="submit" name="action" value="activate" class="px-3 py-1 rounded-lg bg-emerald-600 text-white font-semibold hover:bg-emerald-500">Aktifkan</button>
                <button type="submit" name="action" value="deactivate" class="px-3 py-1 rounded-lg bg-amber-600 text-white font-semibold hover:bg-amber-500">Nonaktifkan</button>
            @endif
            @if ($canDeleteSupplier)
                <button type="submit" name="action" value="delete" onclick="return confirm('Hapus supplier terpilih?')" class="px-3 py-1 rounded-lg bg-rose-600 text-white font-semibold hover:bg-rose-500">Hapus</button>
            @endif
        </div>
    </form>
    @endif

    {{-- Table --}}
    <div class="bg-white rounded-2xl border border-slate-200/90 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-950 text-slate-200 uppercase text-[10px] tracking-wider">
                        @if ($canBulkSupplier)
                            <th class="px-3 py-3 w-10 text-center">
                                <input type="checkbox" :checked="isAllSelected()" @change="toggleSelectAll($event.target.checked)" class="rounded border-slate-500">
                            </th>
                        @endif
                        <th class="px-4 py-3">Kode & Supplier</th>
                        <th class="px-4 py-3">Tipe / Zona</th>
                        <th class="px-4 py-3">Kontak (PIC)</th>
                        <th class="px-4 py-3">Termin & Lead Time</th>
                        <th class="px-4 py-3 text-center">Status</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($suppliers as $s)
                        <tr class="hover:bg-indigo-50/40 transition-colors">
                            @if ($canBulkSupplier)
                                <td class="px-3 py-3 text-center">
                                    <input type="checkbox" value="{{ $s->id }}" x-model.number="selectedIds" class="rounded border-slate-300 text-indigo-600">
                                </td>
                            @endif
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-3">
                                    <div class="h-10 w-10 rounded-xl bg-slate-950 text-cyan-300 font-mono font-bold text-[11px] flex items-center justify-center shrink-0">
                                        {{ strtoupper(substr($s->code, 0, 3)) }}
                                    </div>
                                    <div class="min-w-0">
                                        <p class="font-bold text-slate-900 truncate">{{ $s->name }}</p>
                                        <p class="font-mono text-[11px] text-slate-500">
                                            {{ $s->code }}
                                            @if ($s->city) · {{ $s->city }} @endif
                                        </p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-3 space-y-1">
                                <span class="inline-block px-2 py-0.5 rounded-md bg-slate-100 text-slate-800 font-semibold text-[10px]">
                                    {{ $s->typeLabel() }}
                                </span>
                                @if ($s->is_bonded_zone)
                                    <span class="block w-fit px-2 py-0.5 rounded-md bg-cyan-50 text-cyan-700 border border-cyan-200 font-semibold text-[10px]">
                                        KB / Bonded
                                    </span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <p class="font-semibold text-slate-800">{{ $s->contact_person ?: '-' }}</p>
                                <p class="text-[11px] text-slate-500 font-mono">{{ $s->phone ?: ($s->email ?: '-') }}</p>
                            </td>
                            <td class="px-4 py-3 font-mono">
                                <p class="text-slate-800 font-semibold">TOP {{ $s->payment_terms_days }}h · LT {{ $s->lead_time_days }}h</p>
                                <p class="text-[11px] text-indigo-700">
                                    {{ $s->currency_code }} · Limit {{ $s->currency?->symbol ?? '' }} {{ number_format($s->credit_limit, 0, ',', '.') }}
                                </p>
                            </td>
                            <td class="px-4 py-3 text-center">
                                @if ($canUpdateSupplier)
                                    <form action="{{ route('master.suppliers.toggle-status', $s) }}" method="POST" class="inline">
                                        @csrf
                                        @method('PATCH')
                                        <button
                                            type="submit"
                                            class="px-2.5 py-0.5 rounded-full text-[10px] font-semibold border transition {{ $s->is_active ? 'bg-emerald-50 text-emerald-700 border-emerald-200 hover:bg-emerald-100' : 'bg-slate-100 text-slate-500 border-slate-200 hover:bg-slate-200' }}"
                                        >{{ $s->is_active ? 'Aktif' : 'Nonaktif' }}</button>
                                    </form>
                                @else
                                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-semibold border {{ $s->is_active ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-slate-100 text-slate-500 border-slate-200' }}">
                                        {{ $s->is_active ? 'Aktif' : 'Nonaktif' }}
                                    </span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap space-x-2">
                                <button type="button" @click="openDetailById({{ $s->id }})" class="text-cyan-700 hover:underline font-semibold">Detail</button>

                                @if ($canUpdateSupplier)
                                    <button type="button" @click="openModalById({{ $s->id }})" class="text-indigo-600 hover:underline font-semibold">Edit</button>
                                @endif

                                @if ($canCreateSupplier)
                                    <form action="{{ route('master.suppliers.clone', $s) }}" method="POST" class="inline">
                                        @csrf
                                        <button type="submit" class="text-slate-600 hover:underline font-semibold">Clone</button>
                                    </form>
                                @endif

                                @if ($canDeleteSupplier)
                                    <form action="{{ route('master.suppliers.destroy', $s) }}" method="POST" class="inline" onsubmit="return confirm('Hapus supplier {{ $s->code }}?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-rose-600 hover:underline font-semibold">Hapus</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $canBulkSupplier ? 7 : 6 }}" class="px-4 py-8 text-center text-slate-400">Belum ada data supplier.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @include('partials.pagination', ['paginator' => $suppliers, 'showPerPage' => true])
    </div>

    {{-- Modal Detail Supplier --}}
    <template x-teleport="body">
        <div
            x-cloak
            x-show="detailModal.open"
            @keydown.escape.window="detailModal.open = false"
            class="inv-modal-backdrop flex items-center justify-center p-4 overflow-y-auto"
            role="dialog"
            aria-modal="true"
        >
            <div @click.outside="detailModal.open = false" class="bg-white rounded-2xl max-w-xl w-full overflow-hidden shadow-2xl border border-slate-200 my-auto text-xs">
                <div class="px-6 py-4 bg-slate-950 text-white flex items-center justify-between">
                    <div>
                        <h3 class="text-sm font-bold" x-text="detailModal.data?.name || 'Detail Supplier'"></h3>
                        <p class="text-[11px] text-cyan-300 font-mono" x-text="detailModal.data?.code || ''"></p>
                    </div>
                    <button type="button" @click="detailModal.open = false" class="text-slate-400 hover:text-white">✕</button>
                </div>
                <div class="p-6 space-y-3" x-if="detailModal.data">
                    <div class="grid grid-cols-2 gap-3 bg-slate-50 rounded-xl p-3.5 border border-slate-100">
                        <div><span class="text-slate-400 block">Tipe</span><span class="font-semibold text-slate-800" x-text="detailModal.data.type_label"></span></div>
                        <div><span class="text-slate-400 block">Currency & Termin</span><span class="font-mono font-semibold text-slate-800" x-text="`${detailModal.data.currency_code} · TOP ${detailModal.data.payment_terms_days}h · LT ${detailModal.data.lead_time_days}h`"></span></div>
                        <div><span class="text-slate-400 block">NPWP / Tax ID</span><span class="font-mono text-slate-800" x-text="detailModal.data.tax_id || '-'"></span></div>
                        <div><span class="text-slate-400 block">NIB / No. BC</span><span class="font-mono text-slate-800" x-text="[detailModal.data.nib_license, detailModal.data.bc_registration_no].filter(Boolean).join(' · ') || '-'"></span></div>
                        <div><span class="text-slate-400 block">Kontak (PIC)</span><span class="text-slate-800" x-text="detailModal.data.contact_person || '-'"></span></div>
                        <div><span class="text-slate-400 block">Telepon / Email</span><span class="text-slate-800" x-text="[detailModal.data.phone, detailModal.data.email].filter(Boolean).join(' · ') || '-'"></span></div>
                        <div class="col-span-2"><span class="text-slate-400 block">Rekening Pembayaran</span><span class="font-mono text-slate-800" x-text="[detailModal.data.bank_name, detailModal.data.bank_account_no, detailModal.data.bank_account_name].filter(Boolean).join(' · ') || '-'"></span></div>
                    </div>
                    <div>
                        <span class="text-slate-400 block font-semibold">Alamat Kantor</span>
                        <p class="text-slate-700 mt-0.5" x-text="detailModal.data.address || '-'"></p>
                    </div>
                    <div>
                        <span class="text-slate-400 block font-semibold">Alamat Pickup / Gudang Asal</span>
                        <p class="text-slate-700 mt-0.5" x-text="detailModal.data.pickup_address || '-'"></p>
                    </div>
                    <div>
                        <span class="text-slate-400 block font-semibold">Catatan</span>
                        <p class="text-slate-700 mt-0.5" x-text="detailModal.data.notes || '-'"></p>
                    </div>
                    <div class="pt-2 flex justify-end gap-2">
                        <template x-if="canUpdate">
                            <button type="button" @click="detailModal.open = false; openModalById(detailModal.data.id)" class="px-4 py-2 rounded-xl bg-indigo-600 text-white font-semibold">Edit Data</button>
                        </template>
                        <button type="button" @click="detailModal.open = false" class="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 font-semibold">Tutup</button>
                    </div>
                </div>
            </div>
        </div>
    </template>

    {{-- Modal Create / Edit Supplier --}}
    @if ($canCreateSupplier || $canUpdateSupplier)
    <template x-teleport="body">
        <div
            x-cloak
            x-show="modal.open"
            @keydown.escape.window="modal.open = false"
            class="inv-modal-backdrop flex items-center justify-center p-4 overflow-y-auto"
            role="dialog"
            aria-modal="true"
        >
            <div @click.outside="modal.open = false" class="bg-white rounded-2xl max-w-2xl w-full overflow-hidden shadow-2xl border border-slate-200 my-auto text-xs">
                <div class="px-6 py-4 bg-slate-950 text-white flex items-center justify-between">
                    <h3 class="text-sm font-bold" x-text="modal.isEdit ? 'Edit Supplier' : 'Tambah Supplier'"></h3>
                    <button type="button" @click="modal.open = false" class="text-slate-400 hover:text-white">✕</button>
                </div>

                <form :action="modal.action" method="POST" class="p-6 space-y-3">
                    @csrf
                    <template x-if="modal.isEdit"><input type="hidden" name="_method" value="PUT"></template>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label class="font-semibold text-slate-700">Kode Supplier</label>
                            <input type="text" name="code" x-model="modal.form.code" required class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 uppercase font-mono">
                        </div>
                        <div class="sm:col-span-2">
                            <label class="font-semibold text-slate-700">Nama Supplier / Perusahaan</label>
                            <input type="text" name="name" x-model="modal.form.name" required class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
                        <div>
                            <label class="font-semibold text-slate-700">Tipe Supplier</label>
                            <select name="supplier_type" x-model="modal.form.supplier_type" @change="onTypeChange()" class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 bg-white">
                                <option value="DOMESTIC">Domestik</option>
                                <option value="IMPORT">Import</option>
                                <option value="BONDED_ZONE">Kawasan Berikat</option>
                                <option value="SUBCON">Subkon</option>
                            </select>
                        </div>
                        <div>
                            <label class="font-semibold text-slate-700">NPWP / Tax ID</label>
                            <input type="text" name="tax_id" x-model="modal.form.tax_id" class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 font-mono">
                        </div>
                        <div>
                            <label class="font-semibold text-slate-700">NIB / Izin KB</label>
                            <input type="text" name="nib_license" x-model="modal.form.nib_license" class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 font-mono">
                        </div>
                        <div>
                            <label class="font-semibold text-slate-700">No. Reg BC</label>
                            <input type="text" name="bc_registration_no" x-model="modal.form.bc_registration_no" class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 font-mono">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label class="font-semibold text-slate-700">Contact Person (PIC)</label>
                            <input type="text" name="contact_person" x-model="modal.form.contact_person" class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2">
                        </div>
                        <div>
                            <label class="font-semibold text-slate-700">Telepon / WA</label>
                            <input type="text" name="phone" x-model="modal.form.phone" class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 font-mono">
                        </div>
                        <div>
                            <label class="font-semibold text-slate-700">Email</label>
                            <input type="email" name="email" x-model="modal.form.email" class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 lowercase">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
                        <div>
                            <label class="font-semibold text-slate-700">Currency</label>
                            <select name="currency_code" x-model="modal.form.currency_code" class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 bg-white font-mono">
                                <template x-for="cur in currencies" :key="cur.code">
                                    <option :value="cur.code" x-text="cur.code"></option>
                                </template>
                            </select>
                        </div>
                        <div>
                            <label class="font-semibold text-slate-700">Termin (Hari)</label>
                            <input type="number" min="0" max="365" name="payment_terms_days" x-model="modal.form.payment_terms_days" required class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 font-mono">
                        </div>
                        <div>
                            <label class="font-semibold text-slate-700">Lead Time (Hari)</label>
                            <input type="number" min="0" max="365" name="lead_time_days" x-model="modal.form.lead_time_days" required class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 font-mono">
                        </div>
                        <div>
                            <label class="font-semibold text-slate-700">Credit Limit</label>
                            <input type="number" step="0.01" min="0" name="credit_limit" x-model="modal.form.credit_limit" required class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 font-mono">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label class="font-semibold text-slate-700">Bank</label>
                            <input type="text" name="bank_name" x-model="modal.form.bank_name" class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2">
                        </div>
                        <div>
                            <label class="font-semibold text-slate-700">No. Rekening</label>
                            <input type="text" name="bank_account_no" x-model="modal.form.bank_account_no" class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 font-mono">
                        </div>
                        <div>
                            <label class="font-semibold text-slate-700">Atas Nama Rekening</label>
                            <input type="text" name="bank_account_name" x-model="modal.form.bank_account_name" class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label class="font-semibold text-slate-700">Negara</label>
                            <input type="text" name="country" x-model="modal.form.country" required class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2">
                        </div>
                        <div>
                            <label class="font-semibold text-slate-700">Kota</label>
                            <input type="text" name="city" x-model="modal.form.city" class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2">
                        </div>
                        <div>
                            <label class="font-semibold text-slate-700">Kode Pos</label>
                            <input type="text" name="postal_code" x-model="modal.form.postal_code" class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 font-mono">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="font-semibold text-slate-700">Alamat Kantor</label>
                            <textarea name="address" rows="2" x-model="modal.form.address" class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2"></textarea>
                        </div>
                        <div>
                            <label class="font-semibold text-slate-700">Alamat Pickup / Gudang Asal</label>
                            <textarea name="pickup_address" rows="2" x-model="modal.form.pickup_address" class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2"></textarea>
                        </div>
                    </div>

                    <div>
                        <label class="font-semibold text-slate-700">Catatan</label>
                        <input type="text" name="notes" x-model="modal.form.notes" class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2">
                    </div>

                    <div class="flex flex-wrap items-center gap-5 pt-1">
                        <label class="flex items-center gap-2">
                            <input type="checkbox" name="is_bonded_zone" value="1" :checked="modal.form.is_bonded_zone" class="rounded border-slate-300 text-cyan-600">
                            <span class="text-slate-700 font-medium">Kawasan Berikat (Bonded Zone)</span>
                        </label>
                        <label class="flex items-center gap-2">
                            <input type="checkbox" name="is_active" value="1" :checked="modal.form.is_active" class="rounded border-slate-300 text-indigo-600">
                            <span class="text-slate-700 font-medium">Aktif</span>
                        </label>
                    </div>

                    <div class="pt-3 flex justify-end gap-2">
                        <button type="button" @click="modal.open = false" class="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 font-semibold hover:bg-slate-50">Batal</button>
                        <button type="submit" class="px-4 py-2 rounded-xl bg-gradient-to-r from-indigo-600 to-cyan-600 text-white font-semibold shadow-sm">Simpan</button>
                    </div>
                </form>
            </div>
        </div>
    </template>
    @endif
</div>

<script>
function supplierMaster(cfg) {
    const emptyForm = () => ({
        code: '',
        name: '',
        supplier_type: 'DOMESTIC',
        tax_id: '',
        nib_license: '',
        bc_registration_no: '',
        contact_person: '',
        phone: '',
        email: '',
        country: 'Indonesia',
        city: '',
        postal_code: '',
        address: '',
        pickup_address: '',
        currency_code: cfg.defaultCurrency || 'IDR',
        payment_terms_days: 30,
        lead_time_days: 7,
        credit_limit: 0,
        bank_name: '',
        bank_account_no: '',
        bank_account_name: '',
        is_bonded_zone: false,
        is_active: true,
        notes: '',
    });

    return {
        suppliers: cfg.suppliers || [],
        currencies: cfg.currencies || [],
        canCreate: Boolean(cfg.canCreate),
        canUpdate: Boolean(cfg.canUpdate),
        canDelete: Boolean(cfg.canDelete),
        urls: cfg.urls,
        selectedIds: [],
        detailModal: { open: false, data: null },
        modal: { open: false, isEdit: false, action: '', form: emptyForm() },
        init() {
            const shell = document.body._x_dataStack?.[0];
            if (cfg.flashToast && shell?.notify) {
                shell.notify(cfg.flashToast.title, cfg.flashToast.message);
            }
            const syncModal = () => {
                const isOpen = Boolean(this.modal.open || this.detailModal.open);
                window.dispatchEvent(new CustomEvent('inv-modal-toggle', { detail: { open: isOpen } }));
            };
            this.$watch('modal.open', syncModal);
            this.$watch('detailModal.open', syncModal);
        },
        isAllSelected() {
            return this.suppliers.length > 0 && this.selectedIds.length === this.suppliers.length;
        },
        toggleSelectAll(checked) {
            this.selectedIds = checked ? this.suppliers.map(s => Number(s.id)) : [];
        },
        onTypeChange() {
            if (this.modal.form.supplier_type === 'BONDED_ZONE') {
                this.modal.form.is_bonded_zone = true;
            }
        },
        openDetailById(id) {
            const found = this.suppliers.find(s => Number(s.id) === Number(id));
            if (!found) return;
            this.detailModal.data = found;
            this.detailModal.open = true;
        },
        openModal(item = null) {
            if (item ? !this.canUpdate : !this.canCreate) return;
            this.modal.isEdit = Boolean(item);
            this.modal.action = item ? `${this.urls.updateBase}/${item.id}` : this.urls.store;
            this.modal.form = item
                ? { ...emptyForm(), ...item, currency_code: item.currency_code || (cfg.defaultCurrency || 'IDR') }
                : emptyForm();
            this.modal.open = true;
        },
        openModalById(id) {
            const found = this.suppliers.find(s => Number(s.id) === Number(id));
            if (found) this.openModal(found);
        },
    };
}
</script>
@endsection