@extends('layouts.app')

@section('title', 'Master Pelanggan')
@section('page_title', 'Master Pelanggan')
@section('page_subtitle', 'Kelola data buyer, tipe Kawasan Berikat/Export, termin pembayaran, kredit limit & alamat pengiriman')

@section('content')
@php
    $authUser = auth()->user();
    $authEmp = $authUser instanceof \App\Models\Employee
        ? $authUser
        : ($authUser?->employee ?? $authUser);

    if ($authEmp && method_exists($authEmp, 'loadMissing')) {
        $authEmp->loadMissing('jobLevel.roles.permissions');
    }

    $hasCustomerPerm = function (string $action) use ($authEmp, $abilities): bool {
        if (isset($abilities) && array_key_exists($action, $abilities) && (bool) $abilities[$action]) {
            return true;
        }
        if (
            \App\Support\PermissionGate::allows('customer', $action)
            || \App\Support\PermissionGate::allows('customers', $action)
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
            'view'   => ['menu.customers.view', 'customers.view', 'customer.view', 'customers.all', 'customer.all', 'menu.master.view'],
            'create' => ['customers.create', 'customer.create', 'customers.all', 'customer.all'],
            'update' => ['customers.update', 'customer.update', 'customers.all', 'customer.all'],
            'delete' => ['customers.delete', 'customer.delete', 'customers.all', 'customer.all'],
            default  => ["customers.{$action}", "customer.{$action}", 'customers.all', 'customer.all'],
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

    $canCreateCustomer = $hasCustomerPerm('create');
    $canUpdateCustomer = $hasCustomerPerm('update');
    $canDeleteCustomer = $hasCustomerPerm('delete');

    $customerPayload = $customers->getCollection()->map(function ($c) {
        return [
            'id' => $c->id,
            'code' => $c->code,
            'name' => $c->name,
            'customer_type' => $c->customer_type,
            'type_label' => $c->typeLabel(),
            'tax_id' => $c->tax_id,
            'nib_license' => $c->nib_license,
            'contact_person' => $c->contact_person,
            'phone' => $c->phone,
            'email' => $c->email,
            'country' => $c->country,
            'city' => $c->city,
            'postal_code' => $c->postal_code,
            'address' => $c->address,
            'shipping_address' => $c->shipping_address,
            'currency_code' => $c->currency_code,
            'currency_symbol' => $c->currency?->symbol ?? '',
            'payment_terms_days' => (int) $c->payment_terms_days,
            'credit_limit' => (float) $c->credit_limit,
            'discount_percent' => (float) $c->discount_percent,
            'is_bonded_zone' => (bool) $c->is_bonded_zone,
            'is_active' => (bool) $c->is_active,
            'notes' => $c->notes,
        ];
    })->values();

    $defaultCurrency = $currencies->firstWhere('is_base', true)?->code ?? ($currencies->first()?->code ?? 'IDR');
@endphp

<div
    x-data="customerMaster({
        customers: @js($customerPayload),
        currencies: @js($currencies),
        defaultCurrency: @js($defaultCurrency),
        canCreate: @js($canCreateCustomer),
        canUpdate: @js($canUpdateCustomer),
        canDelete: @js($canDeleteCustomer),
        urls: {
            store: @js(route('master.customers.store')),
            updateBase: @js(url('/master/customers')),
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
            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Total Pelanggan</p>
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
            <p class="text-[11px] font-bold uppercase tracking-wider text-indigo-700">Eksposur Kredit Aktif</p>
            <p class="text-lg sm:text-xl font-extrabold text-slate-900 mt-2 font-mono">Rp {{ number_format($stats['credit_exposure'], 0, ',', '.') }}</p>
        </div>
    </div>

    {{-- Filter & Action Bar --}}
    <form method="GET" action="{{ route('master.customers.index') }}" class="bg-white rounded-2xl border border-slate-200/90 p-4 shadow-sm flex flex-wrap items-center justify-between gap-3">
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
                <option value="EXPORT" @selected($type === 'EXPORT')>Export</option>
                <option value="BONDED_ZONE" @selected($type === 'BONDED_ZONE')>Kawasan Berikat</option>
                <option value="RETAIL" @selected($type === 'RETAIL')>Retail</option>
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

            @if ($canCreateCustomer)
                <button
                    type="button"
                    @click="openModal()"
                    class="px-4 py-2 rounded-xl bg-gradient-to-r from-indigo-600 to-cyan-600 hover:from-indigo-500 hover:to-cyan-500 text-white text-xs font-semibold shadow-md shadow-indigo-600/20 transition"
                >+ Pelanggan</button>
            @endif
        </div>
    </form>

    {{-- Table --}}
    <div class="bg-white rounded-2xl border border-slate-200/90 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-950 text-slate-200 uppercase text-[10px] tracking-wider">
                        <th class="px-4 py-3">Kode & Pelanggan</th>
                        <th class="px-4 py-3">Tipe / Zona</th>
                        <th class="px-4 py-3">Kontak (PIC)</th>
                        <th class="px-4 py-3">Termin & Kredit</th>
                        <th class="px-4 py-3 text-center">Status</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($customers as $c)
                        <tr class="hover:bg-indigo-50/40 transition-colors">
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-3">
                                    <div class="h-10 w-10 rounded-xl bg-slate-950 text-cyan-300 font-mono font-bold text-[11px] flex items-center justify-center shrink-0">
                                        {{ strtoupper(substr($c->code, 0, 3)) }}
                                    </div>
                                    <div class="min-w-0">
                                        <p class="font-bold text-slate-900 truncate">{{ $c->name }}</p>
                                        <p class="font-mono text-[11px] text-slate-500">
                                            {{ $c->code }}
                                            @if ($c->city) · {{ $c->city }} @endif
                                        </p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-3 space-y-1">
                                <span class="inline-block px-2 py-0.5 rounded-md bg-slate-100 text-slate-800 font-semibold text-[10px]">
                                    {{ $c->typeLabel() }}
                                </span>
                                @if ($c->is_bonded_zone)
                                    <span class="block w-fit px-2 py-0.5 rounded-md bg-cyan-50 text-cyan-700 border border-cyan-200 font-semibold text-[10px]">
                                        KB / Bonded
                                    </span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <p class="font-semibold text-slate-800">{{ $c->contact_person ?: '-' }}</p>
                                <p class="text-[11px] text-slate-500 font-mono">{{ $c->phone ?: ($c->email ?: '-') }}</p>
                            </td>
                            <td class="px-4 py-3 font-mono">
                                <p class="text-slate-800 font-semibold">TOP {{ $c->payment_terms_days }} hari · {{ $c->currency_code }}</p>
                                <p class="text-[11px] text-indigo-700">
                                    Limit: {{ $c->currency?->symbol ?? '' }} {{ number_format($c->credit_limit, 0, ',', '.') }}
                                    @if ((float) $c->discount_percent > 0)
                                        <span class="text-emerald-700">· Disc {{ rtrim(rtrim(number_format($c->discount_percent, 2), '0'), '.') }}%</span>
                                    @endif
                                </p>
                            </td>
                            <td class="px-4 py-3 text-center">
                                @if ($canUpdateCustomer)
                                    <form action="{{ route('master.customers.toggle-status', $c) }}" method="POST" class="inline">
                                        @csrf
                                        @method('PATCH')
                                        <button
                                            type="submit"
                                            class="px-2.5 py-0.5 rounded-full text-[10px] font-semibold border transition {{ $c->is_active ? 'bg-emerald-50 text-emerald-700 border-emerald-200 hover:bg-emerald-100' : 'bg-slate-100 text-slate-500 border-slate-200 hover:bg-slate-200' }}"
                                        >{{ $c->is_active ? 'Aktif' : 'Nonaktif' }}</button>
                                    </form>
                                @else
                                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-semibold border {{ $c->is_active ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-slate-100 text-slate-500 border-slate-200' }}">
                                        {{ $c->is_active ? 'Aktif' : 'Nonaktif' }}
                                    </span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap space-x-2">
                                <button type="button" @click="openDetailById({{ $c->id }})" class="text-cyan-700 hover:underline font-semibold">Detail</button>

                                @if ($canUpdateCustomer)
                                    <button type="button" @click="openModalById({{ $c->id }})" class="text-indigo-600 hover:underline font-semibold">Edit</button>
                                @endif

                                @if ($canDeleteCustomer)
                                    <form action="{{ route('master.customers.destroy', $c) }}" method="POST" class="inline" onsubmit="return confirm('Hapus pelanggan {{ $c->code }}?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-rose-600 hover:underline font-semibold">Hapus</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-8 text-center text-slate-400">Belum ada data pelanggan.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @include('partials.pagination', ['paginator' => $customers, 'showPerPage' => true])
    </div>

    {{-- Modal Detail Pelanggan --}}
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
                        <h3 class="text-sm font-bold" x-text="detailModal.data?.name || 'Detail Pelanggan'"></h3>
                        <p class="text-[11px] text-cyan-300 font-mono" x-text="detailModal.data?.code || ''"></p>
                    </div>
                    <button type="button" @click="detailModal.open = false" class="text-slate-400 hover:text-white">✕</button>
                </div>
                <div class="p-6 space-y-3" x-if="detailModal.data">
                    <div class="grid grid-cols-2 gap-3 bg-slate-50 rounded-xl p-3.5 border border-slate-100">
                        <div><span class="text-slate-400 block">Tipe</span><span class="font-semibold text-slate-800" x-text="detailModal.data.type_label"></span></div>
                        <div><span class="text-slate-400 block">Currency & Termin</span><span class="font-mono font-semibold text-slate-800" x-text="`${detailModal.data.currency_code} · TOP ${detailModal.data.payment_terms_days} hari`"></span></div>
                        <div><span class="text-slate-400 block">NPWP / Tax ID</span><span class="font-mono text-slate-800" x-text="detailModal.data.tax_id || '-'"></span></div>
                        <div><span class="text-slate-400 block">NIB / Izin KB</span><span class="font-mono text-slate-800" x-text="detailModal.data.nib_license || '-'"></span></div>
                        <div><span class="text-slate-400 block">Kontak (PIC)</span><span class="text-slate-800" x-text="detailModal.data.contact_person || '-'"></span></div>
                        <div><span class="text-slate-400 block">Telepon / Email</span><span class="text-slate-800" x-text="[detailModal.data.phone, detailModal.data.email].filter(Boolean).join(' · ') || '-'"></span></div>
                    </div>
                    <div>
                        <span class="text-slate-400 block font-semibold">Alamat Penagihan</span>
                        <p class="text-slate-700 mt-0.5" x-text="detailModal.data.address || '-'"></p>
                    </div>
                    <div>
                        <span class="text-slate-400 block font-semibold">Alamat Pengiriman</span>
                        <p class="text-slate-700 mt-0.5" x-text="detailModal.data.shipping_address || '-'"></p>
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

    {{-- Modal Create / Edit Pelanggan --}}
    @if ($canCreateCustomer || $canUpdateCustomer)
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
                    <h3 class="text-sm font-bold" x-text="modal.isEdit ? 'Edit Pelanggan' : 'Tambah Pelanggan'"></h3>
                    <button type="button" @click="modal.open = false" class="text-slate-400 hover:text-white">✕</button>
                </div>

                <form :action="modal.action" method="POST" class="p-6 space-y-3">
                    @csrf
                    <template x-if="modal.isEdit"><input type="hidden" name="_method" value="PUT"></template>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label class="font-semibold text-slate-700">Kode Pelanggan</label>
                            <input type="text" name="code" x-model="modal.form.code" required class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 uppercase font-mono">
                        </div>
                        <div class="sm:col-span-2">
                            <label class="font-semibold text-slate-700">Nama Pelanggan / Perusahaan</label>
                            <input type="text" name="name" x-model="modal.form.name" required class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label class="font-semibold text-slate-700">Tipe Pelanggan</label>
                            <select name="customer_type" x-model="modal.form.customer_type" @change="onTypeChange()" class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 bg-white">
                                <option value="DOMESTIC">Domestik</option>
                                <option value="EXPORT">Export</option>
                                <option value="BONDED_ZONE">Kawasan Berikat</option>
                                <option value="RETAIL">Retail</option>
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
                            <label class="font-semibold text-slate-700">Credit Limit</label>
                            <input type="number" step="0.01" min="0" name="credit_limit" x-model="modal.form.credit_limit" required class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 font-mono">
                        </div>
                        <div>
                            <label class="font-semibold text-slate-700">Diskon (%)</label>
                            <input type="number" step="0.01" min="0" max="100" name="discount_percent" x-model="modal.form.discount_percent" required class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 font-mono">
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
                            <label class="font-semibold text-slate-700">Alamat Penagihan</label>
                            <textarea name="address" rows="2" x-model="modal.form.address" class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2"></textarea>
                        </div>
                        <div>
                            <label class="font-semibold text-slate-700">Alamat Pengiriman</label>
                            <textarea name="shipping_address" rows="2" x-model="modal.form.shipping_address" class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2"></textarea>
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
function customerMaster(cfg) {
    const emptyForm = () => ({
        code: '',
        name: '',
        customer_type: 'DOMESTIC',
        tax_id: '',
        nib_license: '',
        contact_person: '',
        phone: '',
        email: '',
        country: 'Indonesia',
        city: '',
        postal_code: '',
        address: '',
        shipping_address: '',
        currency_code: cfg.defaultCurrency || 'IDR',
        payment_terms_days: 30,
        credit_limit: 0,
        discount_percent: 0,
        is_bonded_zone: false,
        is_active: true,
        notes: '',
    });

    return {
        customers: cfg.customers || [],
        currencies: cfg.currencies || [],
        canCreate: Boolean(cfg.canCreate),
        canUpdate: Boolean(cfg.canUpdate),
        canDelete: Boolean(cfg.canDelete),
        urls: cfg.urls,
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
        onTypeChange() {
            if (this.modal.form.customer_type === 'BONDED_ZONE') {
                this.modal.form.is_bonded_zone = true;
            }
        },
        openDetailById(id) {
            const found = this.customers.find(c => Number(c.id) === Number(id));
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
            const found = this.customers.find(c => Number(c.id) === Number(id));
            if (found) this.openModal(found);
        },
    };
}
</script>
@endsection