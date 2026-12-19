@extends('layouts.app')

@section('title', 'Bill of Materials (BOM)')
@section('page_title', 'Bill of Materials (BOM)')
@section('page_subtitle', 'Struktur komponen, rasio pemakaian & persentase scrap/allowance')

@section('content')
<div x-data="bomPage({ items: @js($items), units: @js($units) })" class="space-y-5">
    <div class="flex flex-wrap justify-between gap-3 bg-white rounded-2xl border p-4 shadow-sm">
        <form method="GET" class="flex gap-2">
            <input type="text" name="q" value="{{ $search }}" placeholder="Cari kode BOM / SKU..." class="text-xs rounded-xl border px-3 py-2 w-60">
            <button type="submit" class="px-3.5 py-2 rounded-xl border text-xs font-semibold hover:bg-slate-50">Cari</button>
        </form>

        @canAction('bom', 'create')
            <button type="button" @click="open = true" class="px-4 py-2 rounded-xl bg-gradient-to-r from-indigo-600 to-cyan-600 text-white text-xs font-semibold shadow-sm hover:opacity-95">
                + Buat BOM
            </button>
        @endcanAction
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

                    @canAction('bom', 'approve')
                        @if (! $bom->is_active && \Illuminate\Support\Facades\Route::has('master.boms.approve'))
                            <form action="{{ route('master.boms.approve', $bom) }}" method="POST" class="inline">
                                @csrf
                                <button type="submit" class="px-2.5 py-1 rounded-lg bg-amber-500/20 text-amber-200 hover:bg-amber-500/30 text-xs font-semibold">
                                    Approve
                                </button>
                            </form>
                        @endif
                    @endcanAction

                    @canAction('bom', 'update')
                        @if (\Illuminate\Support\Facades\Route::has('master.boms.update'))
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
                    @endcanAction

                    @canAction('bom', 'delete')
                        <form action="{{ route('master.boms.destroy', $bom) }}" method="POST" class="inline" onsubmit="return confirm('Hapus BOM?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="text-rose-300 hover:text-rose-200 text-xs font-semibold">Hapus</button>
                        </form>
                    @endcanAction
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

    {{-- Modal Buat BOM --}}
    @canAction('bom', 'create')
    <template x-teleport="body">
        <div x-cloak x-show="open" class="inv-modal-backdrop flex items-center justify-center p-4 overflow-y-auto">
            <div @click.outside="open = false" class="bg-white rounded-2xl max-w-3xl w-full overflow-hidden shadow-2xl text-xs my-auto">
                <div class="px-5 py-4 bg-slate-950 text-white font-bold flex justify-between">
                    <span>Builder BOM</span>
                    <button type="button" @click="open = false">✕</button>
                </div>
                <form action="{{ route('master.boms.store') }}" method="POST" class="p-5 space-y-4">
                    @csrf
                    <div class="grid grid-cols-4 gap-3">
                        <div><label class="font-semibold">Kode BOM</label><input type="text" name="bom_code" required class="mt-1 w-full rounded-xl border px-3 py-2 uppercase"></div>
                        <div class="col-span-2"><label class="font-semibold">Produk Jadi</label><select name="finished_item_id" class="mt-1 w-full rounded-xl border px-3 py-2 bg-white">@foreach($items as $it)<option value="{{ $it->id }}">{{ $it->sku }} — {{ $it->name }}</option>@endforeach</select></div>
                        <div><label class="font-semibold">Versi</label><input type="text" name="version" value="v1.0" class="mt-1 w-full rounded-xl border px-3 py-2"></div>
                    </div>
                    <div class="grid grid-cols-3 gap-3">
                        <div><label class="font-semibold">Output Qty</label><input type="number" step="0.0001" name="output_qty" value="1" class="mt-1 w-full rounded-xl border px-3 py-2"></div>
                        <div><label class="font-semibold">Satuan</label><select name="unit_id" class="mt-1 w-full rounded-xl border px-3 py-2 bg-white">@foreach($units as $u)<option value="{{ $u->id }}">{{ $u->code }}</option>@endforeach</select></div>
                        <div><label class="font-semibold">Catatan</label><input type="text" name="notes" class="mt-1 w-full rounded-xl border px-3 py-2"></div>
                    </div>
                    <div class="border rounded-xl p-3 bg-slate-50 space-y-2">
                        <div class="flex justify-between"><span class="font-bold">Komponen</span><button type="button" @click="addRow()" class="px-2.5 py-1 rounded bg-indigo-600 text-white font-semibold">+ Baris</button></div>
                        <template x-for="(row, idx) in rows" :key="idx">
                            <div class="grid grid-cols-12 gap-2">
                                <select :name="`components[${idx}][component_item_id]`" x-model="row.component_item_id" class="col-span-5 rounded-lg border bg-white px-2 py-1.5">@foreach($items as $it)<option value="{{ $it->id }}">{{ $it->sku }} · {{ $it->name }}</option>@endforeach</select>
                                <select :name="`components[${idx}][unit_id]`" x-model="row.unit_id" class="col-span-2 rounded-lg border bg-white px-2 py-1.5">@foreach($units as $u)<option value="{{ $u->id }}">{{ $u->code }}</option>@endforeach</select>
                                <input type="number" step="0.0001" :name="`components[${idx}][usage_ratio]`" x-model="row.usage_ratio" class="col-span-2 rounded-lg border bg-white px-2 py-1.5">
                                <input type="number" step="0.01" :name="`components[${idx}][scrap_percent]`" x-model="row.scrap_percent" class="col-span-2 rounded-lg border bg-white px-2 py-1.5">
                                <button type="button" @click="removeRow(idx)" class="col-span-1 text-rose-600 font-bold">✕</button>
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
    @endcanAction

    {{-- Modal Edit BOM --}}
    @canAction('bom', 'update')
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
                        <div><label class="font-semibold">Versi</label><input type="text" name="version" x-model="editModal.version" required class="mt-1 w-full rounded-xl border px-3 py-2"></div>
                        <div><label class="font-semibold">Output Qty</label><input type="number" step="0.0001" name="output_qty" x-model="editModal.output_qty" required class="mt-1 w-full rounded-xl border px-3 py-2"></div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="font-semibold">Satuan</label>
                            <select name="unit_id" x-model="editModal.unit_id" class="mt-1 w-full rounded-xl border px-3 py-2 bg-white">
                                @foreach($units as $u)<option value="{{ $u->id }}">{{ $u->code }}</option>@endforeach
                            </select>
                        </div>
                        <div><label class="font-semibold">Catatan</label><input type="text" name="notes" x-model="editModal.notes" class="mt-1 w-full rounded-xl border px-3 py-2"></div>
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
    @endcanAction
</div>
<script>
function bomPage(cfg) {
    const dItem = cfg.items?.[0]?.id ?? '';
    const dUnit = cfg.units?.[0]?.id ?? '';
    return {
        open: false,
        editModal: { open: false, url: '', bom_code: '', version: '', output_qty: 1, unit_id: dUnit, notes: '', is_active: true },
        rows: [{ component_item_id: dItem, unit_id: dUnit, usage_ratio: 1, scrap_percent: 2 }],
        addRow() { this.rows.push({ component_item_id: dItem, unit_id: dUnit, usage_ratio: 1, scrap_percent: 0 }); },
        removeRow(i) { if (this.rows.length > 1) this.rows.splice(i, 1); },
        openEdit(payload) { this.editModal = { open: true, ...payload }; },
    };
}
</script>
@endsection