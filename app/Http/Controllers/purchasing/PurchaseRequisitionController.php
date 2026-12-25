<?php

namespace App\Http\Controllers\Purchasing;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Item;
use App\Models\PurchaseRequisition;
use App\Models\PurchaseRequisitionItem;
use App\Models\SalesOrder;
use App\Services\Alerts\UserAlertService;
use App\Support\PermissionGate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PurchaseRequisitionController extends Controller
{
    private function currentEmployee(): ?Employee
    {
        $user = auth()->user();
        if (! $user) {
            return null;
        }

        if ($user instanceof Employee) {
            return $user;
        }

        if (isset($user->employee) && $user->employee instanceof Employee) {
            return $user->employee;
        }

        if (Schema::hasTable('employees')) {
            if (Schema::hasColumn('employees', 'user_id') && isset($user->id)) {
                $emp = Employee::where('user_id', $user->id)->first();
                if ($emp) {
                    return $emp;
                }
            }
            if (isset($user->employee_id) && (int) $user->employee_id > 0) {
                return Employee::find((int) $user->employee_id);
            }
        }

        return null;
    }

    private function isSuperAdmin(?Employee $emp = null): bool
    {
        $emp = $emp ?? $this->currentEmployee();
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

    private function employeePermissionCodes(Employee $emp): array
    {
        $codes = collect();

        if (method_exists($emp, 'loadMissing')) {
            $emp->loadMissing('jobLevel.roles.permissions');
        }

        foreach ($emp->jobLevel?->roles ?? [] as $role) {
            foreach ($role->permissions ?? [] as $perm) {
                $code = strtolower(trim((string) ($perm->code ?? '')));
                if ($code !== '') {
                    $codes->push($code);
                }
            }
        }

        foreach (['roles', 'permissions'] as $rel) {
            if (method_exists($emp, $rel)) {
                $emp->loadMissing($rel);
                if ($rel === 'roles') {
                    foreach ($emp->roles ?? [] as $role) {
                        foreach ($role->permissions ?? [] as $perm) {
                            $code = strtolower(trim((string) ($perm->code ?? '')));
                            if ($code !== '') {
                                $codes->push($code);
                            }
                        }
                    }
                } else {
                    foreach ($emp->permissions ?? [] as $perm) {
                        $code = strtolower(trim((string) ($perm->code ?? '')));
                        if ($code !== '') {
                            $codes->push($code);
                        }
                    }
                }
            }
        }

        return $codes->unique()->values()->all();
    }

    private function itemCategoryColumn(): ?string
    {
        foreach (['category_id', 'item_category_id'] as $col) {
            if (Schema::hasColumn('items', $col)) {
                return $col;
            }
        }

        return null;
    }

    private function allowedItemCategoryIdsForItemModule(?Employee $emp = null): ?Collection
    {
        $emp = $emp ?? $this->currentEmployee();
        if (! $emp) {
            return collect();
        }

        $isSuper = $this->isSuperAdmin($emp);

        if (method_exists($emp, 'loadMissing')) {
            $emp->loadMissing('jobLevel.roles');
        }

        $roleIds = collect($emp->jobLevel?->roles ?? [])
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        if (empty($roleIds)) {
            return $isSuper ? null : collect();
        }

        // 1. Sumber utama: role_item_categories
        if (Schema::hasTable('role_item_categories')) {
            $fkCol = collect(['item_category_id', 'category_id'])
                ->first(fn ($col) => Schema::hasColumn('role_item_categories', $col));

            if ($fkCol && Schema::hasColumn('role_item_categories', 'role_id')) {
                $ricQuery = DB::table('role_item_categories')
                    ->whereIn('role_id', $roleIds);

                if (Schema::hasColumn('role_item_categories', 'can_create_pr')) {
                    $ricQuery->where('can_create_pr', 1);
                }

                $ricIds = $ricQuery->pluck($fkCol)
                    ->map(fn ($id) => (int) $id)
                    ->filter(fn ($id) => $id > 0)
                    ->unique()
                    ->values();

                if ($ricIds->isNotEmpty()) {
                    return $ricIds;
                }
            }
        }

        // 2. Fallback: role_permission (jika role_item_categories kosong)
        $pivotTable = collect(['role_permission', 'permission_role', 'role_permissions'])
            ->first(fn ($t) => Schema::hasTable($t));

        if (! $pivotTable || ! Schema::hasTable('permissions')) {
            return $isSuper ? null : collect();
        }

        $codes = DB::table($pivotTable . ' as rp')
            ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->whereIn('rp.role_id', $roleIds)
            ->pluck('p.code');

        $itemIds = collect();
        $prIds   = collect();

        foreach ($codes as $code) {
            $norm = strtolower(trim((string) $code));
            if (preg_match('/^item\.category\.(?:id\.)?(\d+)$/', $norm, $m)) {
                $itemIds->push((int) $m[1]);
            } elseif (preg_match('/^(?:pr\.category|pr_category|item_category)\.(?:id\.)?(\d+)$/', $norm, $m)) {
                $prIds->push((int) $m[1]);
            }
        }

        $resolved = $itemIds->isNotEmpty() ? $itemIds : $prIds;

        if ($isSuper && $resolved->isEmpty()) {
            return null;
        }

        return $resolved->unique()->values();
    }

    private function canPr(string $action): bool
    {
        $emp = $this->currentEmployee();
        if (! $emp) {
            return false;
        }

        if ($this->isSuperAdmin($emp)) {
            return true;
        }

        $allowedCodes = match ($action) {
            'view' => [
                'purchase_requisitions.view',
                'purchase_requisition.view',
                'pr.view',
                'menu.pr.view',
            ],
            'create' => [
                'purchase_requisitions.create',
                'purchase_requisition.create',
                'pr.create',
            ],
            'update' => [
                'purchase_requisitions.update',
                'purchase_requisition.update',
                'pr.update',
            ],
            'delete' => [
                'purchase_requisitions.delete',
                'purchase_requisition.delete',
                'pr.delete',
            ],
            'submit' => [
                'purchase_requisitions.submit',
                'purchase_requisition.submit',
                'pr.submit',
            ],
            'approve' => [
                'purchase_requisitions.approve',
                'purchase_requisition.approve',
                'pr.approve',
            ],
            default => [
                "purchase_requisitions.{$action}",
                "purchase_requisition.{$action}",
                "pr.{$action}",
            ],
        };

        $allowedLower = array_map('strtolower', $allowedCodes);
        $ownedCodes = $this->employeePermissionCodes($emp);

        if (! empty($ownedCodes) && array_intersect($ownedCodes, $allowedLower) !== []) {
            return true;
        }

        if (method_exists($emp, 'hasPermission')) {
            foreach ($allowedCodes as $code) {
                if ($emp->hasPermission($code)) {
                    return true;
                }
            }
        }

        if ($action === 'view') {
            return PermissionGate::allows('purchase_requisitions', 'view')
                || PermissionGate::allows('pr', 'view')
                || PermissionGate::allows('menu_pr', 'view');
        }

        return PermissionGate::allows('purchase_requisitions', $action)
            || PermissionGate::allows('pr', $action);
    }

    private function nextPrNumber(): string
    {
        $prefix = 'PR-' . now()->format('Ym') . '-';
        $last = PurchaseRequisition::query()
            ->where('pr_number', 'like', $prefix . '%')
            ->orderByDesc('id')
            ->value('pr_number');

        $seq = 1;
        if ($last && preg_match('/(\d+)$/', $last, $m)) {
            $seq = ((int) $m[1]) + 1;
        }

        return $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }

    public function index(Request $request): View
    {
        $canView = $this->canPr('view');
        abort_unless($canView, 403, 'Anda tidak memiliki hak akses View Purchase Requisition.');

        $emp = $this->currentEmployee();
        $isSuper = $this->isSuperAdmin($emp);
        $allowedCategoryIds = $this->allowedItemCategoryIdsForItemModule($emp);
        $categoryCol = $this->itemCategoryColumn();
        $hasCatTable = Schema::hasTable('item_categories');

        $status = strtoupper(trim((string) $request->query('status', 'ALL')));
        $search = trim((string) $request->query('q', ''));

        $applyCategoryScope = function ($query) use ($allowedCategoryIds, $categoryCol, $isSuper) {
            if ($isSuper || $allowedCategoryIds === null || ! $categoryCol) {
                return;
            }

            if ($allowedCategoryIds->isEmpty()) {
                $query->whereRaw('1 = 0');
                return;
            }

            $query->whereHas('items.item', fn ($iq) => $iq->whereIn($categoryCol, $allowedCategoryIds->all()));
        };

        $requisitionsQuery = PurchaseRequisition::query()
            ->with(['salesOrder', 'requestedBy', 'submittedBy'])
            ->withCount('items')
            ->when($status !== '' && $status !== 'ALL', fn ($q) => $q->where('status', $status))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('pr_number', 'like', "%{$search}%")
                        ->orWhereHas('salesOrder', fn ($so) => $so->where('so_number', 'like', "%{$search}%"));
                });
            });

        $applyCategoryScope($requisitionsQuery);

        $requisitions = $requisitionsQuery
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        $selectedId = (int) $request->query('pr_id', 0);
        $detailBaseQuery = PurchaseRequisition::with(['items.item', 'salesOrder', 'requestedBy', 'submittedBy']);
        $applyCategoryScope($detailBaseQuery);

        $selectedPr = $selectedId > 0
            ? (clone $detailBaseQuery)->find($selectedId)
            : (clone $detailBaseQuery)->latest('id')->first();

        $itemsQuery = Item::query()
            ->when(Schema::hasColumn('items', 'is_active'), fn ($q) => $q->where('items.is_active', 1));

        if ($categoryCol && $hasCatTable) {
            $itemsQuery->leftJoin('item_categories as ic', 'ic.id', '=', "items.{$categoryCol}");
        }

        if (! $isSuper && $allowedCategoryIds !== null && $categoryCol) {
            if ($allowedCategoryIds->isEmpty()) {
                $itemsQuery->whereRaw('1 = 0');
            } else {
                $itemsQuery->whereIn("items.{$categoryCol}", $allowedCategoryIds->all());
            }
        }

        $selectCols = ['items.id', 'items.sku', 'items.name', 'items.unit_id'];
        if ($categoryCol) {
            $selectCols[] = DB::raw("items.{$categoryCol} as item_category_id");
        }
        if ($categoryCol && $hasCatTable) {
            $selectCols[] = DB::raw('ic.name as category_name');
        }

        $masterItems = $itemsQuery
            ->orderBy('items.sku')
            ->get($selectCols);

        $categoryOptions = collect();
        if ($hasCatTable) {
            $catQuery = DB::table('item_categories');
            if (Schema::hasColumn('item_categories', 'is_active')) {
                $catQuery->where('is_active', 1);
            }
            if (! $isSuper && $allowedCategoryIds !== null) {
                if ($allowedCategoryIds->isEmpty()) {
                    $catQuery->whereRaw('1 = 0');
                } else {
                    $catQuery->whereIn('id', $allowedCategoryIds->all());
                }
            }
            $categoryOptions = $catQuery
                ->orderBy('name')
                ->pluck('name')
                ->map(fn ($v) => trim((string) $v))
                ->filter()
                ->unique()
                ->values();
        }

        $categoryScopeLabel = ($isSuper || $allowedCategoryIds === null)
            ? 'Semua Kategori Item'
            : ($allowedCategoryIds->isEmpty()
                ? 'Tidak ada kategori aktif untuk role Anda'
                : 'Terbatas sesuai Role (' . $allowedCategoryIds->count() . ' kategori)');

        $abilities = [
            'view'    => $canView,
            'create'  => $this->canPr('create'),
            'submit'  => $this->canPr('submit'),
            'approve' => $this->canPr('approve'),
        ];

        return view('pages.purchasing.purchase-requisitions.index', compact(
            'requisitions',
            'selectedPr',
            'masterItems',
            'categoryOptions',
            'categoryScopeLabel',
            'status',
            'search',
            'abilities'
        ));
    }

    public function generateFromStockCheck(
        Request $request,
        SalesOrder $salesOrder,
        StockCheckService $service,
        UserAlertService $alerts
    ): RedirectResponse {
        abort_unless($this->canPr('create'), 403, 'Anda tidak memiliki hak akses membuat PR dari Cek Stok.');

        $eval = $service->evaluateSoMrp($salesOrder);
        $shortageLines = collect($eval['lines'] ?? [])
            ->filter(fn ($l) => (float) ($l['shortage_qty'] ?? 0) > 0)
            ->values();

        if ($shortageLines->isEmpty()) {
            return redirect()
                ->route('ppic.stock-check.index', ['so_id' => $salesOrder->id])
                ->withErrors(['pr' => 'Tidak ada komponen shortage pada SO ini untuk dijadikan PR.']);
        }

        $actor = $this->currentEmployee();
        $soLabel = $salesOrder->so_number ?? $salesOrder->code ?? ("SO-{$salesOrder->id}");
        $submitNow = $request->boolean('submit_now');

        $pr = DB::transaction(function () use ($salesOrder, $soLabel, $shortageLines, $actor, $submitNow) {
            $pr = PurchaseRequisition::query()
                ->where('sales_order_id', $salesOrder->id)
                ->where('source_type', 'STOCK_CHECK_SHORTAGE')
                ->where('status', PurchaseRequisition::STATUS_DRAFT)
                ->first();

            if (! $pr) {
                $pr = PurchaseRequisition::create([
                    'pr_number'                  => $this->nextPrNumber(),
                    'sales_order_id'             => $salesOrder->id,
                    'source_type'                => 'STOCK_CHECK_SHORTAGE',
                    'status'                     => PurchaseRequisition::STATUS_DRAFT,
                    'requested_by_employee_id' => $actor?->id,
                    'notes'                      => "Auto-generated dari shortage BOM MRP {$soLabel}",
                ]);
            }

            $pr->items()->delete();

            foreach ($shortageLines as $line) {
                $itemId = (int) ($line['item_id'] ?? 0);
                if ($itemId <= 0) {
                    $itemId = (int) (Item::where('sku', $line['item_sku'] ?? '')->value('id') ?? 0);
                }
                if ($itemId <= 0) {
                    continue;
                }

                $reqQty   = (float) ($line['required_qty'] ?? 0);
                $availQty = (float) ($line['available_qty'] ?? 0);
                $shortQty = max(0.0001, (float) ($line['shortage_qty'] ?? 0));

                PurchaseRequisitionItem::create([
                    'purchase_requisition_id' => $pr->id,
                    'item_id'                 => $itemId,
                    'unit_id'                 => $line['unit_id'] ?? Item::whereKey($itemId)->value('unit_id'),
                    'bom_header_id'           => $line['bom_header_id'] ?? null,
                    'qty_required'            => $reqQty,
                    'qty_available'           => $availQty,
                    'qty_requested'           => $shortQty,
                    'notes'                   => 'Shortage BOM MRP',
                ]);
            }

            if ($submitNow) {
                $pr->update([
                    'status'                   => PurchaseRequisition::STATUS_SUBMITTED,
                    'submitted_by_employee_id' => $actor?->id,
                    'submitted_at'             => now(),
                ]);
            }

            return $pr->fresh();
        });

        if ($submitNow) {
            $this->notifyPurchasing($pr, $alerts);
        }

        return redirect()
            ->route('ppic.purchase-requisitions.index', ['pr_id' => $pr->id])
            ->with('toast', [
                'title'    => $submitNow ? 'PR Dibuat & Diajukan' : 'Draft PR Dibuat',
                'message'  => "{$pr->pr_number} dari {$soLabel} berhasil diproses ({$shortageLines->count()} item shortage).",
                'severity' => 'success',
            ]);
    }

    public function storeManual(Request $request, UserAlertService $alerts): RedirectResponse
    {
        abort_unless($this->canPr('create'), 403, 'Anda tidak memiliki hak akses membuat PR manual.');

        $validated = $request->validate([
            'sales_order_id'        => ['nullable', 'integer', 'exists:sales_orders,id'],
            'notes'                 => ['nullable', 'string', 'max:500'],
            'submit_now'            => ['nullable', 'boolean'],
            'items'                 => ['required', 'array', 'min:1'],
            'items.*.item_id'       => ['required', 'integer', 'exists:items,id'],
            'items.*.qty_requested' => ['required', 'numeric', 'min:0.0001'],
            'items.*.notes'         => ['nullable', 'string', 'max:255'],
        ]);

        $actor = $this->currentEmployee();
        $isSuper = $this->isSuperAdmin($actor);
        $allowedCategoryIds = $this->allowedItemCategoryIdsForItemModule($actor);
        $categoryCol = $this->itemCategoryColumn();

        if (! $isSuper && $allowedCategoryIds !== null && $categoryCol) {
            $requestedItemIds = collect($validated['items'])
                ->pluck('item_id')
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values();

            $unauthorizedCount = Item::query()
                ->whereIn('id', $requestedItemIds->all())
                ->where(function ($q) use ($allowedCategoryIds, $categoryCol) {
                    if ($allowedCategoryIds->isEmpty()) {
                        $q->whereRaw('1 = 0');
                    } else {
                        $q->whereNull($categoryCol)
                            ->orWhereNotIn($categoryCol, $allowedCategoryIds->all());
                    }
                })
                ->count();

            if ($unauthorizedCount > 0 || $allowedCategoryIds->isEmpty()) {
                throw ValidationException::withMessages([
                    'items' => 'Terdapat item di luar kategori yang diizinkan untuk role Anda.',
                ]);
            }
        }

        $submitNow = (bool) ($validated['submit_now'] ?? false);

        $pr = DB::transaction(function () use ($validated, $actor, $submitNow) {
            $pr = PurchaseRequisition::create([
                'pr_number'                  => $this->nextPrNumber(),
                'sales_order_id'             => $validated['sales_order_id'] ?? null,
                'source_type'                => 'MANUAL',
                'status'                     => $submitNow ? PurchaseRequisition::STATUS_SUBMITTED : PurchaseRequisition::STATUS_DRAFT,
                'requested_by_employee_id' => $actor?->id,
                'submitted_by_employee_id' => $submitNow ? $actor?->id : null,
                'submitted_at'             => $submitNow ? now() : null,
                'notes'                      => $validated['notes'] ?? null,
            ]);

            foreach ($validated['items'] as $row) {
                $itemId = (int) $row['item_id'];
                $qty = (float) $row['qty_requested'];

                PurchaseRequisitionItem::create([
                    'purchase_requisition_id' => $pr->id,
                    'item_id'                 => $itemId,
                    'unit_id'                 => Item::whereKey($itemId)->value('unit_id'),
                    'qty_required'            => $qty,
                    'qty_available'           => 0,
                    'qty_requested'           => $qty,
                    'notes'                   => $row['notes'] ?? 'Input manual PPIC',
                ]);
            }

            return $pr;
        });

        if ($submitNow) {
            $this->notifyPurchasing($pr, $alerts);
        }

        return redirect()
            ->route('ppic.purchase-requisitions.index', ['pr_id' => $pr->id])
            ->with('toast', [
                'title'    => $submitNow ? 'PR Manual Diajukan' : 'Draft PR Manual Tersimpan',
                'message'  => "{$pr->pr_number} berhasil dibuat.",
                'severity' => 'success',
            ]);
    }

    public function submit(PurchaseRequisition $purchaseRequisition, UserAlertService $alerts): RedirectResponse
    {
        abort_unless($this->canPr('submit'), 403, 'Anda tidak memiliki hak akses mengajukan PR ke Purchasing.');

        if ($purchaseRequisition->status !== PurchaseRequisition::STATUS_DRAFT) {
            return redirect()
                ->route('ppic.purchase-requisitions.index', ['pr_id' => $purchaseRequisition->id])
                ->withErrors(['status' => 'Hanya PR berstatus DRAFT yang dapat diajukan ke Purchasing.']);
        }

        $actor = $this->currentEmployee();

        $purchaseRequisition->update([
            'status'                     => PurchaseRequisition::STATUS_SUBMITTED,
            'submitted_by_employee_id' => $actor?->id,
            'submitted_at'             => now(),
        ]);

        $this->notifyPurchasing($purchaseRequisition, $alerts);

        return redirect()
            ->route('ppic.purchase-requisitions.index', ['pr_id' => $purchaseRequisition->id])
            ->with('toast', [
                'title'    => 'PR Diajukan ke Purchasing',
                'message'  => "Notifikasi pengajuan {$purchaseRequisition->pr_number} telah dikirim ke departemen Purchasing.",
                'severity' => 'info',
            ]);
    }

    public function approve(PurchaseRequisition $purchaseRequisition, UserAlertService $alerts): RedirectResponse
    {
        abort_unless($this->canPr('approve'), 403, 'Anda tidak memiliki hak akses approve PR.');

        $allowedStatuses = [
            PurchaseRequisition::STATUS_SUBMITTED,
            defined(PurchaseRequisition::class . '::STATUS_IN_REVIEW') ? PurchaseRequisition::STATUS_IN_REVIEW : 'IN_REVIEW',
            defined(PurchaseRequisition::class . '::STATUS_PENDING_APPROVAL') ? PurchaseRequisition::STATUS_PENDING_APPROVAL : 'PENDING_APPROVAL',
        ];

        if (! in_array((string) $purchaseRequisition->status, $allowedStatuses, true)) {
            return redirect()
                ->route('ppic.purchase-requisitions.index', ['pr_id' => $purchaseRequisition->id])
                ->withErrors(['status' => 'Status PR tidak dapat di-approve langsung.']);
        }

        $actor = $this->currentEmployee();

        $purchaseRequisition->update([
            'status'                    => PurchaseRequisition::STATUS_APPROVED,
            'approved_by_employee_id' => $actor?->id,
            'approved_at'               => now(),
        ]);

        $alerts->notifyPermissionHolders(
            permissionCodes: ['ppic.stock_check.view', 'purchase_requisitions.create', 'pr.view'],
            module: 'PURCHASING',
            eventType: 'PR_APPROVED',
            title: "PR Disetujui: {$purchaseRequisition->pr_number}",
            message: "Departemen Purchasing menyetujui {$purchaseRequisition->pr_number}.",
            severity: 'success',
            actionUrl: route('ppic.purchase-requisitions.index', ['pr_id' => $purchaseRequisition->id]),
            dedupePrefix: "pr_approved:{$purchaseRequisition->id}",
            meta: ['purchase_requisition_id' => $purchaseRequisition->id, 'pr_number' => $purchaseRequisition->pr_number]
        );

        return redirect()
            ->route('ppic.purchase-requisitions.index', ['pr_id' => $purchaseRequisition->id])
            ->with('toast', [
                'title'    => 'PR Disetujui',
                'message'  => "{$purchaseRequisition->pr_number} berstatus APPROVED.",
                'severity' => 'success',
            ]);
    }

    private function notifyPurchasing(PurchaseRequisition $pr, UserAlertService $alerts): void
    {
        $pr->loadMissing('salesOrder');
        $soLabel = $pr->salesOrder?->so_number ?? ($pr->sales_order_id ? "SO-{$pr->sales_order_id}" : 'Non-SO');

        $alerts->notifyPermissionHolders(
            permissionCodes: [
                'purchase_requisitions.approve',
                'purchase_requisitions.view',
                'pr.view',
            ],
            module: 'PURCHASING',
            eventType: 'PR_SUBMITTED',
            title: "Pengajuan PR Baru: {$pr->pr_number}",
            message: "PPIC mengajukan {$pr->pr_number} ({$soLabel}) untuk diproses Purchasing.",
            severity: 'warning',
            actionUrl: route('ppic.purchase-requisitions.index', ['pr_id' => $pr->id]),
            dedupePrefix: "pr_submitted:{$pr->id}:v" . ($pr->updated_at?->timestamp ?? time()),
            meta: [
                'purchase_requisition_id' => $pr->id,
                'pr_number'               => $pr->pr_number,
                'sales_order_id'          => $pr->sales_order_id,
                'source_type'             => $pr->source_type,
            ]
        );
    }
}