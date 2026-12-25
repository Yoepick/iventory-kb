<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Models\SalesOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class ShipmentTrackingController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $stage  = strtoupper(trim((string) $request->query('stage', '')));

        $ordersQuery = SalesOrder::query()
            ->with(['customer'])
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('so_number', 'like', "%{$search}%")
                        ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$search}%"));
                });
            })
            ->latest('id');

        $orders = $ordersQuery->paginate(15)->withQueryString();
        $soIds  = $orders->getCollection()->pluck('id')->filter()->values();

        $orderedMap  = $this->sumSalesOrderOrderedQty($soIds);
        $reservedMap = $this->sumReservedQty($soIds);
        $wipMap      = $this->sumWipQty($soIds);
        $sealedMap   = $this->sumSealedPackingQty($soIds);
        $shippedMap  = $this->sumShippedDeliveryQty($soIds);
        $releasedMap = $this->sumReleasedBcQty($soIds);
        $etaMap      = $this->latestDeliveryMeta($soIds);

        $rows = $orders->getCollection()->map(function (SalesOrder $so) use (
            $orderedMap,
            $reservedMap,
            $wipMap,
            $sealedMap,
            $shippedMap,
            $releasedMap,
            $etaMap
        ) {
            $id       = (int) $so->id;
            $ordered  = (float) ($orderedMap[$id] ?? ($so->total_qty ?? 0));
            $reserved = (float) ($reservedMap[$id] ?? 0);
            $wip      = (float) ($wipMap[$id] ?? 0);
            $sealed   = (float) ($sealedMap[$id] ?? 0);
            $shipped  = (float) ($shippedMap[$id] ?? 0);
            $released = (float) ($releasedMap[$id] ?? 0);

            $currentStage = match (true) {
                $ordered > 0 && $released >= $ordered => 'RELEASED_FULL',
                $released > 0                          => 'RELEASED_PARTIAL',
                $shipped > 0                           => 'SHIPPED',
                $sealed > 0                            => 'SEALED',
                $wip > 0                               => 'WIP',
                $reserved > 0                          => 'RESERVED',
                default                                => 'OPEN',
            };

            $meta = $etaMap[$id] ?? null;

            return [
                'id'            => $id,
                'so_number'     => (string) ($so->so_number ?? "SO-{$id}"),
                'customer_name' => (string) ($so->customer?->name ?? '-'),
                'so_status'     => (string) ($so->status ?? 'OPEN'),
                'delivery_due'  => $so->delivery_date?->format('d/m/Y') ?? ($so->due_date ?? '-'),
                'ordered'       => $ordered,
                'reserved'      => $reserved,
                'wip'           => $wip,
                'sealed'        => $sealed,
                'shipped'       => $shipped,
                'released'      => $released,
                'remaining'     => max(0, $ordered - $released),
                'stage'         => $currentStage,
                'last_do'       => $meta->delivery_number ?? '-',
                'last_vehicle'  => $meta->vehicle_no ?? '-',
                'last_bc'       => $meta->bc_doc_number ?? '-',
            ];
        });

        if ($stage !== '') {
            $rows = $rows->filter(fn ($r) => $stage === 'IN_PROGRESS'
                ? in_array($r['stage'], ['RESERVED', 'WIP', 'SEALED', 'SHIPPED', 'RELEASED_PARTIAL'], true)
                : $r['stage'] === $stage
            )->values();
        }

        $summary = [
            'total_so'     => $orders->total(),
            'ordered_qty'  => (float) $rows->sum('ordered'),
            'shipped_qty'  => (float) $rows->sum('shipped'),
            'released_qty' => (float) $rows->sum('released'),
        ];

        return view('pages.marketing.shipment-tracking.index', [
            'orders'  => $orders,
            'rows'    => $rows,
            'summary' => $summary,
            'search'  => $search,
            'stage'   => $stage,
        ]);
    }

    public function detail(SalesOrder $salesOrder): JsonResponse
    {
        $soId = (int) $salesOrder->id;

        $deliveries = Schema::hasTable('delivery_orders')
            ? DB::table('delivery_orders')
                ->where('sales_order_id', $soId)
                ->orderByDesc('id')
                ->limit(20)
                ->get(['id', 'delivery_number', 'status', 'delivery_date', 'vehicle_no', 'total_cartons', 'total_qty'])
            : collect();

        $bcDocs = Schema::hasTable('bc_outbound_documents')
            ? DB::table('bc_outbound_documents')
                ->where('sales_order_id', $soId)
                ->orderByDesc('id')
                ->limit(20)
                ->get(['id', 'bc_number', 'bc_doc_type', 'bc_doc_number', 'status', 'released_at', 'total_qty'])
            : collect();

        return response()->json([
            'so_number'  => $salesOrder->so_number,
            'deliveries' => $deliveries,
            'bc_docs'    => $bcDocs,
        ]);
    }

    private function sumSalesOrderOrderedQty(Collection $soIds): array
    {
        if ($soIds->isEmpty() || ! Schema::hasTable('sales_order_items')) {
            return [];
        }

        $qtyCol = collect(['qty_order', 'qty', 'quantity'])
            ->first(fn (string $col) => Schema::hasColumn('sales_order_items', $col));

        if (! $qtyCol) {
            return [];
        }

        return DB::table('sales_order_items')
            ->whereIn('sales_order_id', $soIds)
            ->groupBy('sales_order_id')
            ->selectRaw("sales_order_id, COALESCE(SUM(`{$qtyCol}`), 0) as total")
            ->pluck('total', 'sales_order_id')
            ->all();
    }

    private function sumReservedQty(Collection $soIds): array
    {
        if ($soIds->isEmpty() || ! Schema::hasTable('stock_reservations')) {
            return [];
        }

        $qtyCol = Schema::hasColumn('stock_reservations', 'qty_reserved')
            ? 'qty_reserved'
            : (Schema::hasColumn('stock_reservations', 'qty') ? 'qty' : null);

        if (! $qtyCol) {
            return [];
        }

        return DB::table('stock_reservations')
            ->whereIn('sales_order_id', $soIds)
            ->whereIn('status', ['RESERVED', 'ACTIVE'])
            ->groupBy('sales_order_id')
            ->selectRaw("sales_order_id, COALESCE(SUM(`{$qtyCol}`), 0) as total")
            ->pluck('total', 'sales_order_id')
            ->all();
    }

    private function sumWipQty(Collection $soIds): array
    {
        if ($soIds->isEmpty() || ! Schema::hasTable('work_orders')) {
            return [];
        }

        $col = collect(['qty_planned', 'qty_order', 'qty'])
            ->first(fn (string $c) => Schema::hasColumn('work_orders', $c));

        if (! $col) {
            return [];
        }

        return DB::table('work_orders')
            ->whereIn('sales_order_id', $soIds)
            ->whereIn('status', ['RELEASED', 'IN_PROGRESS', 'WIP'])
            ->groupBy('sales_order_id')
            ->selectRaw("sales_order_id, COALESCE(SUM(`{$col}`), 0) as total")
            ->pluck('total', 'sales_order_id')
            ->all();
    }

    private function sumSealedPackingQty(Collection $soIds): array
    {
        if ($soIds->isEmpty() || ! Schema::hasTable('packing_lists')) {
            return [];
        }

        $col = Schema::hasColumn('packing_lists', 'total_qty')
            ? 'total_qty'
            : (Schema::hasColumn('packing_lists', 'qty') ? 'qty' : null);

        if (! $col) {
            return [];
        }

        return DB::table('packing_lists')
            ->whereIn('sales_order_id', $soIds)
            ->where('status', 'SEALED')
            ->groupBy('sales_order_id')
            ->selectRaw("sales_order_id, COALESCE(SUM(`{$col}`), 0) as total")
            ->pluck('total', 'sales_order_id')
            ->all();
    }

    private function sumShippedDeliveryQty(Collection $soIds): array
    {
        if ($soIds->isEmpty() || ! Schema::hasTable('delivery_orders')) {
            return [];
        }

        $col = Schema::hasColumn('delivery_orders', 'total_qty')
            ? 'total_qty'
            : (Schema::hasColumn('delivery_orders', 'qty') ? 'qty' : null);

        if (! $col) {
            return [];
        }

        return DB::table('delivery_orders')
            ->whereIn('sales_order_id', $soIds)
            ->where('status', 'SHIPPED')
            ->groupBy('sales_order_id')
            ->selectRaw("sales_order_id, COALESCE(SUM(`{$col}`), 0) as total")
            ->pluck('total', 'sales_order_id')
            ->all();
    }

    private function sumReleasedBcQty(Collection $soIds): array
    {
        if ($soIds->isEmpty() || ! Schema::hasTable('bc_outbound_documents')) {
            return [];
        }

        $col = Schema::hasColumn('bc_outbound_documents', 'total_qty')
            ? 'total_qty'
            : (Schema::hasColumn('bc_outbound_documents', 'qty') ? 'qty' : null);

        if (! $col) {
            return [];
        }

        return DB::table('bc_outbound_documents')
            ->whereIn('sales_order_id', $soIds)
            ->where('status', 'RELEASED')
            ->groupBy('sales_order_id')
            ->selectRaw("sales_order_id, COALESCE(SUM(`{$col}`), 0) as total")
            ->pluck('total', 'sales_order_id')
            ->all();
    }

    private function latestDeliveryMeta(Collection $soIds): array
    {
        if ($soIds->isEmpty() || ! Schema::hasTable('delivery_orders')) {
            return [];
        }

        $columns = collect(['sales_order_id', 'delivery_number', 'vehicle_no', 'bc_doc_number'])
            ->filter(fn (string $col) => Schema::hasColumn('delivery_orders', $col))
            ->values()
            ->all();

        if (! in_array('sales_order_id', $columns, true)) {
            return [];
        }

        return DB::table('delivery_orders')
            ->whereIn('sales_order_id', $soIds)
            ->orderByDesc('id')
            ->get($columns)
            ->keyBy('sales_order_id')
            ->all();
    }
}