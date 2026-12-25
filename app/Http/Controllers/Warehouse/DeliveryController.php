<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\Controller;
use App\Models\DeliveryOrder;
use App\Models\DeliveryOrderItem;
use App\Models\Employee;
use App\Models\PackingList;
use App\Models\SalesOrder;
use App\Services\Alerts\UserAlertService;
use App\Support\PermissionGate;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class DeliveryController extends Controller
{
    public function __construct(
        private readonly UserAlertService $alerts,
    ) {}

    private function currentEmployee(): ?Employee
    {
        $user = auth()->user();
        if (! $user) {
            return null;
        }
        return $user instanceof Employee ? $user : ($user->employee ?? null);
    }

    private function isSuperAdmin(?Employee $emp): bool
    {
        if (! $emp) {
            return false;
        }
        if (method_exists($emp, 'hasRole') && $emp->hasRole('SUPER_ADMIN')) {
            return true;
        }
        if (method_exists($emp, 'loadMissing')) {
            $emp->loadMissing('jobLevel.roles');
        }
        return collect($emp->jobLevel?->roles ?? [])
            ->contains(fn ($r) => strtoupper((string) ($r->code ?? '')) === 'SUPER_ADMIN');
    }

    private function hasPermissionCodes(?Employee $emp, array $codes): bool
    {
        if (! $emp) {
            return false;
        }
        if ($this->isSuperAdmin($emp)) {
            return true;
        }
        if (method_exists($emp, 'hasPermission')) {
            foreach ($codes as $code) {
                if ($emp->hasPermission($code)) {
                    return true;
                }
            }
        }
        if (method_exists($emp, 'loadMissing')) {
            $emp->loadMissing('jobLevel.roles.permissions');
        }
        $roleCodes = collect($emp->jobLevel?->roles ?? [])
            ->flatMap(fn ($r) => $r->permissions ?? collect())
            ->map(fn ($p) => strtolower((string) ($p->code ?? '')))
            ->filter();

        return $roleCodes->intersect(array_map('strtolower', $codes))->isNotEmpty();
    }

    private function canView(?Employee $emp): bool
    {
        return PermissionGate::allows('warehouse', 'view')
            || $this->hasPermissionCodes($emp, [
                'menu.delivery.view',
                'delivery.view',
                'delivery.create',
                'delivery.ship',
                'warehouse.view',
                'ppic.view',
                'sales_order.view',
            ]);
    }

    private function canCreate(?Employee $emp): bool
    {
        return $this->hasPermissionCodes($emp, [
            'delivery.create',
            'delivery.ship',
            'warehouse_stocks.adjust',
        ]);
    }

    private function canShip(?Employee $emp): bool
    {
        return $this->hasPermissionCodes($emp, [
            'delivery.ship',
            'warehouse_stocks.adjust',
        ]);
    }

    private function allowedWarehouseIds(?Employee $emp): ?array
    {
        if ($this->isSuperAdmin($emp)) {
            return null;
        }
        if (! $emp) {
            return [];
        }

        if (method_exists($emp, 'loadMissing')) {
            $emp->loadMissing('jobLevel.roles.permissions');
        }

        $permCodes = collect($emp->jobLevel?->roles ?? [])
            ->flatMap(fn ($r) => $r->permissions ?? collect())
            ->map(fn ($p) => strtolower((string) ($p->code ?? '')))
            ->filter();

        if ($permCodes->contains('warehouse.all') || $permCodes->contains('warehouse.stocks.all_warehouses')) {
            return null;
        }

        $roleIds = collect($emp->jobLevel?->roles ?? [])
            ->pluck('id')->map(fn ($id) => (int) $id)->filter()->unique()->values();

        if ($roleIds->isNotEmpty() && Schema::hasTable('role_warehouses')) {
            $roleWhIds = DB::table('role_warehouses')
                ->whereIn('role_id', $roleIds)
                ->pluck('warehouse_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
            if (! empty($roleWhIds)) {
                return $roleWhIds;
            }
        }

        if (Schema::hasTable('warehouse_admins')) {
            return DB::table('warehouse_admins')
                ->where('employee_id', $emp->id)
                ->pluck('warehouse_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        }

        return [];
    }

    private function remainingShipSql(): string
    {
        return '(CAST(total_qty AS DECIMAL(18,4)) - CAST(COALESCE(qty_shipped, 0) AS DECIMAL(18,4))) > 0';
    }

    private function generateDeliveryNumber(): string
    {
        $prefix = 'SJ-' . now()->format('Ymd') . '-';
        $last = DeliveryOrder::query()
            ->where('delivery_number', 'like', $prefix . '%')
            ->orderByDesc('id')
            ->value('delivery_number');

        $seq = 1;
        if ($last && preg_match('/(\d+)$/', $last, $m)) {
            $seq = ((int) $m[1]) + 1;
        }

        return $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }

    public function index(Request $request): View
    {
        $emp = $this->currentEmployee();
        abort_unless($this->canView($emp), 403, 'Anda tidak memiliki akses ke menu Delivery / Surat Jalan.');

        $allowedWhIds = $this->allowedWarehouseIds($emp);
        $tab = strtolower(trim((string) $request->query('tab', 'queue')));
        $search = trim((string) $request->query('q', ''));

        $queueQuery = PackingList::query()
            ->with(['salesOrder.customer', 'workOrder', 'warehouse', 'cartons.items.item'])
            ->where('status', 'SEALED')
            ->whereRaw($this->remainingShipSql())
            ->when(is_array($allowedWhIds), fn ($q) => $q->whereIn('warehouse_id', $allowedWhIds ?: [0]))
            ->when($search !== '', function ($q) use ($search) {
                $q->where('packing_number', 'like', "%{$search}%")
                    ->orWhereHas('salesOrder', fn ($so) => $so->where('so_number', 'like', "%{$search}%"));
            })
            ->latest('sealed_at')
            ->latest('id');

        $historyQuery = DeliveryOrder::query()
            ->with(['packingList', 'salesOrder', 'customer', 'warehouse', 'creator', 'shipper', 'items.item'])
            ->when(is_array($allowedWhIds), fn ($q) => $q->whereIn('warehouse_id', $allowedWhIds ?: [0]))
            ->when($search !== '', function ($q) use ($search) {
                $q->where('delivery_number', 'like', "%{$search}%")
                    ->orWhere('vehicle_no', 'like', "%{$search}%")
                    ->orWhere('bc_doc_number', 'like', "%{$search}%")
                    ->orWhereHas('salesOrder', fn ($so) => $so->where('so_number', 'like', "%{$search}%"));
            })
            ->latest('id');

        $queue = $queueQuery->paginate(15, ['*'], 'queue_page')->withQueryString();
        $history = $historyQuery->paginate(15, ['*'], 'history_page')->withQueryString();

        $summary = [
            'queue_batches' => PackingList::query()
                ->where('status', 'SEALED')
                ->whereRaw($this->remainingShipSql())
                ->when(is_array($allowedWhIds), fn ($q) => $q->whereIn('warehouse_id', $allowedWhIds ?: [0]))
                ->count(),
            'queue_qty' => (float) PackingList::query()
                ->where('status', 'SEALED')
                ->whereRaw($this->remainingShipSql())
                ->when(is_array($allowedWhIds), fn ($q) => $q->whereIn('warehouse_id', $allowedWhIds ?: [0]))
                ->selectRaw('COALESCE(SUM(GREATEST(CAST(total_qty AS DECIMAL(18,4)) - CAST(COALESCE(qty_shipped, 0) AS DECIMAL(18,4)), 0)), 0) as total')
                ->value('total'),
            'draft_today' => DeliveryOrder::query()
                ->where('status', 'DRAFT')
                ->whereDate('created_at', today())
                ->count(),
            'shipped_today' => DeliveryOrder::query()
                ->where('status', 'SHIPPED')
                ->whereDate('shipped_at', today())
                ->count(),
        ];

        $incomingAlerts = collect();
        if ($emp && Schema::hasTable('user_alerts')) {
            $recipientCol = Schema::hasColumn('user_alerts', 'recipient_employee_id')
                ? 'recipient_employee_id'
                : (Schema::hasColumn('user_alerts', 'employee_id') ? 'employee_id' : null);

            if ($recipientCol) {
                $alertQuery = DB::table('user_alerts')
                    ->where($recipientCol, $emp->id)
                    ->whereIn('event_type', ['PACKING_SEALED', 'DELIVERY_CREATED', 'DELIVERY_SHIPPED']);

                if (Schema::hasColumn('user_alerts', 'read_at')) {
                    $alertQuery->whereNull('read_at');
                } elseif (Schema::hasColumn('user_alerts', 'is_read')) {
                    $alertQuery->where('is_read', 0);
                }

                $incomingAlerts = $alertQuery
                    ->orderByDesc('id')
                    ->limit(10)
                    ->get()
                    ->map(fn ($row) => [
                        'id'            => (int) $row->id,
                        'module'        => (string) ($row->module ?? 'WAREHOUSE'),
                        'event_type'    => (string) ($row->event_type ?? ''),
                        'title'         => (string) ($row->title ?? ''),
                        'message'       => (string) ($row->message ?? ''),
                        'severity'      => (string) ($row->severity ?? 'success'),
                        'created_human' => ! empty($row->created_at) ? Carbon::parse($row->created_at)->diffForHumans() : '',
                    ])
                    ->values();
            }
        }

        $canCreate = $this->canCreate($emp) && ($allowedWhIds === null || count($allowedWhIds) > 0);
        $canShip = $this->canShip($emp) && ($allowedWhIds === null || count($allowedWhIds) > 0);

        return view('pages.warehouse.delivery.index', compact(
            'queue',
            'history',
            'summary',
            'incomingAlerts',
            'tab',
            'search',
            'canCreate',
            'canShip',
            'allowedWhIds'
        ));
    }

    public function feed(): JsonResponse
    {
        $emp = $this->currentEmployee();
        abort_unless($this->canView($emp), 403);

        $allowedWhIds = $this->allowedWarehouseIds($emp);

        $count = Schema::hasTable('packing_lists')
            ? PackingList::query()
                ->where('status', 'SEALED')
                ->whereRaw($this->remainingShipSql())
                ->when(is_array($allowedWhIds), fn ($q) => $q->whereIn('warehouse_id', $allowedWhIds ?: [0]))
                ->count()
            : 0;

        return response()->json([
            'queue_count' => (int) $count,
            'checked_at'  => now()->toIso8601String(),
        ]);
    }

    public function store(Request $request, PackingList $packing): RedirectResponse
    {
        $emp = $this->currentEmployee();
        abort_unless($this->canCreate($emp), 403, 'Anda tidak memiliki hak akses untuk membuat Surat Jalan.');

        $allowedWhIds = $this->allowedWarehouseIds($emp);
        if (is_array($allowedWhIds) && ! in_array((int) $packing->warehouse_id, $allowedWhIds, true)) {
            abort(403, 'Anda bukan admin yang ditugaskan untuk gudang ini.');
        }

        $validated = $request->validate([
            'delivery_date' => ['required', 'date'],
            'vehicle_no'    => ['required', 'string', 'max:40'],
            'driver_name'   => ['required', 'string', 'max:100'],
            'driver_phone'  => ['nullable', 'string', 'max:40'],
            'destination'   => ['required', 'string', 'max:500'],
            'bc_doc_number' => ['nullable', 'string', 'max:80'],
            'bc_doc_date'   => ['nullable', 'date'],
            'carton_ids'    => ['required', 'array', 'min:1'],
            'carton_ids.*'  => ['integer'],
            'notes'         => ['nullable', 'string', 'max:1000'],
            'ship_now'      => ['nullable', 'boolean'],
        ]);

        $delivery = DB::transaction(function () use ($packing, $validated, $emp) {
            $lockedPack = PackingList::query()
                ->with(['salesOrder', 'workOrder', 'cartons.items'])
                ->whereKey($packing->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedPack->status !== 'SEALED') {
                abort(422, 'Hanya Packing List berstatus SEALED yang dapat dibuatkan Surat Jalan.');
            }

            $selectedCartons = $lockedPack->cartons
                ->whereIn('id', $validated['carton_ids'])
                ->where('status', 'SEALED');

            if ($selectedCartons->isEmpty()) {
                abort(422, 'Pilih minimal 1 karton SEALED yang belum dikirim.');
            }

            $qtyToShip = (float) $selectedCartons->sum(
                fn ($c) => $c->items->sum(fn ($ci) => (float) $ci->qty)
            );
            $shippedSoFar = (float) ($lockedPack->qty_shipped ?? 0);
            $remaining = max(0.0, (float) $lockedPack->total_qty - $shippedSoFar);

            if ($qtyToShip > $remaining + 0.0001) {
                abort(422, "Qty kirim ({$qtyToShip}) melebihi sisa packing ({$remaining}).");
            }

            $shipNow = ! empty($validated['ship_now']) && $this->canShip($emp);
            $doNumber = $this->generateDeliveryNumber();

            $do = DeliveryOrder::create([
                'delivery_number' => $doNumber,
                'packing_list_id' => $lockedPack->id,
                'sales_order_id'  => $lockedPack->sales_order_id,
                'work_order_id'   => $lockedPack->work_order_id,
                'warehouse_id'    => $lockedPack->warehouse_id,
                'customer_id'     => $lockedPack->salesOrder?->customer_id,
                'bc_doc_type'     => $lockedPack->bc_doc_type ?? ($lockedPack->salesOrder?->bc_doc_type ?? 'NON_BC'),
                'bc_doc_number'   => $validated['bc_doc_number'] ?? null,
                'bc_doc_date'     => $validated['bc_doc_date'] ?? null,
                'vehicle_no'      => strtoupper(trim($validated['vehicle_no'])),
                'driver_name'     => trim($validated['driver_name']),
                'driver_phone'    => $validated['driver_phone'] ?? null,
                'destination'     => trim($validated['destination']),
                'delivery_date'   => $validated['delivery_date'],
                'total_cartons'   => $selectedCartons->count(),
                'total_qty'       => $qtyToShip,
                'status'          => $shipNow ? 'SHIPPED' : 'DRAFT',
                'notes'           => $validated['notes'] ?? null,
                'created_by'      => $emp?->id,
                'shipped_by'      => $shipNow ? $emp?->id : null,
                'shipped_at'      => $shipNow ? now() : null,
            ]);

            foreach ($selectedCartons as $carton) {
                foreach ($carton->items as $ci) {
                    DeliveryOrderItem::create([
                        'delivery_order_id' => $do->id,
                        'packing_list_id'   => $lockedPack->id,
                        'packing_carton_id' => $carton->id,
                        'item_id'           => $ci->item_id,
                        'bc_doc_type'       => $ci->bc_doc_type ?? $do->bc_doc_type,
                        'carton_no'         => $carton->carton_no,
                        'qty_shipped'       => (float) $ci->qty,
                    ]);
                }

                if ($shipNow) {
                    $carton->update(['status' => 'SHIPPED']);
                }
            }

            if ($shipNow) {
                DB::table('packing_lists')
                    ->where('id', $lockedPack->id)
                    ->update(['qty_shipped' => $shippedSoFar + $qtyToShip]);

                $this->syncSalesOrderDeliveryStatus((int) $lockedPack->sales_order_id, $emp?->id);
            }

            return $do;
        });

        $this->dispatchDeliveryAlert($delivery, $emp);

        return redirect()
            ->route('warehouse.delivery.index', ['tab' => 'history', 'highlight' => $delivery->id])
            ->with('toast', [
                'title'    => $delivery->status === 'SHIPPED' ? 'Surat Jalan SHIPPED' : 'Draft Surat Jalan Tersimpan',
                'message'  => "{$delivery->delivery_number} ({$delivery->total_cartons} karton / {$delivery->total_qty} pcs) berhasil disimpan.",
                'severity' => 'success',
            ]);
    }

    public function ship(Request $request, DeliveryOrder $delivery): RedirectResponse
    {
        $emp = $this->currentEmployee();
        abort_unless($this->canShip($emp), 403, 'Anda tidak memiliki hak akses untuk Posting SHIPPED.');

        $allowedWhIds = $this->allowedWarehouseIds($emp);
        if (is_array($allowedWhIds) && ! in_array((int) $delivery->warehouse_id, $allowedWhIds, true)) {
            abort(403, 'Anda bukan admin yang ditugaskan untuk gudang ini.');
        }

        $validated = $request->validate([
            'bc_doc_number' => ['nullable', 'string', 'max:80'],
            'bc_doc_date'   => ['nullable', 'date'],
        ]);

        DB::transaction(function () use ($delivery, $validated, $emp) {
            $locked = DeliveryOrder::query()
                ->with(['items', 'packingList'])
                ->whereKey($delivery->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === 'SHIPPED') {
                abort(422, 'Surat Jalan ini sudah berstatus SHIPPED.');
            }

            $cartonIds = $locked->items->pluck('packing_carton_id')->filter()->unique()->values();
            if ($cartonIds->isNotEmpty()) {
                DB::table('packing_cartons')
                    ->whereIn('id', $cartonIds)
                    ->update(['status' => 'SHIPPED']);
            }

            if ($locked->packing_list_id) {
                $currentShipped = (float) DB::table('packing_lists')
                    ->where('id', $locked->packing_list_id)
                    ->value('qty_shipped');

                DB::table('packing_lists')
                    ->where('id', $locked->packing_list_id)
                    ->update(['qty_shipped' => $currentShipped + (float) $locked->total_qty]);
            }

            $locked->update([
                'status'        => 'SHIPPED',
                'bc_doc_number' => $validated['bc_doc_number'] ?? $locked->bc_doc_number,
                'bc_doc_date'   => $validated['bc_doc_date'] ?? $locked->bc_doc_date,
                'shipped_by'    => $emp?->id,
                'shipped_at'    => now(),
            ]);

            if ($locked->sales_order_id) {
                $this->syncSalesOrderDeliveryStatus((int) $locked->sales_order_id, $emp?->id);
            }
        });

        $delivery->refresh();
        $this->dispatchDeliveryAlert($delivery, $emp);

        return back()->with('toast', [
            'title'    => 'Pengiriman Diposting',
            'message'  => "{$delivery->delivery_number} berstatus SHIPPED & status Sales Order telah disinkronkan.",
            'severity' => 'success',
        ]);
    }

    public function pdf(DeliveryOrder $delivery): View
    {
        $emp = $this->currentEmployee();
        abort_unless($this->canView($emp), 403, 'Anda tidak memiliki akses ke dokumen Surat Jalan.');

        $allowedWhIds = $this->allowedWarehouseIds($emp);
        if (is_array($allowedWhIds) && ! in_array((int) $delivery->warehouse_id, $allowedWhIds, true)) {
            abort(403, 'Anda tidak memiliki akses ke dokumen Surat Jalan gudang ini.');
        }

        $delivery->load([
            'packingList',
            'salesOrder',
            'workOrder',
            'warehouse',
            'customer',
            'creator',
            'shipper',
            'items.item',
            'items.carton',
        ]);

        $printedBy = $emp?->name ?? auth()->user()?->name ?? '-';

        return view('pages.warehouse.delivery.pdf', compact('delivery', 'printedBy'));
    }

    private function syncSalesOrderDeliveryStatus(int $salesOrderId, ?int $actorId = null): void
    {
        if (! $salesOrderId || ! Schema::hasTable('sales_orders') || ! Schema::hasTable('sales_order_items')) {
            return;
        }

        $so = SalesOrder::query()->whereKey($salesOrderId)->first();
        if (! $so) {
            return;
        }

        $totalOrdered = (float) DB::table('sales_order_items')
            ->where('sales_order_id', $so->id)
            ->sum('qty_order');

        $totalShipped = (float) DeliveryOrder::query()
            ->where('sales_order_id', $so->id)
            ->where('status', 'SHIPPED')
            ->sum('total_qty');

        if ($totalOrdered <= 0) {
            return;
        }

        $nextStatus = $totalShipped >= $totalOrdered
            ? 'DELIVERED'
            : ($totalShipped > 0 ? 'PARTIAL_DELIVERED' : $so->status);

        if ($nextStatus !== $so->status) {
            $so->update([
                'status'     => $nextStatus,
                'updated_by' => $actorId ?? $so->updated_by,
            ]);

            if (Schema::hasTable('sales_order_logs')) {
                DB::table('sales_order_logs')->insert([
                    'sales_order_id' => $so->id,
                    'action'         => $nextStatus,
                    'actor_id'       => $actorId,
                    'note'           => "Sinkron otomatis dari Surat Jalan (total shipped: {$totalShipped} / {$totalOrdered})",
                    'created_at'     => now(),
                ]);
            }
        }
    }

    private function dispatchDeliveryAlert(DeliveryOrder $delivery, ?Employee $emp): void
    {
        $delivery->loadMissing('salesOrder');
        $soNum = $delivery->salesOrder?->so_number ?? '-';
        $event = $delivery->status === 'SHIPPED' ? 'DELIVERY_SHIPPED' : 'DELIVERY_CREATED';
        $title = $delivery->status === 'SHIPPED'
            ? "Surat Jalan SHIPPED: {$delivery->delivery_number}"
            : "Draft Surat Jalan: {$delivery->delivery_number}";
        $url = route('warehouse.delivery.index', ['tab' => 'history', 'highlight' => $delivery->id]);

        $this->alerts->notifyPermissionHolders(
            ['sales_order.view', 'ppic.view', 'warehouse.view', 'menu.delivery.view', 'finance.view'],
            'WAREHOUSE',
            $event,
            $title,
            "{$delivery->total_cartons} karton ({$delivery->total_qty} pcs) untuk SO {$soNum} · Armada {$delivery->vehicle_no} ({$delivery->driver_name}).",
            $delivery->status === 'SHIPPED' ? 'success' : 'info',
            $url,
            "delivery:{$delivery->id}:{$event}",
            [
                'delivery_order_id' => $delivery->id,
                'delivery_number'   => $delivery->delivery_number,
                'sales_order_id'    => $delivery->sales_order_id,
                'total_cartons'     => $delivery->total_cartons,
                'total_qty'         => (float) $delivery->total_qty,
                'created_by'        => $emp?->id,
            ]
        );
    }
}