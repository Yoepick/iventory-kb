<?php

namespace App\Http\Controllers\Purchasing;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\PurchaseRequisition;
use App\Services\Alerts\UserAlertService;
use App\Support\PermissionGate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class PurchasingPrController extends Controller
{
    private function prStatus(string $key, string $fallback): string
    {
        $const = PurchaseRequisition::class . '::STATUS_' . $key;

        return defined($const) ? (string) constant($const) : $fallback;
    }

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
            if (Schema::hasColumn('employees', 'user_id')) {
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

    private function canPurchasing(string $action): bool
    {
        $emp = $this->currentEmployee();
        if (! $emp) {
            return false;
        }

        if (method_exists($emp, 'hasRole') && $emp->hasRole('SUPER_ADMIN')) {
            return true;
        }

        // Untuk aksi selain 'view', cek PermissionGate secara ketat
        if ($action !== 'view' && PermissionGate::allows('purchase_requisitions', $action)) {
            return true;
        }

        // 'view' di controller ini berarti akses ke antrean/detail/PDF PR, bukan sekadar menu.purchasing.view
        $codes = match ($action) {
            'view'            => ['purchase_requisitions.view', 'purchase_requisitions.process', 'purchase_requisitions.approve', 'purchase_requisitions.reject'],
            'process'         => ['purchase_requisitions.process'],
            'select_supplier' => ['purchase_requisitions.process', 'purchase_requisitions.update'],
            'submit_manager'  => ['purchase_requisitions.process', 'purchase_requisitions.submit_manager'],
            'approve'         => ['purchase_requisitions.approve'],
            'reject'          => ['purchase_requisitions.reject'],
            default           => ["purchase_requisitions.{$action}"],
        };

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

    private function prColumns(): array
    {
        return Schema::hasTable('purchase_requisitions')
            ? Schema::getColumnListing('purchase_requisitions')
            : [];
    }

    private function priColumns(): array
    {
        return Schema::hasTable('purchase_requisition_items')
            ? Schema::getColumnListing('purchase_requisition_items')
            : [];
    }

    private function filterExistingColumns(string $table, array $payload): array
    {
        $cols = $table === 'purchase_requisitions' ? $this->prColumns() : $this->priColumns();
        if (empty($cols)) {
            return [];
        }

        return array_intersect_key($payload, array_flip($cols));
    }

    private function loadSuppliers(): Collection
    {
        if (! Schema::hasTable('suppliers')) {
            return collect();
        }

        $q = DB::table('suppliers');
        if (Schema::hasColumn('suppliers', 'is_active')) {
            $q->where('is_active', 1);
        }

        $cols = ['id'];
        foreach (['code', 'supplier_code', 'name', 'origin_type', 'supply_origin', 'default_currency_id', 'payment_terms', 'lead_time_days'] as $col) {
            if (Schema::hasColumn('suppliers', $col)) {
                $cols[] = $col;
            }
        }

        $orderCol = Schema::hasColumn('suppliers', 'name') ? 'name' : 'id';

        return $q->orderBy($orderCol)->get($cols);
    }

    private function loadCurrencies(): Collection
    {
        if (! Schema::hasTable('currencies')) {
            return collect();
        }

        $q = DB::table('currencies');
        if (Schema::hasColumn('currencies', 'is_active')) {
            $q->where('is_active', 1);
        }

        $cols = ['id'];
        foreach (['code', 'symbol', 'name', 'rate_to_idr', 'exchange_rate'] as $col) {
            if (Schema::hasColumn('currencies', $col)) {
                $cols[] = $col;
            }
        }

        $orderCol = Schema::hasColumn('currencies', 'code') ? 'code' : 'id';

        return $q->orderBy($orderCol)->get($cols);
    }

    public function index(Request $request): View
    {
        abort_unless($this->canPurchasing('view'), 403, 'Anda tidak memiliki akses menu Purchasing PR.');

        $emp = $this->currentEmployee();
        $stSubmitted       = $this->prStatus('SUBMITTED', 'SUBMITTED');
        $stInReview        = $this->prStatus('IN_REVIEW', 'IN_REVIEW');
        $stPendingApproval = $this->prStatus('PENDING_APPROVAL', 'PENDING_APPROVAL');
        $stRejected        = $this->prStatus('REJECTED', 'REJECTED');
        $stApproved        = $this->prStatus('APPROVED', 'APPROVED');

        $status = strtoupper(trim((string) $request->query('status', 'ALL')));
        $search = trim((string) $request->query('q', ''));

        $queueStatuses = [
            $stSubmitted,
            $stInReview,
            $stPendingApproval,
            $stRejected,
            $stApproved,
        ];

        $requisitions = PurchaseRequisition::query()
            ->with(['salesOrder', 'requestedBy', 'submittedBy', 'reviewedBy', 'approvedBy'])
            ->withCount('items')
            ->whereIn('status', $queueStatuses)
            ->when($status !== '' && $status !== 'ALL', fn ($q) => $q->where('status', $status))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('pr_number', 'like', "%{$search}%")
                        ->orWhereHas('salesOrder', fn ($so) => $so->where('so_number', 'like', "%{$search}%"));
                });
            })
            ->orderByRaw(
                'FIELD(status, ?, ?, ?, ?, ?)',
                [$stSubmitted, $stInReview, $stPendingApproval, $stRejected, $stApproved]
            )
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        $selectedId = (int) $request->query('pr_id', 0);
        $selectedPr = $selectedId > 0
            ? PurchaseRequisition::with(['items.item', 'salesOrder', 'requestedBy', 'submittedBy'])->find($selectedId)
            : $requisitions->first()?->load(['items.item', 'salesOrder', 'requestedBy', 'submittedBy']);

        $suppliers = $this->loadSuppliers();
        $currencies = $this->loadCurrencies();
        $supplierMap = $suppliers->keyBy(fn ($s) => (int) $s->id);
        $currencyMap = $currencies->keyBy(fn ($c) => (int) $c->id);

        $prNotifications = collect();
        $unreadPrAlerts = 0;

        if ($emp && Schema::hasTable('user_alerts')) {
            $recipientCol = collect(['recipient_employee_id', 'employee_id'])
                ->first(fn ($col) => Schema::hasColumn('user_alerts', $col));

            if ($recipientCol) {
                $alertBase = DB::table('user_alerts')
                    ->where($recipientCol, $emp->id)
                    ->whereRaw("UPPER(COALESCE(module, '')) = 'PURCHASING'");

                $unreadPrAlerts = (clone $alertBase)->whereNull('read_at')->count();
                $prNotifications = (clone $alertBase)
                    ->orderByRaw('CASE WHEN read_at IS NULL THEN 0 ELSE 1 END')
                    ->orderByDesc('id')
                    ->limit(10)
                    ->get();
            }
        }

        $stats = [
            'submitted'        => PurchaseRequisition::where('status', $stSubmitted)->count(),
            'in_review'        => PurchaseRequisition::where('status', $stInReview)->count(),
            'pending_approval' => PurchaseRequisition::where('status', $stPendingApproval)->count(),
            'approved'         => PurchaseRequisition::where('status', $stApproved)->count(),
            'rejected'         => PurchaseRequisition::where('status', $stRejected)->count(),
        ];

        $abilities = [
            'process'         => $this->canPurchasing('process'),
            'select_supplier' => $this->canPurchasing('select_supplier'),
            'submit_manager'  => $this->canPurchasing('submit_manager'),
            'approve'         => $this->canPurchasing('approve'),
            'reject'          => $this->canPurchasing('reject'),
        ];

        $prCols = $this->prColumns();
        $priCols = $this->priColumns();
        $schemaCapabilities = [
            'has_pr_supplier'    => in_array('supplier_id', $prCols, true),
            'has_pri_supplier'   => in_array('supplier_id', $priCols, true),
            'has_pr_currency'    => in_array('currency_id', $prCols, true),
            'has_payment_mode'   => in_array('payment_mode', $prCols, true),
            'has_pri_pricing'    => in_array('unit_price', $priCols, true) || in_array('estimated_unit_price', $priCols, true),
            'has_bc_columns'     => in_array('supply_origin', $prCols, true) || in_array('bc_doc_type', $prCols, true),
            'has_reviewed_cols'  => in_array('reviewed_at', $prCols, true),
            'has_rejected_cols'  => in_array('rejection_reason', $prCols, true),
        ];

        return view('pages.purchasing.pr-queue.index', compact(
            'requisitions',
            'selectedPr',
            'suppliers',
            'currencies',
            'supplierMap',
            'currencyMap',
            'prNotifications',
            'unreadPrAlerts',
            'stats',
            'status',
            'search',
            'abilities',
            'schemaCapabilities'
        ));
    }

    public function startReview(PurchaseRequisition $purchaseRequisition, UserAlertService $alerts): RedirectResponse
    {
        abort_unless($this->canPurchasing('process'), 403);

        $stSubmitted = $this->prStatus('SUBMITTED', 'SUBMITTED');
        $stInReview  = $this->prStatus('IN_REVIEW', 'IN_REVIEW');

        if ($purchaseRequisition->status !== $stSubmitted) {
            return back()->withErrors(['status' => 'Hanya PR SUBMITTED yang bisa mulai diproses.']);
        }

        $actor = $this->currentEmployee();

        $payload = $this->filterExistingColumns('purchase_requisitions', [
            'status'                  => $stInReview,
            'reviewed_by_employee_id' => $actor?->id,
            'reviewed_at'             => now(),
        ]);

        $purchaseRequisition->forceFill($payload)->save();

        if ($purchaseRequisition->requested_by_employee_id) {
            $alerts->notifyEmployee(
                employeeId: (int) $purchaseRequisition->requested_by_employee_id,
                module: 'PURCHASING',
                eventType: 'PR_IN_REVIEW',
                title: "PR Diproses Purchasing: {$purchaseRequisition->pr_number}",
                message: "Departemen Purchasing sedang memproses {$purchaseRequisition->pr_number}.",
                severity: 'info',
                actionUrl: route('purchasing.pr.index', ['status' => $stInReview, 'pr_id' => $purchaseRequisition->id]),
                dedupeKey: "pr_review:{$purchaseRequisition->id}",
                meta: ['actor_employee_id' => $actor?->id, 'purchase_requisition_id' => $purchaseRequisition->id]
            );
        }

        return redirect()
            ->route('purchasing.pr.index', ['status' => $stInReview, 'pr_id' => $purchaseRequisition->id])
            ->with('toast', ['title' => 'Diproses', 'message' => "{$purchaseRequisition->pr_number} masuk tahap {$stInReview}.", 'severity' => 'info']);
    }

    public function selectSupplier(
        Request $request,
        PurchaseRequisition $purchaseRequisition,
        UserAlertService $alerts
    ): RedirectResponse {
        abort_unless($this->canPurchasing('select_supplier'), 403);

        $stSubmitted       = $this->prStatus('SUBMITTED', 'SUBMITTED');
        $stInReview        = $this->prStatus('IN_REVIEW', 'IN_REVIEW');
        $stPendingApproval = $this->prStatus('PENDING_APPROVAL', 'PENDING_APPROVAL');

        $editableStatuses = [$stSubmitted, $stInReview, $stPendingApproval];

        if (! in_array($purchaseRequisition->status, $editableStatuses, true)) {
            return back()->withErrors(['status' => 'Supplier hanya dapat diubah saat PR belum APPROVED/REJECTED.']);
        }

        $validated = $request->validate([
            'supplier_id'            => ['required', 'integer'],
            'currency_id'            => ['nullable', 'integer'],
            'exchange_rate'          => ['nullable', 'numeric', 'min:0.000001'],
            'payment_mode'           => ['required', 'in:CASH,CREDIT'],
            'supply_origin'          => ['nullable', 'in:LOCAL,IMPORT'],
            'bc_doc_type'            => ['nullable', 'string', 'max:20'],
            'payment_terms'          => ['nullable', 'string', 'max:60'],
            'incoterms'              => ['nullable', 'string', 'max:20'],
            'expected_delivery_date' => ['nullable', 'date'],
            'quotation_ref'          => ['nullable', 'string', 'max:100'],
            'notes'                  => ['nullable', 'string', 'max:500'],
            'items'                  => ['nullable', 'array'],
            'items.*.supplier_id'    => ['nullable', 'integer'],
            'items.*.unit_price'     => ['nullable', 'numeric', 'min:0'],
            'items.*.discount_pct'   => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.tax_rate'       => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.lead_time_days' => ['nullable', 'integer', 'min:0', 'max:365'],
        ]);

        if (Schema::hasTable('suppliers')) {
            $exists = DB::table('suppliers')->where('id', (int) $validated['supplier_id'])->exists();
            if (! $exists) {
                return back()->withErrors(['supplier_id' => 'Supplier tidak ditemukan.']);
            }
        }

        $actor = $this->currentEmployee();
        $exchangeRate = (float) ($validated['exchange_rate'] ?? 1);
        $headerCurrencyId = ! empty($validated['currency_id']) ? (int) $validated['currency_id'] : null;
        $paymentMode = strtoupper((string) $validated['payment_mode']);
        $paymentTerms = trim((string) ($validated['payment_terms'] ?? ''));

        if ($paymentMode === 'CASH' && $paymentTerms === '') {
            $paymentTerms = 'CASH / CBD';
        }

        $nextStatus = $purchaseRequisition->status === $stSubmitted
            ? $stInReview
            : $purchaseRequisition->status;

        DB::transaction(function () use (
            $purchaseRequisition,
            $validated,
            $actor,
            $exchangeRate,
            $headerCurrencyId,
            $paymentMode,
            $paymentTerms,
            $nextStatus
        ) {
            $headerPayload = $this->filterExistingColumns('purchase_requisitions', [
                'status'                           => $nextStatus,
                'supplier_id'                      => (int) $validated['supplier_id'],
                'currency_id'                      => $headerCurrencyId,
                'exchange_rate'                    => $exchangeRate > 0 ? $exchangeRate : 1,
                'payment_mode'                     => $paymentMode,
                'supply_origin'                    => strtoupper((string) ($validated['supply_origin'] ?? 'LOCAL')),
                'bc_doc_type'                      => $validated['bc_doc_type'] ?? null,
                'payment_terms'                    => $paymentTerms !== '' ? $paymentTerms : null,
                'incoterms'                        => $validated['incoterms'] ?? null,
                'expected_delivery_date'           => $validated['expected_delivery_date'] ?? null,
                'quotation_ref'                    => $validated['quotation_ref'] ?? null,
                'notes'                            => $validated['notes'] ?? $purchaseRequisition->notes,
                'reviewed_by_employee_id'          => $purchaseRequisition->reviewed_by_employee_id ?? $actor?->id,
                'reviewed_at'                      => $purchaseRequisition->reviewed_at ?? now(),
                'supplier_selected_by_employee_id' => $actor?->id,
                'supplier_selected_at'             => now(),
            ]);

            if (! empty($headerPayload)) {
                $purchaseRequisition->forceFill($headerPayload)->save();
                DB::table('purchase_requisitions')
                    ->where('id', $purchaseRequisition->id)
                    ->update($headerPayload);
            }

            $itemsInput = $validated['items'] ?? [];
            $purchaseRequisition->load('items');

            foreach ($purchaseRequisition->items as $row) {
                $rowInput = $itemsInput[$row->id] ?? $itemsInput[(string) $row->id] ?? [];

                $rowSupplierId = (array_key_exists('supplier_id', $rowInput) && $rowInput['supplier_id'] !== null && $rowInput['supplier_id'] !== '')
                    ? (int) $rowInput['supplier_id']
                    : (int) $validated['supplier_id'];

                $qty = (float) $row->qty_requested;

                $unitPrice = (array_key_exists('unit_price', $rowInput) && $rowInput['unit_price'] !== null && $rowInput['unit_price'] !== '')
                    ? (float) $rowInput['unit_price']
                    : (float) ($row->unit_price ?? $row->estimated_unit_price ?? 0);

                $discountPct = (array_key_exists('discount_pct', $rowInput) && $rowInput['discount_pct'] !== null && $rowInput['discount_pct'] !== '')
                    ? (float) $rowInput['discount_pct']
                    : (float) ($row->discount_pct ?? 0);

                $taxRate = (array_key_exists('tax_rate', $rowInput) && $rowInput['tax_rate'] !== null && $rowInput['tax_rate'] !== '')
                    ? (float) $rowInput['tax_rate']
                    : (float) ($row->tax_rate ?? 0);

                $leadTime = (array_key_exists('lead_time_days', $rowInput) && $rowInput['lead_time_days'] !== null && $rowInput['lead_time_days'] !== '')
                    ? (int) $rowInput['lead_time_days']
                    : ($row->lead_time_days ?? null);

                $netBeforeTax = ($qty * $unitPrice) * (1 - ($discountPct / 100));
                $lineTotal = $netBeforeTax * (1 + ($taxRate / 100));

                $itemPayload = $this->filterExistingColumns('purchase_requisition_items', [
                    'supplier_id'          => $rowSupplierId,
                    'currency_id'          => $headerCurrencyId,
                    'unit_price'           => $unitPrice,
                    'estimated_unit_price' => $unitPrice,
                    'discount_pct'         => $discountPct,
                    'tax_rate'             => $taxRate,
                    'line_total'           => round($lineTotal, 2),
                    'lead_time_days'       => $leadTime,
                ]);

                if (! empty($itemPayload)) {
                    $row->forceFill($itemPayload)->save();
                    DB::table('purchase_requisition_items')
                        ->where('id', $row->id)
                        ->update($itemPayload);
                }
            }
        });

        if ($purchaseRequisition->requested_by_employee_id) {
            $supplierName = Schema::hasTable('suppliers')
                ? (DB::table('suppliers')->where('id', (int) $validated['supplier_id'])->value('name') ?? 'Supplier #' . $validated['supplier_id'])
                : 'Supplier #' . $validated['supplier_id'];

            $alerts->notifyEmployee(
                employeeId: (int) $purchaseRequisition->requested_by_employee_id,
                module: 'PURCHASING',
                eventType: 'PR_SUPPLIER_SELECTED',
                title: "Supplier Dipilih: {$purchaseRequisition->pr_number}",
                message: "Purchasing menetapkan {$supplierName} ({$paymentMode}) untuk {$purchaseRequisition->pr_number}.",
                severity: 'info',
                actionUrl: route('purchasing.pr.index', ['status' => $nextStatus, 'pr_id' => $purchaseRequisition->id]),
                dedupeKey: "pr_supplier:{$purchaseRequisition->id}",
                meta: ['actor_employee_id' => $actor?->id, 'purchase_requisition_id' => $purchaseRequisition->id, 'payment_mode' => $paymentMode]
            );
        }

        return redirect()
            ->route('purchasing.pr.index', ['status' => $nextStatus, 'pr_id' => $purchaseRequisition->id])
            ->with('toast', [
                'title'    => 'Supplier Tersimpan',
                'message'  => "Supplier, model pembelian ({$paymentMode}), dan harga {$purchaseRequisition->pr_number} tersimpan.",
                'severity' => 'success',
            ]);
    }

    public function submitToManager(PurchaseRequisition $purchaseRequisition, UserAlertService $alerts): RedirectResponse
    {
        abort_unless($this->canPurchasing('submit_manager'), 403);

        $stSubmitted       = $this->prStatus('SUBMITTED', 'SUBMITTED');
        $stInReview        = $this->prStatus('IN_REVIEW', 'IN_REVIEW');
        $stPendingApproval = $this->prStatus('PENDING_APPROVAL', 'PENDING_APPROVAL');

        if (! in_array($purchaseRequisition->status, [$stSubmitted, $stInReview], true)) {
            return back()->withErrors(['status' => 'Hanya PR SUBMITTED atau IN_REVIEW yang dapat diajukan ke SPV / Manager Purchasing.']);
        }

        if (Schema::hasColumn('purchase_requisitions', 'supplier_id') && empty($purchaseRequisition->supplier_id)) {
            return back()->withErrors(['supplier_id' => 'Simpan pemilihan supplier dan model pembelian (Tunai/Kredit) terlebih dahulu.']);
        }

        $actor = $this->currentEmployee();

        $payload = $this->filterExistingColumns('purchase_requisitions', [
            'status'                              => $stPendingApproval,
            'reviewed_by_employee_id'             => $purchaseRequisition->reviewed_by_employee_id ?? $actor?->id,
            'reviewed_at'                         => $purchaseRequisition->reviewed_at ?? now(),
            'submitted_to_manager_by_employee_id' => $actor?->id,
            'submitted_to_manager_at'             => now(),
        ]);

        $purchaseRequisition->forceFill($payload)->save();

        $modeLabel = strtoupper((string) ($purchaseRequisition->payment_mode ?? 'CREDIT'));

        $alerts->notifyPermissionHolders(
            permissionCodes: ['purchase_requisitions.approve'],
            module: 'PURCHASING',
            eventType: 'PR_PENDING_MANAGER_APPROVAL',
            title: "Menunggu Approval SPV/Mgr: {$purchaseRequisition->pr_number}",
            message: "PR {$purchaseRequisition->pr_number} ({$modeLabel}) diajukan untuk persetujuan SPV / Manager Purchasing.",
            severity: 'warning',
            actionUrl: route('purchasing.pr.index', ['status' => $stPendingApproval, 'pr_id' => $purchaseRequisition->id]),
            dedupePrefix: "pr_mgr_submit:{$purchaseRequisition->id}",
            meta: [
                'actor_employee_id'       => $actor?->id,
                'purchase_requisition_id' => $purchaseRequisition->id,
                'payment_mode'            => $modeLabel,
            ]
        );

        return redirect()
            ->route('purchasing.pr.index', ['status' => $stPendingApproval, 'pr_id' => $purchaseRequisition->id])
            ->with('toast', [
                'title'    => 'Diajukan ke SPV / Manager',
                'message'  => "{$purchaseRequisition->pr_number} berstatus {$stPendingApproval}.",
                'severity' => 'info',
            ]);
    }

    public function approve(PurchaseRequisition $purchaseRequisition, UserAlertService $alerts): RedirectResponse
    {
        abort_unless($this->canPurchasing('approve'), 403);

        $stInReview        = $this->prStatus('IN_REVIEW', 'IN_REVIEW');
        $stPendingApproval = $this->prStatus('PENDING_APPROVAL', 'PENDING_APPROVAL');
        $stApproved        = $this->prStatus('APPROVED', 'APPROVED');

        if (! in_array((string) $purchaseRequisition->status, [$stInReview, $stPendingApproval], true)) {
            return back()->withErrors(['status' => 'Hanya PR IN_REVIEW atau PENDING_APPROVAL yang dapat di-approve.']);
        }

        if (Schema::hasColumn('purchase_requisitions', 'supplier_id') && empty($purchaseRequisition->supplier_id)) {
            return back()->withErrors(['supplier_id' => 'Pilih supplier utama terlebih dahulu sebelum approve PR.']);
        }

        $actor = $this->currentEmployee();

        $payload = $this->filterExistingColumns('purchase_requisitions', [
            'status'                  => $stApproved,
            'approved_by_employee_id' => $actor?->id,
            'approved_at'             => now(),
        ]);

        $purchaseRequisition->forceFill($payload)->save();

        $alerts->notifyPermissionHolders(
            permissionCodes: ['ppic.stock_check.view', 'purchase_requisitions.create'],
            module: 'PURCHASING',
            eventType: 'PR_APPROVED',
            title: "PR Disetujui: {$purchaseRequisition->pr_number}",
            message: "SPV/Manager Purchasing menyetujui {$purchaseRequisition->pr_number}.",
            severity: 'success',
            actionUrl: route('purchasing.pr.index', ['status' => $stApproved, 'pr_id' => $purchaseRequisition->id]),
            dedupePrefix: "pr_approved:{$purchaseRequisition->id}",
            meta: ['actor_employee_id' => $actor?->id, 'purchase_requisition_id' => $purchaseRequisition->id]
        );

        return redirect()
            ->route('purchasing.pr.index', ['status' => $stApproved, 'pr_id' => $purchaseRequisition->id])
            ->with('toast', ['title' => 'PR Disetujui', 'message' => "{$purchaseRequisition->pr_number} berstatus {$stApproved}.", 'severity' => 'success']);
    }

    public function reject(Request $request, PurchaseRequisition $purchaseRequisition, UserAlertService $alerts): RedirectResponse
    {
        abort_unless($this->canPurchasing('reject'), 403);

        $blockedStatuses = [
            $this->prStatus('CONVERTED_TO_PO', 'CONVERTED_TO_PO'),
            $this->prStatus('CANCELLED', 'CANCELLED'),
        ];

        if (in_array((string) $purchaseRequisition->status, $blockedStatuses, true)) {
            return back()->withErrors(['status' => 'PR yang sudah dikonversi ke PO atau dibatalkan tidak dapat di-reject.']);
        }

        $data = $request->validate([
            'rejection_reason' => ['required', 'string', 'max:500'],
        ]);

        $stRejected = $this->prStatus('REJECTED', 'REJECTED');
        $actor = $this->currentEmployee();

        $payload = $this->filterExistingColumns('purchase_requisitions', [
            'status'                  => $stRejected,
            'rejected_by_employee_id' => $actor?->id,
            'rejected_at'             => now(),
            'rejection_reason'        => trim($data['rejection_reason']),
        ]);

        $purchaseRequisition->forceFill($payload)->save();

        $alerts->notifyPermissionHolders(
            permissionCodes: ['ppic.stock_check.view', 'purchase_requisitions.create'],
            module: 'PURCHASING',
            eventType: 'PR_REJECTED',
            title: "PR Ditolak / Revisi: {$purchaseRequisition->pr_number}",
            message: "Purchasing menolak {$purchaseRequisition->pr_number}: {$data['rejection_reason']}",
            severity: 'danger',
            actionUrl: route('purchasing.pr.index', ['status' => $stRejected, 'pr_id' => $purchaseRequisition->id]),
            dedupePrefix: "pr_rejected:{$purchaseRequisition->id}",
            meta: ['actor_employee_id' => $actor?->id, 'purchase_requisition_id' => $purchaseRequisition->id]
        );

        return redirect()
            ->route('purchasing.pr.index', ['status' => $stRejected, 'pr_id' => $purchaseRequisition->id])
            ->with('toast', ['title' => 'PR Ditolak', 'message' => "{$purchaseRequisition->pr_number} dikembalikan ke status {$stRejected}.", 'severity' => 'warning']);
    }
    public function downloadPdf(Request $request, PurchaseRequisition $purchaseRequisition)
    {
        abort_unless($this->canPurchasing('view'), 403, 'Anda tidak memiliki akses mengunduh PDF PR.');

        $relations = ['items.item', 'salesOrder', 'requestedBy', 'submittedBy', 'approvedBy'];
        foreach (['reviewedBy', 'rejectedBy', 'supplier'] as $rel) {
            if (method_exists($purchaseRequisition, $rel)) {
                $relations[] = $rel;
            }
        }
        $purchaseRequisition->load($relations);

        $suppliers = $this->loadSuppliers()->keyBy(fn ($s) => (int) $s->id);
        $currencies = $this->loadCurrencies()->keyBy(fn ($c) => (int) $c->id);

        $headerSupplier = $purchaseRequisition->relationLoaded('supplier') && $purchaseRequisition->supplier
            ? $purchaseRequisition->supplier
            : $suppliers->get((int) ($purchaseRequisition->supplier_id ?? 0));

        $headerCurrency = $currencies->get((int) ($purchaseRequisition->currency_id ?? 0));
        $currencyCode = $headerCurrency?->code ?? 'IDR';

        $subtotal = 0.0;
        $discountTotal = 0.0;
        $taxTotal = 0.0;
        $grandTotal = 0.0;

        $itemsSummary = $purchaseRequisition->items->map(function ($row) use ($suppliers, $purchaseRequisition, &$subtotal, &$discountTotal, &$taxTotal, &$grandTotal) {
            $qty = (float) ($row->qty_requested ?? 0);
            $unitPrice = (float) ($row->unit_price ?? $row->estimated_unit_price ?? 0);
            $discPct = (float) ($row->discount_pct ?? 0);
            $taxRate = (float) ($row->tax_rate ?? 0);

            $gross = $qty * $unitPrice;
            $discAmt = $gross * ($discPct / 100);
            $net = $gross - $discAmt;
            $taxAmt = $net * ($taxRate / 100);
            $lineTotal = (float) ($row->line_total ?? 0);
            if ($lineTotal <= 0 && $gross > 0) {
                $lineTotal = $net + $taxAmt;
            }

            $subtotal += $gross;
            $discountTotal += $discAmt;
            $taxTotal += $taxAmt;
            $grandTotal += $lineTotal;

            $rowSupId = (int) ($row->supplier_id ?? $purchaseRequisition->supplier_id ?? 0);
            $rowSup = $suppliers->get($rowSupId);

            return [
                'sku'            => $row->item?->sku ?? '-',
                'name'           => $row->item?->name ?? '-',
                'qty'            => $qty,
                'uom'            => $row->item?->unit?->code ?? ($row->uom ?? 'PCS'),
                'supplier_name'  => $rowSup?->name ?? '-',
                'unit_price'     => $unitPrice,
                'disc_pct'       => $discPct,
                'tax_rate'       => $taxRate,
                'lead_time_days' => $row->lead_time_days,
                'line_total'     => $lineTotal,
            ];
        });

        $paymentMode = strtoupper((string) ($purchaseRequisition->payment_mode ?? 'CREDIT'));
        $paymentTerms = trim((string) ($purchaseRequisition->payment_terms ?? ''));
        $estimatedDueDate = null;

        if ($paymentMode === 'CREDIT') {
            $baseDate = $purchaseRequisition->expected_delivery_date
                ? \Illuminate\Support\Carbon::parse($purchaseRequisition->expected_delivery_date)
                : now();
            if (preg_match('/(\d+)/', $paymentTerms, $m)) {
                $estimatedDueDate = $baseDate->copy()->addDays((int) $m[1]);
            }
        }

        $data = [
            'pr'               => $purchaseRequisition,
            'headerSupplier'   => $headerSupplier,
            'currencyCode'     => $currencyCode,
            'paymentMode'      => $paymentMode,
            'paymentTerms'     => $paymentTerms !== '' ? $paymentTerms : ($paymentMode === 'CASH' ? 'CASH / CBD' : '-'),
            'estimatedDueDate' => $estimatedDueDate,
            'itemsSummary'     => $itemsSummary,
            'subtotal'         => $subtotal,
            'discountTotal'    => $discountTotal,
            'taxTotal'         => $taxTotal,
            'grandTotal'       => $grandTotal,
            'generatedAt'      => now(),
        ];

        if (class_exists(\Barryvdh\DomPDF\Facade\Pdf::class)) {
            $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('pages.purchasing.pr.pdf', $data)
                ->setPaper('a4', 'portrait');

            $filename = 'PR-' . preg_replace('/[^A-Za-z0-9\-_]/', '-', (string) $purchaseRequisition->pr_number) . '.pdf';

            return $request->boolean('download')
                ? $pdf->download($filename)
                : $pdf->stream($filename);
        }

        return response()->view('purchasing.pr.pdf', array_merge($data, ['printFallback' => true]));
    }
}