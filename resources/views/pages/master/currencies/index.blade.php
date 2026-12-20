@extends('layouts.app')

@section('title', 'Master Currency')
@section('page_title', 'Master Currency')
@section('page_subtitle', 'Kode mata uang, kurs ke IDR, kalkulator konversi & riwayat kurs')

@section('content')
@php
    $authUser = auth()->user();
    $authEmp = $authUser instanceof \App\Models\Employee
        ? $authUser
        : ($authUser?->employee ?? $authUser);

    if ($authEmp && method_exists($authEmp, 'loadMissing')) {
        $authEmp->loadMissing('jobLevel.roles.permissions');
    }

    $hasCurrencyPerm = function (string $action) use ($authEmp, $abilities): bool {
        if (isset($abilities) && array_key_exists($action, $abilities)) {
            if ((bool) $abilities[$action]) {
                return true;
            }
        }
        if (
            \App\Support\PermissionGate::allows('currency', $action)
            || \App\Support\PermissionGate::allows('currencies', $action)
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
            'view'   => ['menu.currencies.view', 'currencies.view', 'currency.view', 'currencies.all', 'currency.all', 'menu.master.view'],
            'create' => ['currencies.create', 'currency.create', 'currencies.all', 'currency.all'],
            'update' => ['currencies.update', 'currency.update', 'currencies.all', 'currency.all'],
            'delete' => ['currencies.delete', 'currency.delete', 'currencies.all', 'currency.all'],
            default  => ["currencies.{$action}", "currency.{$action}", 'currencies.all', 'currency.all'],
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

    $canCreateCurrency = $hasCurrencyPerm('create');
    $canUpdateCurrency = $hasCurrencyPerm('update');
    $canDeleteCurrency = $hasCurrencyPerm('delete');
@endphp

<div
    x-data="currencyMaster({
        currencies: @js($allCurrencies),
        storeUrl: @js(route('master.currencies.store')),
    })"
    class="space-y-5"
