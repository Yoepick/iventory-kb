@extends('layouts.app')

@section('title', 'Bill of Materials (BOM)')
@section('page_title', 'Bill of Materials (BOM)')
@section('page_subtitle', 'Struktur komponen, rasio pemakaian & persentase scrap/allowance')

@section('content')
@php
    $authUser = auth()->user();
    $authEmp = $authUser instanceof \App\Models\Employee
        ? $authUser
        : ($authUser?->employee ?? $authUser);

    if ($authEmp && method_exists($authEmp, 'loadMissing')) {
        $authEmp->loadMissing('jobLevel.roles.permissions');
    }

    $hasBomPerm = function (string $action) use ($authEmp, $abilities): bool {
        if (isset($abilities) && array_key_exists($action, $abilities)) {
            if ((bool) $abilities[$action]) {
                return true;
            }
        }
        if (
            \App\Support\PermissionGate::allows('bom', $action)
            || \App\Support\PermissionGate::allows('boms', $action)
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
            'view'    => ['menu.boms.view', 'boms.view', 'bom.view', 'boms.all', 'bom.all', 'menu.master.view'],
            'create'  => ['boms.create', 'bom.create', 'boms.all', 'bom.all'],
            'update'  => ['boms.update', 'bom.update', 'boms.all', 'bom.all'],
            'approve' => ['boms.approve', 'bom.approve', 'boms.update', 'bom.update', 'boms.all', 'bom.all'],
            'delete'  => ['boms.delete', 'bom.delete', 'boms.all', 'bom.all'],
            default   => ["boms.{$action}", "bom.{$action}", 'boms.all', 'bom.all'],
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

    $canCreateBom  = $hasBomPerm('create');
    $canUpdateBom  = $hasBomPerm('update');
    $canApproveBom = $hasBomPerm('approve');
    $canDeleteBom  = $hasBomPerm('delete');

    $itemOptions = collect($items)->map(fn ($it) => [
        'value' => (string) $it->id,
        'label' => "{$it->sku} — {$it->name}",
    ])->values()->all();
@endphp

<div x-data="bomPage({ items: @js($itemOptions), units: @js($units) })" class="space-y-5">
    <div class="flex flex-wrap justify-between gap-3 bg-white rounded-2xl border p-4 shadow-sm">
        <form method="GET" class="flex gap-2">
            <input type="text" name="q" value="{{ $search }}" placeholder="Cari kode BOM / SKU..." class="text-xs rounded-xl border px-3 py-2 w-60">
            <button type="submit" class="px-3.5 py-2 rounded-xl border text-xs font-semibold hover:bg-slate-50">Cari</button>
        </form>

        @if ($canCreateBom)
            <button type="button" @click="open = true" class="px-4 py-2 rounded-xl bg-gradient-to-r from-indigo-600 to-cyan-600 text-white text-xs font-semibold shadow-sm hover:opacity-95">
                + Buat BOM
            </button>
        @endif
    </div>

    @foreach ($boms as $bom)
        <div class="bg-white rounded-2xl border shadow-sm overflow-hidden">
            <div class="px-5 py-3.5 bg-slate-900 text-white flex flex-wrap items-center justify-between gap-3">
                <div>
                    <span class="font-mono text-xs font-bold text-cyan-300">{{ $bom->bom_code }}</span>
                    <span class="ml-2 px-2 py-0.5 rounded bg-white/10 text-[10px]">{{ $bom->version }}</span>
                    <span class="ml-2 px-2 py-0.5 rounded text-[10px] font-semibold {{ $bom->is_active ? 'bg-emerald-500/20 text-emerald-300' : 'bg-amber-500/20 text-amber-300' }}">
                        {{ $bom->is_active ? 'Aktif' : 'Draft' }}
                    </span>
                    <p class="text-sm font-bold mt-0.5">{{ $bom->finishedItem?->sku }} — {{ $bom->finishedItem?->name }}</p>
                </div>
                <div class="flex items-center gap-3">
                    <span class="font-mono text-xs text-emerald-300">{{ number_format($bom->output_qty, 2) }} {{ $bom->unit?->code }}</span>

                    @if ($canApproveBom && ! $bom->is_active && \Illuminate\Support\Facades\Route::has('master.boms.approve'))
                        <form action="{{ route('master.boms.approve', $bom) }}" method="POST" class="inline">
                            @csrf
                            <button type="submit" class="px-2.5 py-1 rounded-lg bg-amber-500/20 text-amber-200 hover:bg-amber-500/30 text-xs font-semibold">
                                Approve
                            </button>
                        </form>
                    @endif

                    @if ($canUpdateBom && \Illuminate\Support\Facades\Route::has('master.boms.update'))
                        <button
                            type="button"
                            @click="openEdit(@js([
                                'id' => $bom->id,
                                'bom_code' => $bom->bom_code,
                                'version' => $bom->version,
                                'output_qty' => (float) $bom->output_qty,
                                'unit_id' => $bom->unit_id,
                                'notes' => $bom->notes,
                                'is_active' => (bool) $bom->is_active,
                                'url' => route('master.boms.update', $bom),
                            ]))"
                            class="px-2.5 py-1 rounded-lg bg-white/10 text-white hover:bg-white/20 text-xs font-semibold"
                        >
                            Edit
                        </button>
                    @endif

                    @if ($canDeleteBom)
                        <form action="{{ route('master.boms.destroy', $bom) }}" method="POST" class="inline" onsubmit="return confirm('Hapus BOM?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="text-rose-300 hover:text-rose-200 text-xs font-semibold">Hapus</button>
                        </form>
                    @endif
                </div>
            </div>

            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-slate-600 text-[10px] uppercase">
                    <tr>
                        <th class="px-4 py-2.5">Komponen</th>
                        <th class="px-4 py-2.5">UOM</th>
                        <th class="px-4 py-2.5 text-right">Rasio</th>
                        <th class="px-4 py-2.5 text-right">Scrap %</th>
                        <th class="px-4 py-2.5 text-right">Kebutuhan / 100</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($bom->items as $row)
                        <tr>
                            <td class="px-4 py-2.5">{{ $row->componentItem?->sku }} · {{ $row->componentItem?->name }}</td>
                            <td class="px-4 py-2.5 font-mono">{{ $row->unit?->code }}</td>
                            <td class="px-4 py-2.5 text-right font-mono">{{ number_format($row->usage_ratio, 4) }}</td>
                            <td class="px-4 py-2.5 text-right font-mono text-amber-700">{{ number_format($row->scrap_percent, 2) }}%</td>
                            <td class="px-4 py-2.5 text-right font-mono font-bold text-indigo-700">{{ number_format($row->requiredQtyFor(100, (float) $bom->output_qty), 3) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endforeach

    @include('partials.pagination', ['paginator' => $boms, 'showPerPage' => true])

    {{-- Modal Buat BOM --}}
    @if ($canCreateBom)
    <template x-teleport="body">
        <div x-cloak x-show="open" class="inv-modal-backdrop flex items-center justify-center p-4 overflow-y-auto">
            <div @click.outside="open = false" class="bg-white rounded-2xl max-w-3xl w-full overflow-visible shadow-2xl text-xs my-auto">
                <div class="px-5 py-4 bg-slate-950 text-white font-bold flex justify-between rounded-t-2xl">
                    <span>Builder BOM</span>
                    <button type="button" @click="open = false">✕</button>
                </div>
                <form action="{{ route('master.boms.store') }}" method="POST" class="p-5 space-y-4">
                    @csrf
                    <div class="grid grid-cols-4 gap-3">
                        <div>
                            <label class="font-semibold">Kode BOM</label>
                            <input type="text" name="bom_code" required class="mt-1 w-full rounded-xl border px-3 py-2 uppercase">
                        </div>

                        {{-- Searchable Combo Box: Produk Jadi --}}
                        <div class="col-span-2 relative" @click.outside="finishedCombo.open = false">
                            <label class="font-semibold">Produk Jadi</label>
                            <input type="hidden" name="finished_item_id" :value="finishedCombo.value" required>
                            <div class="relative mt-1">
                                <input
                                    type="text"
                                    x-model="finishedCombo.query"
                                    @focus="finishedCombo.open = true; filterFinished()"
                                    @input="finishedCombo.open = true; filterFinished(); syncFinishedExact()"
                                    @keydown.down.prevent="moveFinished(1)"
                                    @keydown.up.prevent="moveFinished(-1)"
                                    @keydown.enter.prevent="commitFinished()"
                                    @keydown.escape="finishedCombo.open = false"
                                    placeholder="Ketik SKU / nama produk jadi..."
                                    autocomplete="off"
                                    class="w-full rounded-xl border px-3 py-2 pr-8 bg-white"
                                >
                                <button
                                    type="button"
                                    @click="finishedCombo.open = !finishedCombo.open; if (finishedCombo.open) filterFinished()"
                                    class="absolute inset-y-0 right-0 px-2.5 text-slate-400 hover:text-slate-700 text-[10px]"
                                    tabindex="-1"
                                >▾</button>
                            </div>
                            <div
                                x-cloak
                                x-show="finishedCombo.open"
                                x-transition.opacity.duration.100ms
                                class="absolute z-[10010] mt-1 max-h-56 w-full overflow-y-auto rounded-xl border border-slate-200 bg-white shadow-xl divide-y divide-slate-50"
                            >
                                <template x-for="(opt, oIdx) in finishedCombo.filtered" :key="'fg-' + opt.value + '-' + oIdx">
                                    <button
                                        type="button"
                                        @mousedown.prevent="selectFinished(opt)"
                                        @mouseenter="finishedCombo.active = oIdx"
                                        class="w-full text-left px-3 py-2 transition truncate"
                                        :class="oIdx === finishedCombo.active ? 'bg-indigo-600 text-white' : (opt.value === String(finishedCombo.value) ? 'bg-indigo-50 text-indigo-900 font-semibold' : 'text-slate-700 hover:bg-slate-50')"
                                        x-text="opt.label"
                                    ></button>
                                </template>
                                <div x-show="finishedCombo.filtered.length === 0" class="px-3 py-2.5 text-slate-400 italic">
                                    Item tidak ditemukan.
                                </div>
                            </div>
                        </div>

                        <div>
                            <label class="font-semibold">Versi</label>
                            <input type="text" name="version" value="v1.0" class="mt-1 w-full rounded-xl border px-3 py-2">
                        </div>
                    </div>

                    <div class="grid grid-cols-3 gap-3">
                        <div>
                            <label class="font-semibold">Output Qty</label>
                            <input type="number" step="0.0001" name="output_qty" value="1" class="mt-1 w-full rounded-xl border px-3 py-2">
                        </div>
                        <div>
                            <label class="font-semibold">Satuan</label>
                            <select name="unit_id" class="mt-1 w-full rounded-xl border px-3 py-2 bg-white">
                                @foreach($units as $u)
                                    <option value="{{ $u->id }}">{{ $u->code }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="font-semibold">Catatan</label>
                            <input type="text" name="notes" class="mt-1 w-full rounded-xl border px-3 py-2">
                        </div>
                    </div>

                    <div class="border rounded-xl p-3 bg-slate-50 space-y-2">
                        <div class="flex justify-between items-center">
                            <span class="font-bold">Komponen</span>
                            <button type="button" @click="addRow()" class="px-2.5 py-1 rounded bg-indigo-600 text-white font-semibold">+ Baris</button>
                        </div>

                        <template x-for="(row, idx) in rows" :key="row._key">
                            <div class="grid grid-cols-12 gap-2 items-start">
                                {{-- Searchable Combo Box: Komponen --}}
                                <div class="col-span-5 relative" @click.outside="row.comboOpen = false">
                                    <input type="hidden" :name="`components[${idx}][component_item_id]`" :value="row.component_item_id" required>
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
                                            placeholder="Ketik SKU / nama komponen..."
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
                                        <template x-for="(opt, cIdx) in row.filtered" :key="'cmp-' + row._key + '-' + opt.value + '-' + cIdx">
                                            <button
                                                type="button"
                                                @mousedown.prevent="selectRowOption(row, opt)"
                                                @mouseenter="row.active = cIdx"
                                                class="w-full text-left px-3 py-1.5 transition truncate"
                                                :class="cIdx === row.active ? 'bg-indigo-600 text-white' : (opt.value === String(row.component_item_id) ? 'bg-indigo-50 text-indigo-900 font-semibold' : 'text-slate-700 hover:bg-slate-50')"
                                                x-text="opt.label"
                                            ></button>
                                        </template>
                                        <div x-show="row.filtered.length === 0" class="px-3 py-2 text-slate-400 italic">
                                            Komponen tidak ditemukan.
                                        </div>
                                    </div>
                                </div>

                                <select :name="`components[${idx}][unit_id]`" x-model="row.unit_id" class="col-span-2 rounded-lg border bg-white px-2 py-1.5">
                                    @foreach($units as $u)
                                        <option value="{{ $u->id }}">{{ $u->code }}</option>
                                    @endforeach
                                </select>
                                <input type="number" step="0.0001" :name="`components[${idx}][usage_ratio]`" x-model="row.usage_ratio" class="col-span-2 rounded-lg border bg-white px-2 py-1.5">
                                <input type="number" step="0.01" :name="`components[${idx}][scrap_percent]`" x-model="row.scrap_percent" class="col-span-2 rounded-lg border bg-white px-2 py-1.5">
                                <button type="button" @click="removeRow(idx)" class="col-span-1 py-1.5 text-rose-600 font-bold">✕</button>
                            </div>
                        </template>
                    </div>

                    <div class="flex justify-end gap-2">
                        <button type="button" @click="open = false" class="px-4 py-2 rounded-xl border">Batal</button>
                        <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 text-white font-semibold">Simpan</button>
                    </div>
                </form>
            </div>
        </div>
    </template>
    @endif

    {{-- Modal Edit BOM --}}
    @if ($canUpdateBom)
    <template x-teleport="body">
        <div x-cloak x-show="editModal.open" class="inv-modal-backdrop flex items-center justify-center p-4 overflow-y-auto">
            <div @click.outside="editModal.open = false" class="bg-white rounded-2xl max-w-lg w-full overflow-hidden shadow-2xl text-xs my-auto">
                <div class="px-5 py-4 bg-slate-950 text-white font-bold flex justify-between">
                    <span x-text="`Edit BOM · ${editModal.bom_code}`"></span>
                    <button type="button" @click="editModal.open = false">✕</button>
                </div>
                <form :action="editModal.url" method="POST" class="p-5 space-y-3">
                    @csrf
                    @method('PUT')
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="font-semibold">Versi</label>
                            <input type="text" name="version" x-model="editModal.version" required class="mt-1 w-full rounded-xl border px-3 py-2">
                        </div>
                        <div>
                            <label class="font-semibold">Output Qty</label>
                            <input type="number" step="0.0001" name="output_qty" x-model="editModal.output_qty" required class="mt-1 w-full rounded-xl border px-3 py-2">
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="font-semibold">Satuan</label>
                            <select name="unit_id" x-model="editModal.unit_id" class="mt-1 w-full rounded-xl border px-3 py-2 bg-white">
                                @foreach($units as $u)
                                    <option value="{{ $u->id }}">{{ $u->code }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="font-semibold">Catatan</label>
                            <input type="text" name="notes" x-model="editModal.notes" class="mt-1 w-full rounded-xl border px-3 py-2">
                        </div>
                    </div>
                    <label class="flex items-center gap-2">
                        <input type="checkbox" name="is_active" value="1" :checked="editModal.is_active" class="rounded border-slate-300 text-indigo-600">
                        <span>Aktif</span>
                    </label>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="editModal.open = false" class="px-4 py-2 rounded-xl border">Batal</button>
                        <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 text-white font-semibold">Simpan Perubahan</button>
                    </div>
                </form>
            </div>
        </div>
    </template>
    @endif
</div>

<script>
let bomRowUid = 1;

function bomPage(cfg) {
    const items = Array.isArray(cfg.items) ? cfg.items : [];
    const firstItem = items[0] || { value: '', label: '' };
    const dUnit = cfg.units?.[0]?.id ?? '';

    const makeRow = (scrap = 0) => ({
        _key: bomRowUid++,
        component_item_id: firstItem.value,
        query: firstItem.label,
        unit_id: dUnit,
        usage_ratio: 1,
        scrap_percent: scrap,
        comboOpen: false,
        filtered: items.slice(0, 50),
        active: 0,
    });

    return {
        open: false,
        items,
        editModal: { open: false, url: '', bom_code: '', version: '', output_qty: 1, unit_id: dUnit, notes: '', is_active: true },
        finishedCombo: {
            value: firstItem.value,
            query: firstItem.label,
            open: false,
            filtered: items.slice(0, 50),
            active: 0,
        },
        rows: [makeRow(2)],

        // Produk Jadi combo helpers
        filterFinished() {
            const q = (this.finishedCombo.query || '').toLowerCase().trim();
            const list = !q ? this.items : this.items.filter((o) => o.label.toLowerCase().includes(q));
            this.finishedCombo.filtered = list.slice(0, 50);
            this.finishedCombo.active = 0;
        },
        syncFinishedExact() {
            const q = (this.finishedCombo.query || '').toLowerCase().trim();
            const exact = this.items.find((o) => o.label.toLowerCase() === q);
            this.finishedCombo.value = exact ? exact.value : '';
        },
        selectFinished(opt) {
            this.finishedCombo.value = opt.value;
            this.finishedCombo.query = opt.label;
            this.finishedCombo.open = false;
        },
        moveFinished(delta) {
            if (!this.finishedCombo.filtered.length) return;
            this.finishedCombo.active = (this.finishedCombo.active + delta + this.finishedCombo.filtered.length) % this.finishedCombo.filtered.length;
        },
        commitFinished() {
            if (this.finishedCombo.open && this.finishedCombo.filtered[this.finishedCombo.active]) {
                this.selectFinished(this.finishedCombo.filtered[this.finishedCombo.active]);
            }
        },

        // Komponen combo helpers
        filterRow(row) {
            const q = (row.query || '').toLowerCase().trim();
            const list = !q ? this.items : this.items.filter((o) => o.label.toLowerCase().includes(q));
            row.filtered = list.slice(0, 50);
            row.active = 0;
        },
        syncRowExact(row) {
            const q = (row.query || '').toLowerCase().trim();
            const exact = this.items.find((o) => o.label.toLowerCase() === q);
            row.component_item_id = exact ? exact.value : '';
        },
        selectRowOption(row, opt) {
            row.component_item_id = opt.value;
            row.query = opt.label;
            row.comboOpen = false;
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

        addRow() { this.rows.push(makeRow(0)); },
        removeRow(i) { if (this.rows.length > 1) this.rows.splice(i, 1); },
        openEdit(payload) { this.editModal = { open: true, ...payload }; },
    };
}
</script>
@endsection