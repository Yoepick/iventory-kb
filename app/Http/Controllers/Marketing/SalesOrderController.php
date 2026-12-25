<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Models\BomHeader;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Item;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\Unit;
use App\Services\Alerts\UserAlertService;
use App\Support\PermissionGate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SalesOrderController extends Controller
{
    private const POST_APPROVAL_STATUSES = [
        'APPROVED',
        'STOCK_CHECK',
        'RESERVED',
        'IN_PRODUCTION',
        'FG_READY',
        'READY_TO_SHIP',
        'PARTIAL_DELIVERED',
    ];

    public function __construct(private readonly UserAlertService $alerts) {}

    private function isSuperAdmin(object $emp): bool
    {
        return method_exists($emp, 'hasRole') && $emp->hasRole('SUPER_ADMIN');
    }

    private function canSo(string $action): bool
    {
        $user = auth()->user();
        $emp = $user instanceof Employee ? $user : ($user?->employee ?? $user);
        if (! $emp) {
            return false;
        }

        if ($this->isSuperAdmin($emp)) {
            return true;
        }

        if ($action === 'approve') {
            if (Schema::hasTable('role_menus')) {
                return $this->canApproveSoMenu($emp);
            }

            return PermissionGate::allows('sales_order', 'approve');
        }

        if (PermissionGate::allows('sales_order', $action)) {
            return true;
        }

        $codes = match ($action) {
            'view'           => ['menu.sales_order.view', 'sales_order.view', 'sales_order.all'],
            'create'         => ['sales_order.create', 'sales_order.create.approve', 'sales_order.all'],
            'create_approve' => ['sales_order.create.approve', 'sales_order.all'],
            'update'         => ['sales_order.update', 'sales_order.all'],
            'cancel'         => ['sales_order.cancel', 'sales_order.update', 'sales_order.all'],
            'delete'         => ['sales_order.delete', 'sales_order.all'],
            default          => ["sales_order.{$action}", 'sales_order.all'],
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

    private function actorId(): ?int
    {
        $user = auth()->user();
        if (! $user) {
            return null;
        }

        return $user instanceof Employee ? (int) $user->id : (int) ($user->employee?->id ?? $user->id);
    }

    public function index(Request $request): View
    {
        abort_unless($this->canSo('view'), 403, 'Anda tidak memiliki hak akses View Sales Order.');

        $search = trim((string) $request->input('q', ''));
        $status = strtoupper((string) $request->input('status', 'ALL'));

        $orders = SalesOrder::query()
            ->with(['customer', 'currency', 'items.item', 'items.unit', 'items.bomHeader', 'logs'])
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('so_number', 'like', "%{$search}%")
                        ->orWhere('buyer_po_no', 'like', "%{$search}%")
                        ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%"));
                });
            })
            ->when($status !== 'ALL', fn ($q) => $q->where('status', $status))
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $customers = Customer::where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'currency_code', 'discount_percent', 'credit_limit', 'is_bonded_zone']);

        $currencies = Currency::where('is_active', true)
            ->orderByDesc('is_base')
            ->orderBy('code')
            ->get(['code', 'symbol', 'exchange_rate_to_idr', 'is_base']);

        // Filter item untuk SO: prioritaskan FG / Finished Good atau yang punya BOM aktif
        $activeBomItemIds = BomHeader::where('is_active', true)
            ->pluck('finished_item_id')
            ->filter()
            ->unique()
            ->values();

        $itemQuery = Item::where('is_active', true);
        if (Schema::hasColumn('items', 'item_type')) {
            $itemQuery->where(function ($q) use ($activeBomItemIds) {
                $q->whereIn('item_type', ['FG', 'FINISHED_GOOD', 'FINISHED', 'PRODUCT'])
                    ->orWhereIn('id', $activeBomItemIds);
            });
        } elseif ($activeBomItemIds->isNotEmpty()) {
            $itemQuery->whereIn('id', $activeBomItemIds);
        }

        $items = $itemQuery->orderBy('sku')->get(['id', 'sku', 'name', 'unit_id']);
        $units = Unit::where('is_active', true)->orderBy('code')->get(['id', 'code']);
        $boms = BomHeader::where('is_active', true)->orderBy('bom_code')->get(['id', 'bom_code', 'finished_item_id', 'version']);

        $nextSoNumber = $this->generateSoNumber();

        $stats = [
            'total'            => SalesOrder::count(),
            'pending_approval' => SalesOrder::whereIn('status', ['PENDING_APPROVAL', 'PENDING_MKT_APPROVAL'])->count(),
            'approved_active'  => SalesOrder::whereIn('status', self::POST_APPROVAL_STATUSES)->count(),
            'delivered'        => SalesOrder::where('status', 'DELIVERED')->count(),
        ];

        $canApprove = $this->canSo('approve');

        $abilities = [
            'create'         => $this->canSo('create'),
            'create_approve' => $this->canSo('create_approve') && $canApprove,
            'update'         => $this->canSo('update'),
            'approve'        => $canApprove,
            'revision'       => $canApprove || $this->canSo('update'),
            'cancel'         => $this->canSo('cancel'),
            'delete'         => $this->canSo('delete'),
        ];

        return view('pages.marketing.sales-orders.index', compact(
            'orders', 'customers', 'currencies', 'items', 'units', 'boms',
            'stats', 'abilities', 'search', 'status', 'nextSoNumber'
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->canSo('create'), 403, 'Anda tidak memiliki hak akses Create Sales Order.');

        $validated = $this->validatePayload($request);
        $actorId = $this->actorId();
        $directApprove = $request->boolean('direct_approve') && $this->canSo('create_approve') && $this->canSo('approve');
        $submitNow = $request->boolean('submit_now') || $directApprove;

        $so = DB::transaction(function () use ($validated, $actorId, $directApprove, $submitNow) {
            $totals = $this->computeTotals($validated);

            $soNumber = ! empty($validated['so_number'])
                ? strtoupper(trim($validated['so_number']))
                : $this->generateSoNumber();

            $so = SalesOrder::create([
                'so_number'     => $soNumber,
                'buyer_po_no'   => strtoupper(trim($validated['buyer_po_no'])),
                'customer_id'   => $validated['customer_id'],
                'currency_code' => strtoupper($validated['currency_code']),
                'exchange_rate' => $validated['exchange_rate'],
                'order_date'    => $validated['order_date'],
                'delivery_date' => $validated['delivery_date'],
                'incoterms'     => $validated['incoterms'],
                'bc_doc_type'   => $validated['bc_doc_type'],
                ...$totals,
                'status'        => $directApprove ? 'APPROVED' : ($submitNow ? 'PENDING_APPROVAL' : 'DRAFT'),
                'revision_no'   => 0,
                'notes'         => $validated['notes'] ?? null,
                'created_by'    => $actorId,
                'updated_by'    => $actorId,
                'submitted_by'  => $submitNow ? $actorId : null,
                'submitted_at'  => $submitNow ? now() : null,
                'approved_by'   => $directApprove ? $actorId : null,
                'approved_at'   => $directApprove ? now() : null,
            ]);

            $this->syncItems($so, $validated['items']);

            $this->writeLog($so->id, 'CREATED', $actorId, "Buat SO {$so->so_number} (PO: {$so->buyer_po_no})");
            if ($submitNow) {
                $this->writeLog($so->id, 'SUBMITTED', $actorId, 'Diajukan ke Approval Center');
            }
            if ($directApprove) {
                $this->writeLog($so->id, 'APPROVED', $actorId, 'Direct Approved saat pembuatan');
            }

            return $so;
        });

        if ($directApprove) {
            $this->notifyPpicForStockCheck($so);
        } elseif ($submitNow) {
            $this->notifyApprovers($so);
        }

        return back()->with('toast', [
            'title'   => 'Sales Order Tersimpan',
            'message' => "{$so->so_number} berstatus {$so->status}.",
        ]);
    }

    public function update(Request $request, SalesOrder $salesOrder): RedirectResponse
    {
        abort_unless($this->canSo('update'), 403, 'Anda tidak memiliki hak akses Update Sales Order.');

        $status = strtoupper(trim((string) $salesOrder->status));
        abort_unless(
            in_array($status, ['DRAFT', 'REJECTED', 'REVISION_REQUESTED', 'REVISION_REJECTED'], true),
            422,
            'Hanya SO DRAFT, REJECTED, atau revisi yang bisa diubah.'
        );

        $validated = $this->validatePayload($request, $salesOrder->id);
        $actorId = $this->actorId();
        $submitNow = $request->boolean('submit_now');

        DB::transaction(function () use ($submitNow, $salesOrder, $validated, $actorId) {
            $totals = $this->computeTotals($validated);

            $salesOrder->update([
                'buyer_po_no'      => strtoupper(trim($validated['buyer_po_no'])),
                'customer_id'      => $validated['customer_id'],
                'currency_code'    => strtoupper($validated['currency_code']),
                'exchange_rate'    => $validated['exchange_rate'],
                'order_date'       => $validated['order_date'],
                'delivery_date'    => $validated['delivery_date'],
                'incoterms'        => $validated['incoterms'],
                'bc_doc_type'      => $validated['bc_doc_type'],
                ...$totals,
                'notes'            => $validated['notes'] ?? null,
                'rejection_reason' => null,
                'updated_by'       => $actorId,
                'status'           => $submitNow ? 'PENDING_APPROVAL' : $salesOrder->status,
                'submitted_by'     => $submitNow ? $actorId : $salesOrder->submitted_by,
                'submitted_at'     => $submitNow ? now() : $salesOrder->submitted_at,
            ]);

            $salesOrder->items()->delete();
            $this->syncItems($salesOrder, $validated['items']);
            $this->writeLog($salesOrder->id, 'UPDATED', $actorId, 'Perbarui detail SO');
            if ($submitNow) {
                $this->writeLog($salesOrder->id, 'SUBMITTED', $actorId, 'Diajukan ulang untuk approval');
            }
        });

        if ($submitNow) {
            $this->notifyApprovers($salesOrder);
        }

        return back()->with('toast', ['title' => 'SO Diperbarui', 'message' => "{$salesOrder->so_number} berhasil diperbarui."]);
    }

    public function submit(SalesOrder $salesOrder): RedirectResponse
    {
        abort_unless($this->canSo('create') || $this->canSo('update'), 403);

        $status = strtoupper(trim((string) $salesOrder->status));
        abort_unless(in_array($status, ['DRAFT', 'REJECTED', 'REVISION_REQUESTED', 'REVISION_REJECTED'], true), 422);

        $actorId = $this->actorId();
        $salesOrder->update([
            'status'           => 'PENDING_APPROVAL',
            'rejection_reason' => null,
            'submitted_by'     => $actorId,
            'submitted_at'     => now(),
            'updated_by'       => $actorId,
        ]);

        $this->writeLog($salesOrder->id, 'SUBMITTED', $actorId, 'Diajukan ke Approval Center');
        $this->notifyApprovers($salesOrder);

        return back()->with('toast', ['title' => 'SO Diajukan', 'message' => "{$salesOrder->so_number} menunggu approval."]);
    }

    public function approve(SalesOrder $salesOrder): RedirectResponse
    {
        abort_unless($this->canSo('approve'), 403, 'Anda tidak memiliki hak akses Approve Sales Order.');

        $status = strtoupper(trim((string) $salesOrder->status));
        abort_unless(in_array($status, ['PENDING_APPROVAL', 'PENDING_MKT_APPROVAL'], true), 422, 'Hanya SO menunggu approval yang bisa di-approve.');

        $actorId = $this->actorId();
        DB::transaction(function () use ($salesOrder, $actorId) {
            $salesOrder->update([
                'status'      => 'APPROVED',
                'approved_by' => $actorId,
                'approved_at' => now(),
                'updated_by'  => $actorId,
            ]);
            $this->writeLog($salesOrder->id, 'APPROVED', $actorId, 'Disetujui — siap handoff ke PPIC');
        });

        if ($salesOrder->created_by) {
            $this->alerts->notifyEmployee(
                employeeId: (int) $salesOrder->created_by,
                module: 'sales_order',
                eventType: 'APPROVED',
                title: "SO Disetujui: {$salesOrder->so_number}",
                message: 'Sudah APPROVED dan siap dicek stok PPIC.',
                severity: 'success',
                actionUrl: route('marketing.sales-orders.index', ['q' => $salesOrder->so_number]),
                dedupeKey: "so:{$salesOrder->id}:approved"
            );
        }

        $this->notifyPpicForStockCheck($salesOrder);

        return back()->with('toast', [
            'title'   => 'SO Disetujui',
            'message' => "{$salesOrder->so_number} telah APPROVED & notifikasi STOCK_CHECK dikirim ke PPIC.",
        ]);
    }

    public function reject(Request $request, SalesOrder $salesOrder): RedirectResponse
    {
        abort_unless($this->canSo('approve'), 403, 'Anda tidak memiliki hak akses Reject Sales Order.');

        $status = strtoupper(trim((string) $salesOrder->status));
        abort_unless(in_array($status, ['PENDING_APPROVAL', 'PENDING_MKT_APPROVAL'], true), 422);

        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $reason = trim($data['reason']);
        $actorId = $this->actorId();

        $salesOrder->update([
            'status'           => 'REJECTED',
            'rejection_reason' => $reason,
            'updated_by'       => $actorId,
        ]);
        $this->writeLog($salesOrder->id, 'REJECTED', $actorId, 'Ditolak: ' . $reason);

        if ($salesOrder->created_by) {
            $this->alerts->notifyEmployee(
                employeeId: (int) $salesOrder->created_by,
                module: 'sales_order',
                eventType: 'REJECTED',
                title: "SO Ditolak: {$salesOrder->so_number}",
                message: 'Alasan: ' . $reason,
                severity: 'danger',
                actionUrl: route('marketing.sales-orders.index', ['q' => $salesOrder->so_number]),
                dedupeKey: "so:{$salesOrder->id}:rejected"
            );
        }

        return back()->with('toast', ['title' => 'SO Ditolak', 'message' => "{$salesOrder->so_number} dikembalikan ke Marketing."]);
    }

    public function revise(Request $request, SalesOrder $salesOrder): RedirectResponse
    {
        abort_unless($this->canSo('approve') || $this->canSo('update'), 403);

        $status = strtoupper(trim((string) $salesOrder->status));
        abort_unless(in_array($status, ['PENDING_APPROVAL', 'PENDING_MKT_APPROVAL', 'APPROVED', 'STOCK_CHECK', 'RESERVED'], true), 422);

        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        $reason = trim((string) ($data['reason'] ?? ''));

        $actorId = $this->actorId();
        $nextRev = (int) $salesOrder->revision_no + 1;

        $salesOrder->update([
            'status'           => 'DRAFT',
            'revision_no'      => $nextRev,
            'rejection_reason' => $reason !== '' ? $reason : null,
            'approved_by'      => null,
            'approved_at'      => null,
            'updated_by'       => $actorId,
        ]);

        $note = "Diminta revisi ke Rev-{$nextRev}" . ($reason !== '' ? " — Catatan: {$reason}" : '');
        $this->writeLog($salesOrder->id, 'REVISED', $actorId, $note);

        if ($salesOrder->created_by) {
            $this->alerts->notifyEmployee(
                employeeId: (int) $salesOrder->created_by,
                module: 'sales_order',
                eventType: 'REJECTED',
                title: "Revisi SO: {$salesOrder->so_number} (Rev-{$nextRev})",
                message: $reason !== '' ? "Catatan approval: {$reason}" : 'SO dikembalikan ke DRAFT untuk direvisi.',
                severity: 'warning',
                actionUrl: route('marketing.sales-orders.index', ['q' => $salesOrder->so_number]),
                dedupeKey: "so:{$salesOrder->id}:revised:rev{$nextRev}"
            );
        }

        return back()->with('toast', [
            'title'   => 'Dikembalikan untuk Revisi',
            'message' => "{$salesOrder->so_number} kini Rev-{$nextRev} (DRAFT).",
        ]);
    }

    public function destroy(SalesOrder $salesOrder): RedirectResponse
    {
        abort_unless($this->canSo('delete'), 403);

        $status = strtoupper(trim((string) $salesOrder->status));
        abort_unless($status === 'DRAFT', 422, 'Hanya SO DRAFT yang boleh dihapus.');

        $soNumber = $salesOrder->so_number;
        $salesOrder->delete();

        return back()->with('toast', ['title' => 'Dihapus', 'message' => "{$soNumber} dihapus."]);
    }

    public function pdf(SalesOrder $salesOrder): View
    {
        abort_unless($this->canSo('view'), 403, 'Anda tidak memiliki hak akses View Sales Order.');

        $salesOrder->load([
            'customer',
            'currency',
            'items.item',
            'items.unit',
            'items.bomHeader',
        ]);

        $creatorName = $this->resolvePersonName($salesOrder->created_by ?? $salesOrder->updated_by);
        $status = strtoupper(trim((string) $salesOrder->status));
        $isApproved = in_array($status, [...self::POST_APPROVAL_STATUSES, 'DELIVERED'], true)
            || ! empty($salesOrder->approved_by)
            || ! empty($salesOrder->approved_at);

        $approverName = $isApproved
            ? $this->resolvePersonName($salesOrder->approved_by)
            : null;

        return view('pages.marketing.sales-orders.pdf', compact(
            'salesOrder',
            'creatorName',
            'approverName',
            'isApproved'
        ));
    }

    public function cancel(Request $request, SalesOrder $salesOrder): RedirectResponse
    {
        abort_unless($this->canSo('cancel'), 403);

        $status = strtoupper(trim((string) $salesOrder->status));
        abort_unless(
            ! in_array($status, [
                'STOCK_CHECK',
                'RESERVED',
                'IN_PRODUCTION',
                'PARTIAL_DELIVERED',
                'DELIVERED',
                'CANCELLED',
                'CANCEL_REQUESTED',
            ], true),
            422,
            'SO dalam proses produksi/pengiriman atau sudah dibatalkan tidak bisa di-cancel langsung.'
        );

        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $reason = trim($data['reason']);
        $actorId = $this->actorId();

        if (in_array($status, ['DRAFT', 'REJECTED', 'REVISION_REQUESTED', 'REVISION_REJECTED'], true)) {
            $salesOrder->update([
                'status'           => 'CANCELLED',
                'rejection_reason' => $reason,
                'updated_by'       => $actorId,
            ]);
            $this->writeLog($salesOrder->id, 'CANCELLED', $actorId, $reason);

            return back()->with('toast', ['title' => 'SO Dibatalkan', 'message' => "{$salesOrder->so_number} dibatalkan."]);
        }

        $salesOrder->update([
            'status'           => 'CANCEL_REQUESTED',
            'rejection_reason' => $reason,
            'updated_by'       => $actorId,
        ]);
        $this->writeLog($salesOrder->id, 'CANCEL_REQUESTED', $actorId, "Pengajuan batal: {$reason}");

        $this->alerts->notifyPermissionHolders(
            permissionCodes: [
                'sales_order.approve',
                'sales_order.create.approve',
                'sales_order.all',
                'menu.sales_order.approve',
            ],
            module: 'sales_order',
            eventType: 'CANCEL_REQUESTED',
            title: "Approval Batal SO: {$salesOrder->so_number}",
            message: "PO {$salesOrder->buyer_po_no} mengajukan pembatalan: {$reason}",
            severity: 'warning',
            actionUrl: route('marketing.sales-orders.index', ['status' => 'CANCEL_REQUESTED']),
            dedupePrefix: "so:{$salesOrder->id}:cancel_req:rev{$salesOrder->revision_no}"
        );

        return back()->with('toast', [
            'title'   => 'Pengajuan Batal Dikirim',
            'message' => "{$salesOrder->so_number} menunggu approval pembatalan.",
        ]);
    }

    private function validatePayload(Request $request, ?int $ignoreId = null): array
    {
        $soNumberRule = Rule::unique('sales_orders', 'so_number')->whereNull('deleted_at');
        if ($ignoreId) {
            $soNumberRule->ignore($ignoreId);
        }

        return $request->validate([
            'so_number'           => ['nullable', 'string', 'max:40', $soNumberRule],
            'buyer_po_no'         => ['required', 'string', 'max:80'],
            'customer_id'         => ['required', 'exists:customers,id'],
            'currency_code'       => ['required', 'string', 'exists:currencies,code'],
            'exchange_rate'       => ['required', 'numeric', 'gt:0'],
            'order_date'          => ['required', 'date'],
            'delivery_date'       => ['required', 'date', 'after_or_equal:order_date'],
            'incoterms'           => ['required', Rule::in(['EXW', 'FOB', 'CIF', 'LOCO', 'DDP'])],
            'bc_doc_type'         => ['required', Rule::in(['BC_27', 'BC_30', 'BC_41', 'NON_BC'])],
            'discount_percent'    => ['required', 'numeric', 'min:0', 'max:100'],
            'tax_percent'         => ['required', 'numeric', 'min:0', 'max:100'],
            'notes'               => ['nullable', 'string', 'max:2000'],
            'items'               => ['required', 'array', 'min:1'],
            'items.*.item_id'     => ['required', 'exists:items,id'],
            'items.*.bom_header_id' => ['nullable', 'exists:bom_headers,id'],
            'items.*.unit_id'     => ['required', 'exists:units,id'],
            'items.*.qty_order'   => ['required', 'numeric', 'gt:0'],
            'items.*.unit_price'  => ['required', 'numeric', 'min:0'],
        ]);
    }

    private function computeTotals(array $validated): array
    {
        $subtotal = 0.0;
        foreach ($validated['items'] as $row) {$subtotal += (float) $row['qty_order'] * (float)$row['unit_price'];
        }
        $subtotal = round($subtotal, 2);
        $discountAmount = round($subtotal * ((float) $validated['discount_percent'] / 100), 2);$afterDiscount = max(0, $subtotal -$discountAmount);
        $taxAmount = round($afterDiscount * ((float) $validated['tax_percent'] / 100), 2);$grandTotal = round($afterDiscount +$taxAmount, 2);

        return [
            'subtotal'         => $subtotal,
            'discount_percent' => (float) $validated['discount_percent'],
            'discount_amount'  => $discountAmount,
            'tax_percent'      => (float) $validated['tax_percent'],
            'tax_amount'       => $taxAmount,
            'grand_total'      => $grandTotal,
        ];
    }

    private function syncItems(SalesOrder $so, array$rows): void
    {
        foreach (array_values($rows) as $idx =>$row) {
            $qty = (float)$row['qty_order'];
            $price = (float)$row['unit_price'];
            SalesOrderItem::create([
                'sales_order_id' => $so->id,
                'item_id'        => $row['item_id'],
                'bom_header_id'  => $row['bom_header_id'] ?? null,
                'unit_id'        => $row['unit_id'],
                'qty_order'      => $qty,
                'unit_price'     => $price,
                'line_total'     => round($qty * $price, 2),
                'sort_order'     =>$idx + 1,
            ]);
        }
    }

    private function generateSoNumber(): string
    {
        $prefix = 'SO-' . now()->format('Ym') . '-';
        $last = SalesOrder::withTrashed()->where('so_number', 'like', $prefix . '%')->orderByDesc('id')->value('so_number');$seq = $last ? ((int) substr($last, -4) + 1) : 1;

        return $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }

    private function writeLog(int $soId, string $action, ?int $actorId, ?string $note): void
    {
        if (! DB::getSchemaBuilder()->hasTable('sales_order_logs')) {
            return;
        }
        DB::table('sales_order_logs')->insert([
            'sales_order_id' => $soId,
            'action'         => $action,
            'actor_id'       => $actorId,
            'note'           => $note,
            'created_at'     => now(),
        ]);
    }

    private function notifyApprovers(SalesOrder $salesOrder): void
    {
        $this->alerts->notifyPermissionHolders(
            permissionCodes: [
                'sales_order.approve',
                'sales_order.create.approve',
                'sales_order.all',
                'menu.sales_order.approve',
            ],
            module: 'sales_order',
            eventType: 'SUBMITTED',
            title: "Approval SO: {$salesOrder->so_number}",
            message: "PO {$salesOrder->buyer_po_no} menunggu approval.",
            severity: 'warning',
            actionUrl: route('marketing.sales-orders.index', ['status' => 'PENDING_APPROVAL']),
            dedupePrefix: "so:{$salesOrder->id}:submitted:rev{$salesOrder->revision_no}"
        );
    }

    private function notifyPpicForStockCheck(SalesOrder $salesOrder, ?Employee $approver = null): void
    {
        $soCode =$salesOrder->so_number ?? ('SO-' . $salesOrder->id);$byName = $approver?->name ?? ($this->resolvePersonName($salesOrder->approved_by) ?? 'Sistem');$actionUrl = Route::has('ppic.stock-check.index')
            ? route('ppic.stock-check.index', ['so_id' => $salesOrder->id])
            : route('marketing.sales-orders.index', ['q' => $soCode]);

        $this->alerts->notifyPermissionHolders(
            permissionCodes: [
                'menu.ppic.view',
                'ppic.stock_check.view',
                'ppic.stock_check.run',
                'ppic.view',
                'ppic.all',
            ],
            module: 'ppic',
            eventType: 'STOCK_CHECK_REQUIRED',
            title: "Perlu STOCK_CHECK: {$soCode}",
            message: "SO {$soCode} telah di-approve oleh {$byName}. Mohon segera lakukan Cek Stok & Reservasi BOM (is_mrp_included = 1).",
            severity: 'warning',
            actionUrl: $actionUrl,
            dedupePrefix: "so:{$salesOrder->id}:stock_check_req"
        );

        if (Schema::hasTable('workflow_notifications')) {
            DB::table('workflow_notifications')->insert([
                'recipient_employee_id' => null,
                'department_code'       => 'PPIC',
                'role_code'             => 'PPIC_HEAD',
                'module'                => 'PPIC',
                'severity'              => 'warning',
                'title'                 => "Perlu STOCK_CHECK: {$soCode}",
                'message'               => "SO {$soCode} telah di-approve oleh {$byName}. Mohon segera lakukan Cek Stok & Reservasi BOM (is_mrp_included = 1).",
                'action_url'            => $actionUrl,
                'read_at'               => null,
                'created_at'            => now(),
                'updated_at'            => now(),
            ]);
        }
    }

    private function resolveRoleIds(object $emp): array
    {
        $ids = [];

        if (method_exists($emp, 'loadMissing')) {
            try {
                $emp->loadMissing('jobLevel.roles');
            } catch (\Throwable) {
            }
        }

        foreach (data_get($emp, 'jobLevel.roles', []) as$role) {
            $id = data_get($role, 'id');
            if ($id !== null) {
                $ids[] = (int)$id;
            }
        }

        if (method_exists($emp, 'roles')) {
            try {
                foreach ($emp->roles as$role) {
                    $id = data_get($role, 'id');
                    if ($id !== null) {
                        $ids[] = (int)$id;
                    }
                }
            } catch (\Throwable) {
            }
        }

        $directRoleId = data_get($emp, 'role_id') ?? data_get(auth()->user(), 'role_id');
        if ($directRoleId !== null) {
            $ids[] = (int)$directRoleId;
        }

        return array_values(array_unique(array_filter($ids, fn ($v) =>$v > 0)));
    }

    private function canApproveSoMenu(object $emp): bool
    {
        if ($this->isSuperAdmin($emp)) {
            return true;
        }

        if (! Schema::hasTable('role_menus')) {
            return false;
        }

        $roleIds = $this->resolveRoleIds($emp);
        if (empty($roleIds)) {
            return false;
        }

        $keys = ['sales_order', 'sales_orders', 'marketing.sales_orders', 'marketing.sales-orders'];$routes = ['marketing.sales-orders.index', 'marketing.sales-orders'];

        $query = DB::table('role_menus as rm')->whereIn('rm.role_id',$roleIds);

        if (Schema::hasColumn('role_menus', 'menu_id') && Schema::hasTable('menus')) {
            $query->leftJoin('menus as m', 'm.id', '=', 'rm.menu_id');
        }

        $query->where(function ($q) use ($keys, $routes) {$hasCondition = false;

            foreach (['menu_key', 'menu_code', 'menu_slug', 'code', 'slug'] as $col) {
                if (Schema::hasColumn('role_menus', $col)) {
                    $method =$hasCondition ? 'orWhereIn' : 'whereIn';
                    $q->{$method}("rm.{$col}", $keys);$hasCondition = true;
                }
            }

            if (Schema::hasColumn('role_menus', 'route_name')) {
                $method =$hasCondition ? 'orWhereIn' : 'whereIn';
                $q->{$method}('rm.route_name', $routes);$hasCondition = true;
            }

            if (Schema::hasColumn('role_menus', 'menu_id') && Schema::hasTable('menus')) {
                foreach (['key', 'code', 'slug', 'route_name'] as $mCol) {
                    if (Schema::hasColumn('menus', $mCol)) {
                        $method =$hasCondition ? 'orWhereIn' : 'whereIn';
                        $q->{$method}("m.{$mCol}", array_merge($keys, $routes));$hasCondition = true;
                    }
                }
            }
        });

        $rows =$query->select('rm.*')->get();

        if ($rows->isEmpty()) {
            return false;
        }

        return $rows->contains(fn ($r) => (bool) ($r->can_approve ?? false));
    }

    private function resolvePersonName(?int $rawId): ?string
    {
        if (! $rawId) {
            return null;
        }

        if (Schema::hasTable('employees')) {
            $emp = DB::table('employees')->where('id',$rawId)->first();
            if ($emp) {$name = $emp->name ?? ($emp->full_name ?? null);
                if (! empty($name)) {
                    return trim((string) $name);
                }
            }
        }

        if (Schema::hasTable('users')) {
            $user = DB::table('users')->where('id',$rawId)->first();
            if ($user) {$name = $user->name ?? ($user->full_name ?? null);
                if (! empty($name)) {
                    return trim((string) $name);
                }
            }
        }

        return null;
    }
}