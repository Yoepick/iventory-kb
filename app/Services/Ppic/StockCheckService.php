<?php

namespace App\Services\Ppic;

use App\Models\Employee;
use App\Models\SalesOrder;
use App\Models\SalesOrderStockCheck;
use App\Models\StockReservation;
use App\Models\WarehouseStock;
use App\Models\WarehouseStockMovement;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class StockCheckService
{
    /**
     * Menghitung kebutuhan material BOM untuk 1 Sales Order dan membandingkannya
     * dengan stok tersedia HANYA dari gudang is_mrp_included = 1.
     */
    public function evaluateSoMrp(SalesOrder $so): array
    {
        $requirements = $this->extractBomRequirements($so);

        $mrpStocks = WarehouseStock::query()
            ->with(['warehouse:id,code,name,is_mrp_included', 'item:id,sku,name'])
            ->whereHas('warehouse', fn ($q) => $q->where('is_active', true)->where('is_mrp_included', true))
            ->when(count($requirements) > 0, fn ($q) => $q->whereIn('item_id', array_keys($requirements)))
            ->orderBy('bc_doc_type')
            ->orderBy('warehouse_id')
            ->get();

        $stocksByItem = $mrpStocks->groupBy('item_id');

        $lines = [];
        $totalReq = 0.0;
        $totalAvail = 0.0;
        $totalShort = 0.0;
        $shortageLines = 0;

        foreach ($requirements as $itemId => $req) {
            $itemRows = $stocksByItem->get($itemId, collect());
            $avail = (float) $itemRows->sum(fn ($r) => max(0.0, (float) $r->qty_on_hand - (float) $r->qty_reserved));
            $needed = (float) $req['required_qty'];
            $shortage = max(0.0, $needed - $avail);

            if ($shortage > 0.0001) {
                $shortageLines++;
            }

            $totalReq += $needed;
            $totalAvail += $avail;
            $totalShort += $shortage;

            $lines[] = [
                'item_id'       => (int) $itemId,
                'item_sku'      => $req['item_sku'],
                'item_name'     => $req['item_name'],
                'required_qty'  => round($needed, 4),
                'available_qty' => round($avail, 4),
                'shortage_qty'  => round($shortage, 4),
                'is_enough'     => $shortage <= 0.0001,
                'sources'       => $itemRows->map(fn ($r) => [
                    'warehouse_code' => $r->warehouse?->code ?? '',
                    'bc_doc_type'    => $r->bc_doc_type,
                    'available'      => round(max(0.0, (float) $r->qty_on_hand - (float) $r->qty_reserved), 4),
                ])->values()->all(),
            ];
        }

        return [
            'lines'               => $lines,
            'total_bom_lines'     => count($lines),
            'shortage_lines'      => $shortageLines,
            'total_required_qty'  => round($totalReq, 4),
            'total_available_qty' => round($totalAvail, 4),
            'total_shortage_qty'  => round($totalShort, 4),
            'can_reserve_all'     => count($lines) > 0 && $shortageLines === 0,
        ];
    }

    /**
     * Handoff SO APPROVED -> STOCK_CHECK, catat log, dan kirim notifikasi ke PPIC.
     */
    public function handoffToStockCheck(SalesOrder $so, ?Employee $actor, ?string $notes = null): SalesOrderStockCheck
    {
        return DB::transaction(function () use ($so, $actor, $notes) {
            $lockedSo = SalesOrder::query()->whereKey($so->id)->lockForUpdate()->firstOrFail();

            $fromStatus = strtoupper((string) $lockedSo->status);
            if (! in_array($fromStatus, ['APPROVED', 'STOCK_CHECK'], true)) {
                abort(422, "SO #{$lockedSo->code} berstatus {$fromStatus} dan tidak bisa di-handoff ke STOCK_CHECK.");
            }

            $eval = $this->evaluateSoMrp($lockedSo);

            $lockedSo->update([
                'status' => 'STOCK_CHECK',
            ]);

            $log = SalesOrderStockCheck::create([
                'sales_order_id'         => $lockedSo->id,
                'status_from'            => $fromStatus,
                'status_to'              => 'STOCK_CHECK',
                'total_bom_lines'        => $eval['total_bom_lines'],
                'shortage_lines'         => $eval['shortage_lines'],
                'total_required_qty'     => $eval['total_required_qty'],
                'total_available_qty'    => $eval['total_available_qty'],
                'total_shortage_qty'     => $eval['total_shortage_qty'],
                'outcome'                => 'CHECKED',
                'notes'                  => $notes ?: 'Handoff ke PPIC & evaluasi MRP (gudang is_mrp_included = 1).',
                'checked_by_employee_id' => $actor?->id,
                'checked_at'             => now(),
            ]);

            $this->notifyPpic(
                title: "SO {$lockedSo->code} masuk STOCK_CHECK",
                message: $eval['shortage_lines'] > 0
                    ? "Ditemukan shortage pada {$eval['shortage_lines']} item BOM (total kurang {$eval['total_shortage_qty']})."
                    : "Stok MRP mencukupi untuk {$eval['total_bom_lines']} item BOM. Siap direservasi.",
                severity: $eval['shortage_lines'] > 0 ? 'warning' : 'info',
                actionUrl: route('ppic.stock-check.index', ['so_id' => $lockedSo->id])
            );

            return $log;
        });
    }

    /**
     * Reservasi penuh stok MRP untuk SO jika shortage = 0.
     */
    public function reserveForSo(SalesOrder $so, ?Employee $actor, ?string $notes = null): SalesOrderStockCheck
    {
        return DB::transaction(function () use ($so, $actor, $notes) {
            $lockedSo = SalesOrder::query()->whereKey($so->id)->lockForUpdate()->firstOrFail();

            $existingActive = StockReservation::query()
                ->where('sales_order_id', $lockedSo->id)
                ->where('status', StockReservation::STATUS_RESERVED)
                ->exists();

            if ($existingActive) {
                abort(422, "SO #{$lockedSo->code} sudah memiliki reservasi aktif.");
            }

            $eval = $this->evaluateSoMrp($lockedSo);
            if (! $eval['can_reserve_all']) {
                abort(422, "Stok MRP belum mencukupi untuk reservasi penuh (shortage: {$eval['total_shortage_qty']}).");
            }

            foreach ($eval['lines'] as $line) {
                $remainingToReserve = (float) $line['required_qty'];

                $stocks = WarehouseStock::query()
                    ->where('item_id', $line['item_id'])
                    ->whereHas('warehouse', fn ($q) => $q->where('is_active', true)->where('is_mrp_included', true))
                    ->orderByRaw("FIELD(bc_doc_type, 'BC_27', 'BC_41', 'NON_BC', 'BC_30')")
                    ->orderBy('warehouse_id')
                    ->lockForUpdate()
                    ->get();

                foreach ($stocks as $stock) {
                    if ($remainingToReserve <= 0.0001) {
                        break;
                    }

                    $avail = max(0.0, (float) $stock->qty_on_hand - (float) $stock->qty_reserved);
                    if ($avail <= 0.0001) {
                        continue;
                    }

                    $take = min($avail, $remainingToReserve);
                    $qtyBeforeRes = (float) $stock->qty_reserved;
                    $qtyAfterRes = $qtyBeforeRes + $take;

                    $stock->update([
                        'qty_reserved'     => $qtyAfterRes,
                        'last_movement_at' => now(),
                    ]);

                    StockReservation::create([
                        'sales_order_id'     => $lockedSo->id,
                        'warehouse_stock_id' => $stock->id,
                        'warehouse_id'       => $stock->warehouse_id,
                        'item_id'            => $stock->item_id,
                        'bc_doc_type'        => $stock->bc_doc_type,
                        'qty_reserved'       => $take,
                        'status'             => StockReservation::STATUS_RESERVED,
                    ]);

                    WarehouseStockMovement::create([
                        'warehouse_stock_id'     => $stock->id,
                        'warehouse_id'           => $stock->warehouse_id,
                        'item_id'                => $stock->item_id,
                        'bc_doc_type'            => $stock->bc_doc_type,
                        'movement_type'          => 'RESERVE',
                        'qty_before'             => (float) $stock->qty_on_hand,
                        'qty_delta'              => -$take,
                        'qty_after'              => (float) $stock->qty_on_hand,
                        'reference_code'         => $lockedSo->code ?? ('SO-' . $lockedSo->id),
                        'reason'                 => $notes ?: "Reservasi stok MRP untuk SO #{$lockedSo->id}",
                        'created_by_employee_id' => $actor?->id,
                    ]);

                    $remainingToReserve -= $take;
                }
            }

            $lockedSo->update(['status' => 'RESERVED']);

            $log = SalesOrderStockCheck::create([
                'sales_order_id'         => $lockedSo->id,
                'status_from'            => 'STOCK_CHECK',
                'status_to'              => 'RESERVED',
                'total_bom_lines'        => $eval['total_bom_lines'],
                'shortage_lines'         => 0,
                'total_required_qty'     => $eval['total_required_qty'],
                'total_available_qty'    => $eval['total_available_qty'],
                'total_shortage_qty'     => 0,
                'outcome'                => 'RESERVED',
                'notes'                  => $notes ?: 'Reservasi penuh berhasil dilakukan.',
                'checked_by_employee_id' => $actor?->id,
                'checked_at'             => now(),
            ]);

            $this->notifyPpic(
                title: "Reservasi SO {$lockedSo->code} Berhasil",
                message: "Seluruh {$eval['total_bom_lines']} item BOM telah direservasi dari gudang MRP.",
                severity: 'success',
                actionUrl: route('ppic.stock-check.index', ['so_id' => $lockedSo->id])
            );

            return $log;
        });
    }

    private function extractBomRequirements(SalesOrder $so): array
    {
        $reqs = [];
        if (! Schema::hasTable('sales_order_items')) {
            return $reqs;
        }

        $soItems = DB::table('sales_order_items')
            ->where('sales_order_id', $so->id)
            ->get();

        $itemCol = Schema::hasColumn('bom_items', 'component_item_id')
            ? 'component_item_id'
            : (Schema::hasColumn('bom_items', 'material_item_id') ? 'material_item_id' : 'item_id');

        $qtyCol = Schema::hasColumn('bom_items', 'qty_per_unit')
            ? 'qty_per_unit'
            : (Schema::hasColumn('bom_items', 'qty') ? 'qty' : 'quantity');

        $hasBomHeaderCol = Schema::hasColumn('sales_order_items', 'bom_header_id');
        $hasBomIdCol = Schema::hasColumn('sales_order_items', 'bom_id');

        foreach ($soItems as $line) {
            $productId = (int) ($line->item_id ?? $line->product_id ?? 0);

            $rawQty = $line->qty_order
                ?? $line->order_qty
                ?? $line->ordered_qty
                ?? $line->qty
                ?? $line->quantity
                ?? 0;
            $soQty = (float) $rawQty;

            if ($productId <= 0 || $soQty <= 0) {
                continue;
            }

            $bom = null;
            if (Schema::hasTable('boms')) {
                $explicitBomId = (int) (
                    ($hasBomHeaderCol ? ($line->bom_header_id ?? 0) : 0)
                    ?: ($hasBomIdCol ? ($line->bom_id ?? 0) : 0)
                );

                if ($explicitBomId > 0) {
                    $bom = DB::table('boms')->where('id', $explicitBomId)->first();
                }

                if (! $bom) {
                    $bom = DB::table('boms')
                        ->where(function ($q) use ($productId) {
                            $q->where('item_id', $productId);
                            if (Schema::hasColumn('boms', 'product_id')) {
                                $q->orWhere('product_id', $productId);
                            }
                        })
                        ->when(Schema::hasColumn('boms', 'is_active'), fn ($q) => $q->where('is_active', true))
                        ->orderByDesc('id')
                        ->first();
                }
            }

            if ($bom && Schema::hasTable('bom_items')) {
                $bomRows = DB::table('bom_items')
                    ->where('bom_id', $bom->id)
                    ->get();

                $outputQty = (Schema::hasColumn('boms', 'output_qty') && (float) ($bom->output_qty ?? 0) > 0)
                    ? (float) $bom->output_qty
                    : 1.0;

                $addedAny = false;
                foreach ($bomRows as $bRow) {
                    $compId = (int) ($bRow->{$itemCol} ?? 0);
                    $perUnit = (float) ($bRow->{$qtyCol} ?? 0);
                    if ($compId <= 0 || $perUnit <= 0) {
                        continue;
                    }
                    $scrapPct = (float) ($bRow->scrap_percent ?? 0);
                    $needed = ($soQty / $outputQty) * $perUnit * (1 + ($scrapPct / 100));
                    $reqs[$compId] = ($reqs[$compId] ?? 0.0) + $needed;
                    $addedAny = true;
                }

                if (! $addedAny) {
                    $reqs[$productId] = ($reqs[$productId] ?? 0.0) + $soQty;
                }
            } else {
                // Fallback bila produk belum punya BOM: pakai qty_order asli (bukan 1)
                $reqs[$productId] = ($reqs[$productId] ?? 0.0) + $soQty;
            }
        }

        if (empty($reqs)) {
            return [];
        }

        $itemsMeta = DB::table('items')
            ->whereIn('id', array_keys($reqs))
            ->get()
            ->keyBy('id');

        $result = [];
        foreach ($reqs as $itemId => $qty) {
            $meta = $itemsMeta->get($itemId);
            $sku = trim((string) ($meta->sku ?? ''));
            $result[(int) $itemId] = [
                'item_id'      => (int) $itemId,
                'item_sku'     => $sku !== '' ? $sku : ('ITM-' . $itemId),
                'item_name'    => (string) ($meta->name ?? "Item #{$itemId}"),
                'required_qty' => (float) $qty,
            ];
        }

        return $result;
    }

    private function notifyPpic(string $title, string $message, string $severity, string $actionUrl): void
    {
        if (! Schema::hasTable('workflow_notifications')) {
            return;
        }

        DB::table('workflow_notifications')->insert([
            'recipient_employee_id' => null,
            'department_code'       => 'PPIC',
            'role_code'             => 'PPIC_HEAD',
            'module'                => 'PPIC',
            'severity'              => $severity,
            'title'                 => $title,
            'message'               => $message,
            'action_url'            => $actionUrl,
            'read_at'               => null,
            'created_at'            => now(),
            'updated_at'            => now(),
        ]);
    }
}