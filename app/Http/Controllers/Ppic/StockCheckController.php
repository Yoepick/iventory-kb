<?php

namespace App\Http\Controllers\Ppic;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\SalesOrder;
use App\Models\SalesOrderStockCheck;
use App\Models\StockReservation;
use App\Models\WarehouseStock;
use App\Models\WarehouseStockMovement;
use App\Services\Alerts\UserAlertService;
use App\Services\Ppic\StockCheckService;
use App\Support\PermissionGate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class StockCheckController extends Controller
{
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

        $emp->loadMissing('jobLevel.roles');

        return collect($emp->jobLevel?->roles ?? [])
            ->contains(fn ($r) => strtoupper((string) ($r->code ?? '')) === 'SUPER_ADMIN');
    }

    private function canPpic(string $action): bool
    {
        $emp = $this->currentEmployee();
        if (! $emp) {
            return false;
        }
        if ($this->isSuperAdmin($emp)) {
            return true;
        }
        if (PermissionGate::allows('ppic', $action)) {
            return true;
        }
        if ($action === 'create_pr' && (
            PermissionGate::allows('purchase_requisitions', 'create')
            || PermissionGate::allows('menu_pr', 'view')
        )) {
            return true;
        }

        $codes = match ($action) {
            'view'      => ['menu.ppic.view', 'ppic.stock_check.view', 'ppic.view'],
            'notes'     => ['ppic.stock_check.run', 'ppic.update'],
            'revision'  => ['ppic.stock_check.run', 'ppic.update'],
            'handoff'   => ['ppic.stock_check.run', 'ppic.update'],
            'reserve'   => ['ppic.stock_reserve', 'ppic.update'],
            'create_pr' => [
                'purchase_requisitions.create',
                'purchase_requisition.create',
                'menu.pr.create',
                'menu.pr.view',
                'ppic.stock_check.run',
                'ppic.update',
            ],
            default     => ["ppic.{$action}"],
        };

        if (method_exists($emp, 'hasPermission')) {
            foreach ($codes as $code) {
                if ($emp->hasPermission($code)) {
                    return true;
                }
            }
        }

        $emp->loadMissing('jobLevel.roles.permissions');
        $roleCodes = collect($emp->jobLevel?->roles ?? [])
            ->flatMap(fn ($r) => $r->permissions ?? collect())
            ->map(fn ($p) => strtolower((string) ($p->code ?? '')))
            ->filter();

        return $roleCodes->intersect(array_map('strtolower', $codes))->isNotEmpty();
    }

    public function index(Request $request, StockCheckService $service): View
    {
        abort_unless($this->canPpic('view'), 403, 'Anda tidak memiliki hak akses Cek Stok & Reservasi PPIC.');

        $statusFilter = strtoupper((string) $request->input('status', 'ALL'));
        $search       = trim((string) $request->input('q', ''));
        $selectedSoId = (int) $request->input('so_id', 0);

        $hasSoNumber = Schema::hasTable('sales_orders') && Schema::hasColumn('sales_orders', 'so_number');
        $hasCode     = Schema::hasTable('sales_orders') && Schema::hasColumn('sales_orders', 'code');

        $orders = SalesOrder::query()
            ->whereIn('status', ['APPROVED', 'STOCK_CHECK', 'RESERVED'])
            ->when($statusFilter !== 'ALL' && $statusFilter !== '', fn ($q) => $q->where('status', $statusFilter))
            ->when($search !== '', function ($q) use ($search, $hasSoNumber, $hasCode) {
                $q->where(function ($sub) use ($search, $hasSoNumber, $hasCode) {
                    if ($hasSoNumber) {
                        $sub->where('so_number', 'like', "%{$search}%");
                    }
                    if ($hasCode) {
                        $method = $hasSoNumber ? 'orWhere' : 'where';
                        $sub->{$method}('code', 'like', "%{$search}%");
                    }
                });
            })
            ->orderByRaw("FIELD(status, 'APPROVED', 'STOCK_CHECK', 'RESERVED')")
            ->orderByDesc('id')
            ->paginate(12)
            ->withQueryString();

        $evaluations = [];
        foreach ($orders as $so) {
            $evaluations[$so->id] = $service->evaluateSoMrp($so);
        }

        $selectedSo = $selectedSoId > 0
            ? ($orders->firstWhere('id', $selectedSoId) ?? SalesOrder::find($selectedSoId))
            : $orders->first();

        $selectedEval = $selectedSo
            ? ($evaluations[$selectedSo->id] ?? $service->evaluateSoMrp($selectedSo))
            : null;

        $logColumns = ['id', 'status'];
        if ($hasSoNumber) {
            $logColumns[] = 'so_number';
        } elseif ($hasCode) {
            $logColumns[] = 'code';
        }

        $logs = SalesOrderStockCheck::query()
            ->with(['salesOrder:' . implode(',', $logColumns), 'checkedBy:id,name'])
            ->when($selectedSo, fn ($q) => $q->where('sales_order_id', $selectedSo->id))
            ->latest('checked_at')
            ->limit(15)
            ->get();

        $abilities = [
            'notes'     => $this->canPpic('notes'),
            'revision'  => $this->canPpic('revision'),
            'handoff'   => $this->canPpic('handoff'),
            'reserve'   => $this->canPpic('reserve'),
            'create_pr' => $this->canPpic('create_pr'),
        ];

        return view('pages.ppic.stock-check.index', compact(
            'orders',
            'evaluations',
            'selectedSo',
            'selectedEval',
            'logs',
            'statusFilter',
            'search',
            'abilities'
        ));
    }

    public function updateNotes(Request $request, SalesOrder $salesOrder, StockCheckService $service): RedirectResponse
    {
        abort_unless($this->canPpic('notes'), 403, 'Anda tidak memiliki hak akses Catatan Evaluasi PPIC.');

        $currentStatus = strtoupper((string) $salesOrder->status);
        if (! in_array($currentStatus, ['APPROVED', 'STOCK_CHECK'], true)) {
            return redirect()
                ->route('ppic.stock-check.index', ['so_id' => $salesOrder->id])
                ->withErrors(['status' => 'Catatan evaluasi hanya dapat diubah saat status APPROVED atau STOCK_CHECK.']);
        }

        $validated = $request->validate([
            'notes' => ['required', 'string', 'max:500'],
        ]);

        $actor = $this->currentEmployee();
        $soLabel = $salesOrder->so_number ?? $salesOrder->code ?? ('SO-' . $salesOrder->id);
        $eval = $service->evaluateSoMrp($salesOrder);

        DB::transaction(function () use ($salesOrder, $validated, $actor, $currentStatus, $eval) {
            SalesOrderStockCheck::create([
                'sales_order_id'         => $salesOrder->id,
                'status_from'            => $currentStatus,
                'status_to'              => $currentStatus,
                'total_bom_lines'        => $eval['total_bom_lines'],
                'shortage_lines'         => $eval['shortage_lines'],
                'total_required_qty'     => $eval['total_required_qty'],
                'total_available_qty'    => $eval['total_available_qty'],
                'total_shortage_qty'     => $eval['total_shortage_qty'],
                'outcome'                => 'NOTES',
                'notes'                  => trim($validated['notes']),
                'checked_by_employee_id' => $actor?->id,
                'checked_at'             => now(),
            ]);
        });

        return redirect()
            ->route('ppic.stock-check.index', ['so_id' => $salesOrder->id])
            ->with('toast', [
                'title'    => 'Catatan Evaluasi Tersimpan',
                'message'  => "Catatan untuk {$soLabel} berhasil dicatat ke log cek stok.",
                'severity' => 'info',
            ]);
    }

    public function handoff(Request $request, SalesOrder $salesOrder, StockCheckService $service): RedirectResponse
    {
        abort_unless($this->canPpic('handoff'), 403, 'Anda tidak memiliki hak akses Handoff STOCK_CHECK.');

        $currentStatus = strtoupper((string) $salesOrder->status);
        if (in_array($currentStatus, ['REVISION_REQUESTED', 'REVISION_REJECTED', 'PENDING_MKT_APPROVAL'], true)) {
            return redirect()
                ->route('ppic.stock-check.index', ['so_id' => $salesOrder->id])
                ->withErrors(['status' => "SO berstatus {$currentStatus} sedang dalam proses revisi Marketing dan belum bisa di-handoff."]);
        }

        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $log = $service->handoffToStockCheck($salesOrder, $this->currentEmployee(), $validated['notes'] ?? null);
        $soLabel = $salesOrder->so_number ?? $salesOrder->code ?? ('SO-' . $salesOrder->id);

        return redirect()
            ->route('ppic.stock-check.index', ['so_id' => $salesOrder->id])
            ->with('toast', [
                'title'    => 'Handoff STOCK_CHECK Berhasil',
                'message'  => "{$soLabel} beralih ke STOCK_CHECK ({$log->total_bom_lines} item BOM, shortage: {$log->shortage_lines}).",
                'severity' => $log->shortage_lines > 0 ? 'warning' : 'success',
            ]);
    }

    public function reserve(
        Request $request,
        SalesOrder $salesOrder,
        StockCheckService $service,
        UserAlertService $alerts
    ): RedirectResponse {
        abort_unless($this->canPpic('reserve'), 403, 'Anda tidak memiliki hak akses Reservasi Stok MRP.');

        $currentStatus = strtoupper((string) $salesOrder->status);
        if (in_array($currentStatus, ['REVISION_REQUESTED', 'REVISION_REJECTED', 'PENDING_MKT_APPROVAL'], true)) {
            return redirect()
                ->route('ppic.stock-check.index', ['so_id' => $salesOrder->id])
                ->withErrors(['status' => "SO berstatus {$currentStatus} tidak dapat direservasi sebelum revisi disetujui Manager Marketing."]);
        }

        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $actor = $this->currentEmployee();
        $service->reserveForSo($salesOrder, $actor, $validated['notes'] ?? null);

        $salesOrder->refresh();
        $soLabel = $salesOrder->so_number ?? $salesOrder->code ?? ('SO-' . $salesOrder->id);
        $revNo = max(0, (int) ($salesOrder->revision_no ?? 0));

        if (strtoupper((string) $salesOrder->status) === 'RESERVED') {
            $alerts->notifyPermissionHolders(
                permissionCodes: ['sales_orders.view', 'sales_order.view', 'ppic.stock_check.view'],
                module: 'SALES_ORDER',
                eventType: 'STOCK_RESERVED',
                title: "Stok Direservasi: {$soLabel}",
                message: "Reservasi penuh MRP untuk {$soLabel} selesai (status RESERVED).",
                severity: 'success',
                actionUrl: route('ppic.stock-check.index', ['so_id' => $salesOrder->id]),
                dedupePrefix: "so_reserved:{$salesOrder->id}:rev:{$revNo}",
                meta: [
                    'sales_order_id' => $salesOrder->id,
                    'so_number'      => $soLabel,
                    'revision_no'    => $revNo,
                ]
            );
        }

        return redirect()
            ->route('ppic.stock-check.index', ['so_id' => $salesOrder->id])
            ->with('toast', [
                'title'    => 'Reservasi Stok Berhasil',
                'message'  => "Stok MRP untuk {$soLabel} telah direservasi.",
                'severity' => 'success',
            ]);
    }

    public function revision(
        Request $request,
        SalesOrder $salesOrder,
        StockCheckService $service,
        UserAlertService $alerts
    ): RedirectResponse {
        abort_unless($this->canPpic('revision'), 403, 'Anda tidak memiliki hak akses Revisi SO.');

        $currentStatus = strtoupper((string) $salesOrder->status);
        if (! in_array($currentStatus, ['APPROVED', 'STOCK_CHECK', 'RESERVED'], true)) {
            return redirect()
                ->route('ppic.stock-check.index', ['so_id' => $salesOrder->id])
                ->withErrors(['status' => "SO berstatus {$currentStatus} tidak dapat diajukan revisi."]);
        }

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $actor = $this->currentEmployee();
        $soLabel = $salesOrder->so_number ?? $salesOrder->code ?? ('SO-' . $salesOrder->id);
        $reason = trim($validated['reason']);
        $eval = $service->evaluateSoMrp($salesOrder);
        $releasedCount = 0;
        $nextRev = max(1, (int) ($salesOrder->revision_no ?? 0) + 1);

        DB::transaction(function () use (
            $salesOrder,
            $actor,
            $currentStatus,
            $reason,
            $eval,
            $soLabel,
            $nextRev,
            $alerts,
            &$releasedCount
        ) {
            $lockedSo = SalesOrder::query()->whereKey($salesOrder->id)->lockForUpdate()->firstOrFail();

            if (Schema::hasTable('stock_reservations')) {
                $activeReservations = StockReservation::query()
                    ->where('sales_order_id', $lockedSo->id)
                    ->where('status', StockReservation::STATUS_RESERVED)
                    ->lockForUpdate()
                    ->get();

                foreach ($activeReservations as $res) {
                    $stock = WarehouseStock::query()
                        ->whereKey($res->warehouse_stock_id)
                        ->lockForUpdate()
                        ->first();

                    if ($stock) {
                        $releaseQty = min((float) $stock->qty_reserved, (float) $res->qty_reserved);
                        $stock->update([
                            'qty_reserved'     => max(0.0, (float) $stock->qty_reserved - $releaseQty),
                            'last_movement_at' => now(),
                        ]);

                        if (Schema::hasTable('warehouse_stock_movements')) {
                            WarehouseStockMovement::create([
                                'warehouse_stock_id'     => $stock->id,
                                'warehouse_id'           => $stock->warehouse_id,
                                'item_id'                => $stock->item_id,
                                'bc_doc_type'            => $stock->bc_doc_type,
                                'movement_type'          => 'RELEASE_RESERVE',
                                'qty_before'             => (float) $stock->qty_on_hand,
                                'qty_delta'              => $releaseQty,
                                'qty_after'              => (float) $stock->qty_on_hand,
                                'reference_code'         => $soLabel,
                                'reason'                 => "Release reservasi karena revisi SO: {$reason}",
                                'created_by_employee_id' => $actor?->id,
                            ]);
                        }
                    }

                    $res->update([
                        'status' => defined(StockReservation::class . '::STATUS_RELEASED')
                            ? StockReservation::STATUS_RELEASED
                            : 'RELEASED',
                    ]);
                    $releasedCount++;
                }
            }

            if (class_exists(\App\Services\Ppic\FulfilledOrderWorkflowService::class)) {
                try {
                    app(\App\Services\Ppic\FulfilledOrderWorkflowService::class)->cancelStaleStockDraftPr($lockedSo, $actor);
                } catch (\Throwable $e) {
                    // Abaikan jika belum ada Draft PR stale
                }
            }

            $updatePayload = ['status' => 'REVISION_REQUESTED'];
            if (Schema::hasColumn('sales_orders', 'revision_no')) {
                $updatePayload['revision_no'] = $nextRev;
            }
            if (Schema::hasColumn('sales_orders', 'revision_reason')) {
                $updatePayload['revision_reason'] = $reason;
            }
            if (Schema::hasColumn('sales_orders', 'revision_requested_by')) {
                $updatePayload['revision_requested_by'] = $actor?->id;
            }
            $lockedSo->update($updatePayload);

            if (Schema::hasTable('sales_order_revisions')) {
                $items = Schema::hasTable('sales_order_items')
                    ? DB::table('sales_order_items')->where('sales_order_id', $lockedSo->id)->get()
                    : collect();

                DB::table('sales_order_revisions')->insert([
                    'sales_order_id'    => $lockedSo->id,
                    'revision_no'       => $nextRev,
                    'action'            => 'REQUESTED',
                    'notes'             => $reason,
                    'actor_employee_id' => $actor?->id,
                    'snapshot_json'     => json_encode($items),
                    'created_at'        => now(),
                    'updated_at'        => now(),
                ]);
            }

            $noteSuffix = $releasedCount > 0 ? " (Melepas {$releasedCount} reservasi aktif)" : '';

            SalesOrderStockCheck::create([
                'sales_order_id'         => $lockedSo->id,
                'status_from'            => $currentStatus,
                'status_to'              => 'REVISION_REQUESTED',
                'total_bom_lines'        => $eval['total_bom_lines'],
                'shortage_lines'         => $eval['shortage_lines'],
                'total_required_qty'     => $eval['total_required_qty'],
                'total_available_qty'    => $eval['total_available_qty'],
                'total_shortage_qty'     => $eval['total_shortage_qty'],
                'outcome'                => 'REVISION_REQUESTED',
                'notes'                  => "Revisi Rev-{$nextRev} ke Marketing: {$reason}{$noteSuffix}",
                'checked_by_employee_id' => $actor?->id,
                'checked_at'             => now(),
            ]);

            $mktUrl = route('marketing.sales-orders.index', ['so_id' => $lockedSo->id]);
            $meta = [
                'sales_order_id' => $lockedSo->id,
                'so_number'      => $soLabel,
                'revision_no'    => $nextRev,
                'from_status'    => $currentStatus,
                'released_count' => $releasedCount,
            ];

            $alerts->notifyPermissionHolders(
                permissionCodes: ['sales_orders.update', 'sales_order.update'],
                module: 'SALES_ORDER',
                eventType: 'REVISION_REQUESTED',
                title: "Permintaan Revisi {$soLabel} (Rev-{$nextRev})",
                message: "PPIC mengajukan revisi {$soLabel} (dari {$currentStatus}): {$reason}{$noteSuffix}",
                severity: 'warning',
                actionUrl: $mktUrl,
                dedupePrefix: "so_rev_req:{$lockedSo->id}:rev:{$nextRev}:staff",
                meta: $meta
            );

            $alerts->notifyPermissionHolders(
                permissionCodes: ['sales_orders.approve', 'sales_order.approve'],
                module: 'SALES_ORDER',
                eventType: 'REVISION_REQUESTED_INFO',
                title: "Info Revisi {$soLabel} (Rev-{$nextRev})",
                message: "PPIC mengajukan revisi {$soLabel} ke Staff Marketing: {$reason}",
                severity: 'info',
                actionUrl: $mktUrl,
                dedupePrefix: "so_rev_req:{$lockedSo->id}:rev:{$nextRev}:mgr",
                meta: $meta
            );
        });

        return redirect()
            ->route('ppic.stock-check.index', ['so_id' => $salesOrder->id])
            ->with('toast', [
                'title'    => 'Revisi SO Diajukan',
                'message'  => $releasedCount > 0
                    ? "Revisi {$soLabel} (Rev-{$nextRev}) tercatat, {$releasedCount} reservasi dilepas & dikirim ke Marketing."
                    : "Revisi {$soLabel} (Rev-{$nextRev}) tercatat dan dikirim ke Marketing.",
                'severity' => 'warning',
            ]);
    }

    public function previewBom(Request $request, \App\Services\Ppic\StockCheckService $service)
    {
        abort_unless($this->canPpic('view'), 403);

        $data = $request->validate([
            'item_id'       => ['required', 'integer', 'exists:items,id'],
            'bom_header_id' => ['nullable', 'integer'],
            'qty'           => ['required', 'numeric', 'min:0.0001'],
        ]);

        $qty = (float) $data['qty'];

        $bomHeader = DB::table('bom_headers')
            ->when(! empty($data['bom_header_id']), fn ($q) => $q->where('id', (int) $data['bom_header_id']))
            ->where('finished_item_id', (int) $data['item_id'])
            ->where('is_active', 1)
            ->orderByDesc('id')
            ->first();

        if (! $bomHeader) {
            return response()->json([
                'has_bom'        => false,
                'all_available'  => false,
                'shortage_count' => 0,
                'lines'          => [],
                'message'        => 'BOM aktif belum ditemukan untuk item ini.',
            ]);
        }

        $components = DB::table('bom_items as bi')
            ->join('items as i', 'i.id', '=', 'bi.component_item_id')
            ->leftJoin('units as u', 'u.id', '=', 'bi.unit_id')
            ->where('bi.bom_header_id', $bomHeader->id)
            ->orderBy('bi.sort_order')
            ->get([
                'bi.component_item_id',
                'bi.sort_order',
                'bi.usage_ratio',
                'bi.scrap_percent',
                'i.sku',
                'i.name',
                'u.code as unit_code',
            ]);

        $compIds = $components->pluck('component_item_id')->unique()->values();

        $stocks = Schema::hasTable('warehouse_stocks')
            ? DB::table('warehouse_stocks as ws')
                ->leftJoin('warehouses as w', 'w.id', '=', 'ws.warehouse_id')
                ->whereIn('ws.item_id', $compIds)
                ->when(Schema::hasColumn('warehouses', 'is_mrp_included'), fn ($q) => $q->where('w.is_mrp_included', 1))
                ->groupBy('ws.item_id')
                ->selectRaw('ws.item_id, COALESCE(SUM(GREATEST(ws.qty_on_hand - ws.qty_reserved, 0)), 0) as available')
                ->pluck('available', 'ws.item_id')
            : collect();

        $lines = [];
        $shortageCount = 0;

        foreach ($components as $c) {
            $scrapMultiplier = 1 + ((float) ($c->scrap_percent ?? 0) / 100);
            $required = $qty * (float) $c->usage_ratio * $scrapMultiplier;
            $available = (float) ($stocks[$c->component_item_id] ?? 0);
            $shortage = max(0, $required - $available);
            $isEnough = $shortage <= 0.00001;

            if (! $isEnough) {
                $shortageCount++;
            }

            $lines[] = [
                'item_id'    => (int) $c->component_item_id,
                'sort_order' => (int) $c->sort_order,
                'sku'        => $c->sku,
                'name'       => $c->name,
                'unit'       => $c->unit_code ?? '',
                'required'   => round($required, 4),
                'available'  => round($available, 4),
                'shortage'   => round($shortage, 4),
                'is_enough'  => $isEnough,
            ];
        }

        return response()->json([
            'has_bom'        => true,
            'bom_code'       => $bomHeader->bom_code,
            'all_available'  => $shortageCount === 0,
            'shortage_count' => $shortageCount,
            'lines'          => $lines,
        ]);
    }
}