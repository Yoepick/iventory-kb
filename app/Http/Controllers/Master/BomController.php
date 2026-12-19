<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\BomHeader;
use App\Models\BomItem;
use App\Models\Item;
use App\Models\Unit;
use App\Support\PermissionGate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class BomController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless(PermissionGate::allows('bom', 'view'), 403, 'Anda tidak memiliki hak akses View BOM.');

        $search = trim((string) $request->get('q', ''));

        $boms = BomHeader::query()
            ->with(['finishedItem', 'unit', 'items.componentItem', 'items.unit'])
            ->when($search !== '', function ($q) use ($search) {
                $q->where('bom_code', 'like', "%{$search}%")
                    ->orWhereHas('finishedItem', fn ($sub) => $sub->where('sku', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%"));
            })
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        $items = Item::where('is_active', true)->orderBy('sku')->get();
        $units = Unit::where('is_active', true)->orderBy('code')->get();

        $stats = [
            'total' => BomHeader::count(),
            'active' => BomHeader::where('is_active', true)->count(),
            'components' => BomItem::count(),
        ];

        return view('pages.master.boms.index', compact('boms', 'items', 'units', 'search', 'stats'));
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(PermissionGate::allows('bom', 'create'), 403, 'Anda tidak memiliki hak akses Create BOM.');

        $data = $request->validate([
            'bom_code' => ['required', 'string', 'max:50', 'unique:bom_headers,bom_code'],
            'finished_item_id' => ['required', 'exists:items,id'],
            'version' => ['required', 'string', 'max:20'],
            'output_qty' => ['required', 'numeric', 'gt:0'],
            'unit_id' => ['required', 'exists:units,id'],
            'notes' => ['nullable', 'string', 'max:255'],
            'components' => ['required', 'array', 'min:1'],
            'components.*.component_item_id' => ['required', 'exists:items,id'],
            'components.*.unit_id' => ['required', 'exists:units,id'],
            'components.*.usage_ratio' => ['required', 'numeric', 'gt:0'],
            'components.*.scrap_percent' => ['required', 'numeric', 'min:0', 'max:100'],
        ]);

        DB::transaction(function () use ($data) {
            $bom = BomHeader::create([
                'bom_code' => strtoupper(trim($data['bom_code'])),
                'finished_item_id' => $data['finished_item_id'],
                'version' => trim($data['version']),
                'output_qty' => $data['output_qty'],
                'unit_id' => $data['unit_id'],
                'notes' => $data['notes'] ?? null,
                'is_active' => true,
            ]);

            foreach (array_values($data['components']) as $idx => $comp) {
                BomItem::create([
                    'bom_header_id' => $bom->id,
                    'component_item_id' => $comp['component_item_id'],
                    'unit_id' => $comp['unit_id'],
                    'usage_ratio' => $comp['usage_ratio'],
                    'scrap_percent' => $comp['scrap_percent'],
                    'sort_order' => $idx + 1,
                ]);
            }
        });

        return back()->with('toast', ['title' => 'BOM Tersimpan', 'message' => 'Bill of Materials berhasil dibuat.']);
    }

    public function update(Request $request, BomHeader $bom): RedirectResponse
    {
        abort_unless(PermissionGate::allows('bom', 'update'), 403, 'Anda tidak memiliki hak akses Update BOM.');

        $data = $request->validate([
            'version' => ['required', 'string', 'max:20'],
            'output_qty' => ['required', 'numeric', 'gt:0'],
            'unit_id' => ['required', 'exists:units,id'],
            'notes' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $bom->update([
            'version' => trim($data['version']),
            'output_qty' => $data['output_qty'],
            'unit_id' => $data['unit_id'],
            'notes' => $data['notes'] ?? null,
            'is_active' => $request->boolean('is_active', (bool) $bom->is_active),
        ]);

        return back()->with('toast', ['title' => 'BOM Diperbarui', 'message' => "BOM {$bom->bom_code} berhasil diperbarui."]);
    }

    public function approve(BomHeader $bom): RedirectResponse
    {
        abort_unless(PermissionGate::allows('bom', 'approve'), 403, 'Anda tidak memiliki hak akses Approve BOM.');

        $bom->update(['is_active' => true]);

        return back()->with('toast', ['title' => 'BOM Disetujui', 'message' => "BOM {$bom->bom_code} aktif dan disetujui."]);
    }

    public function destroy(BomHeader $bom): RedirectResponse
    {
        abort_unless(PermissionGate::allows('bom', 'delete'), 403, 'Anda tidak memiliki hak akses Delete BOM.');

        $bom->delete();

        return back()->with('toast', ['title' => 'Dihapus', 'message' => "BOM {$bom->bom_code} dihapus."]);
    }
}