>
    {{-- KPI Strip --}}
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="bg-white rounded-2xl border p-4 shadow-sm border-t-4 border-t-slate-900">
            <p class="text-[11px] font-bold text-slate-500 uppercase">Total Currency</p>
            <p class="text-2xl font-extrabold mt-1">{{ $stats['total'] }}</p>
        </div>
        <div class="bg-white rounded-2xl border p-4 shadow-sm border-t-4 border-t-emerald-500">
            <p class="text-[11px] font-bold text-emerald-700 uppercase">Aktif</p>
            <p class="text-2xl font-extrabold mt-1">{{ $stats['active'] }}</p>
        </div>
        <div class="bg-white rounded-2xl border p-4 shadow-sm border-t-4 border-t-indigo-600">
            <p class="text-[11px] font-bold text-indigo-700 uppercase">Base Currency</p>
            <p class="text-2xl font-extrabold mt-1 font-mono">{{ $stats['base'] }}</p>
        </div>
    </div>

    {{-- Kalkulator Konversi Cepat --}}
    <div class="bg-white rounded-2xl border p-4 shadow-sm">
        <div class="flex flex-wrap items-end gap-3 text-xs">
            <div class="w-36">
                <label class="font-semibold text-slate-600">Nominal</label>
                <input type="number" step="0.01" x-model.number="calc.amount" class="mt-1 w-full rounded-xl border px-3 py-2 font-mono">
            </div>
            <div class="w-32">
                <label class="font-semibold text-slate-600">Dari</label>
                <select x-model="calc.from" class="mt-1 w-full rounded-xl border px-2.5 py-2 bg-white font-mono">
                    <template x-for="c in currencies" :key="c.code">
                        <option :value="c.code" x-text="c.code"></option>
                    </template>
                </select>
            </div>
            <div class="w-32">
                <label class="font-semibold text-slate-600">Ke</label>
                <select x-model="calc.to" class="mt-1 w-full rounded-xl border px-2.5 py-2 bg-white font-mono">
                    <template x-for="c in currencies" :key="c.code">
                        <option :value="c.code" x-text="c.code"></option>
                    </template>
                </select>
            </div>
            <div class="flex-1 min-w-[200px] rounded-xl bg-slate-950 text-white px-4 py-2.5 flex items-center justify-between">
                <span class="text-slate-400">Hasil Konversi</span>
                <span class="font-mono font-bold text-cyan-300" x-text="convertedText()"></span>
            </div>
        </div>
    </div>

    {{-- Filter & Tombol Tambah --}}
    <div class="bg-white rounded-2xl border p-4 shadow-sm flex flex-wrap justify-between gap-3">
        <form method="GET" class="flex gap-2">
            <input type="text" name="q" value="{{ $search }}" placeholder="Cari kode / nama / simbol..." class="text-xs rounded-xl border px-3 py-2 w-60">
            <button type="submit" class="px-3.5 py-2 rounded-xl border text-xs font-semibold hover:bg-slate-50">Cari</button>
        </form>

        @if ($canCreateCurrency)
            <button
                type="button"
                @click="openCreate()"
                class="px-4 py-2 rounded-xl bg-slate-950 text-white text-xs font-semibold hover:bg-slate-800 transition"
            >+ Tambah Currency</button>
        @endif
    </div>

    {{-- Tabel Currency --}}
    <div class="bg-white rounded-2xl border shadow-sm overflow-hidden">
        <table class="w-full text-left text-xs">
            <thead class="bg-slate-950 text-slate-200 uppercase text-[10px]">
                <tr>
                    <th class="px-4 py-3">Kode</th>
                    <th class="px-4 py-3">Nama</th>
                    <th class="px-4 py-3">Simbol</th>
                    <th class="px-4 py-3 text-center">Desimal</th>
                    <th class="px-4 py-3 text-right">Kurs ke IDR</th>
                    <th class="px-4 py-3">Efektif</th>
                    <th class="px-4 py-3 text-center">Status</th>
                    <th class="px-4 py-3 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($currencies as $c)
                    <tr class="hover:bg-slate-50">
                        <td class="px-4 py-3 font-mono font-bold">
                            {{ $c->code }}
                            @if ($c->is_base)
                                <span class="ml-1.5 px-1.5 py-0.5 rounded bg-indigo-100 text-indigo-700 text-[10px] font-sans font-semibold">BASE</span>
                            @endif
                        </td>
                        <td class="px-4 py-3">{{ $c->name }}</td>
                        <td class="px-4 py-3 font-mono">{{ $c->symbol }}</td>
                        <td class="px-4 py-3 text-center font-mono">{{ $c->decimal_places }}</td>
                        <td class="px-4 py-3 text-right font-mono">{{ number_format($c->exchange_rate_to_idr, 4) }}</td>
                        <td class="px-4 py-3 font-mono text-slate-500">{{ optional($c->rate_effective_date)->format('Y-m-d') ?: '-' }}</td>
                        <td class="px-4 py-3 text-center">
                            @if ($c->is_active)
                                <span class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 text-[10px] font-semibold">Aktif</span>
                            @else
                                <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-500 text-[10px] font-semibold">Nonaktif</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right space-x-2 whitespace-nowrap">
                            @if ($canUpdateCurrency)
                                <button
                                    type="button"
                                    @click='openEdit(@json($c), "{{ route('master.currencies.update', $c) }}")'
                                    class="text-indigo-600 font-semibold hover:underline"
                                >Edit</button>
                            @endif

                            @if ($canDeleteCurrency && ! $c->is_base)
                                <form action="{{ route('master.currencies.destroy', $c) }}" method="POST" class="inline" onsubmit="return confirm('Hapus currency ini?')">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="text-rose-600 font-semibold hover:underline">Hapus</button>
                                </form>
                            @endif

                            @unless ($canUpdateCurrency || ($canDeleteCurrency && ! $c->is_base))
                                <span class="text-slate-400">—</span>
                            @endunless
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="px-4 py-6 text-center text-slate-400">Belum ada data currency.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
        @include('partials.pagination', ['paginator' => $currencies, 'showPerPage' => true])
    </div>

    {{-- Riwayat Kurs --}}
    <div class="bg-white rounded-2xl border shadow-sm overflow-hidden">
        <div class="px-4 py-3 border-b text-xs font-bold text-slate-800">Riwayat Kurs Terakhir</div>
        <table class="w-full text-left text-xs">
            <thead class="bg-slate-50 text-slate-600 uppercase text-[10px]">
                <tr>
                    <th class="px-4 py-2.5">Tanggal</th>
                    <th class="px-4 py-2.5">Currency</th>
                    <th class="px-4 py-2.5">Tipe</th>
                    <th class="px-4 py-2.5 text-right">Kurs ke IDR</th>
                    <th class="px-4 py-2.5">Catatan</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($recentRates as $r)
                    <tr>
                        <td class="px-4 py-2 font-mono">{{ optional($r->effective_date)->format('Y-m-d') }}</td>
                        <td class="px-4 py-2 font-mono font-bold">{{ $r->currency?->code }}</td>
                        <td class="px-4 py-2"><span class="px-2 py-0.5 rounded bg-slate-100 text-[10px] font-semibold">{{ $r->rate_type }}</span></td>
                        <td class="px-4 py-2 text-right font-mono">{{ number_format($r->rate_to_idr, 4) }}</td>
                        <td class="px-4 py-2 text-slate-500">{{ $r->notes ?: '-' }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-4 py-4 text-center text-slate-400">Belum ada riwayat kurs.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
         @include('partials.pagination', ['paginator' => $currencies, 'showPerPage' => true])
    </div>

    {{-- Modal Create / Edit --}}
    @if ($canCreateCurrency || $canUpdateCurrency)
        <template x-teleport="body">
            <div x-cloak x-show="open" @keydown.escape.window="open=false" class="inv-modal-backdrop flex items-center justify-center p-4">
                <div @click.outside="open=false" class="bg-white rounded-2xl max-w-md w-full overflow-hidden shadow-2xl text-xs">
                    <div class="px-5 py-4 bg-slate-950 text-white font-bold flex justify-between">
                        <span x-text="isEdit ? 'Edit Currency' : 'Tambah Currency'"></span>
                        <button type="button" @click="open=false" class="text-slate-400 hover:text-white">✕</button>
                    </div>
                    <form :action="action" method="POST" class="p-5 space-y-3">
                        @csrf
                        <template x-if="isEdit"><input type="hidden" name="_method" value="PUT"></template>
                        <div class="grid grid-cols-2 gap-3">
                            <div><label class="font-semibold">Kode</label><input type="text" name="code" x-model="form.code" required class="mt-1 w-full rounded-xl border px-3 py-2 uppercase" placeholder="USD"></div>
                            <div><label class="font-semibold">Simbol</label><input type="text" name="symbol" x-model="form.symbol" required class="mt-1 w-full rounded-xl border px-3 py-2" placeholder="$"></div>
                        </div>
                        <div><label class="font-semibold">Nama Mata Uang</label><input type="text" name="name" x-model="form.name" required class="mt-1 w-full rounded-xl border px-3 py-2" placeholder="US Dollar"></div>
                        <div class="grid grid-cols-2 gap-3">
                            <div><label class="font-semibold">Desimal</label><input type="number" min="0" max="6" name="decimal_places" x-model="form.decimal_places" required class="mt-1 w-full rounded-xl border px-3 py-2"></div>
                            <div><label class="font-semibold">Kurs ke IDR</label><input type="number" step="0.000001" name="exchange_rate_to_idr" x-model="form.exchange_rate_to_idr" required class="mt-1 w-full rounded-xl border px-3 py-2"></div>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div><label class="font-semibold">Tanggal Efektif</label><input type="date" name="rate_effective_date" x-model="form.rate_effective_date" class="mt-1 w-full rounded-xl border px-3 py-2"></div>
                            <div>
                                <label class="font-semibold">Tipe Kurs</label>
                                <select name="rate_type" x-model="form.rate_type" class="mt-1 w-full rounded-xl border px-2.5 py-2 bg-white">
                                    <option value="INTERNAL">INTERNAL</option>
                                    <option value="SPOT">SPOT</option>
                                    <option value="TAX_BC">TAX_BC</option>
                                </select>
                            </div>
                        </div>
                        <div class="flex items-center gap-5 pt-1">
                            <label class="flex items-center gap-2"><input type="checkbox" name="is_base" value="1" :checked="form.is_base"> <span>Base Currency</span></label>
                            <label class="flex items-center gap-2"><input type="checkbox" name="is_active" value="1" :checked="form.is_active"> <span>Aktif</span></label>
                        </div>
                        <div class="flex justify-end gap-2 pt-2">
                            <button type="button" @click="open=false" class="px-4 py-2 rounded-xl border">Batal</button>
                            <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 text-white font-semibold">Simpan</button>
                        </div>
                    </form>
                </div>
            </div>
        </template>
    @endif
</div>

<script>
function currencyMaster(cfg) {
    const today = new Date().toISOString().slice(0, 10);
    return {
        currencies: cfg.currencies || [],
        open: false,
        isEdit: false,
        action: cfg.storeUrl,
        form: {
            code: '', name: '', symbol: '', decimal_places: 2,
            exchange_rate_to_idr: 1, rate_effective_date: today, rate_type: 'INTERNAL',
            is_base: false, is_active: true,
        },
        calc: { amount: 100, from: 'USD', to: 'IDR' },
        openCreate() {
            this.isEdit = false;
            this.action = cfg.storeUrl;
            this.form = {
                code: '', name: '', symbol: '', decimal_places: 2,
                exchange_rate_to_idr: 1, rate_effective_date: today, rate_type: 'INTERNAL',
                is_base: false, is_active: true,
            };
            this.open = true;
        },
        openEdit(item, updateUrl) {
            this.isEdit = true;
            this.action = updateUrl;
            this.form = {
                code: item.code,
                name: item.name,
                symbol: item.symbol,
                decimal_places: item.decimal_places ?? 2,
                exchange_rate_to_idr: item.exchange_rate_to_idr ?? 1,
                rate_effective_date: (item.rate_effective_date || today).slice(0, 10),
                rate_type: 'INTERNAL',
                is_base: Boolean(item.is_base),
                is_active: Boolean(item.is_active),
            };
            this.open = true;
        },
        convertedText() {
            const fromObj = this.currencies.find(c => c.code === this.calc.from);
            const toObj = this.currencies.find(c => c.code === this.calc.to);
            if (!fromObj || !toObj) return '-';
            const rateFrom = fromObj.is_base ? 1 : Number(fromObj.exchange_rate_to_idr || 1);
            const rateTo = toObj.is_base ? 1 : Number(toObj.exchange_rate_to_idr || 1);
            const amount = Number(this.calc.amount || 0);
            const result = (amount * rateFrom) / Math.max(rateTo, 0.000001);
            const decimals = Number(toObj.decimal_places ?? 2);
            return `${toObj.symbol} ${result.toLocaleString('id-ID', { minimumFractionDigits: decimals, maximumFractionDigits: decimals })}`;
        },
    };
}
</script>
@endsection