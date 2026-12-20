<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\StockReservation;
use App\Services\Warehouse\MaterialIssueService;
use App\Support\PermissionGate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class MaterialIssueController extends Controller
{
    private function currentEmployee(): ?Employee
    {
        $user = auth()->user();
        if (! $user) {
            return null;
        }

        return $user instanceof Employee ? $user : ($user->employee ?? null);
    }

    private function hasPerm(string $code): bool
    {
        $emp = $this->currentEmployee();
        if (! $emp) {
            return false;
        }
        if (method_exists($emp, 'hasRole') && $emp->hasRole('SUPER_ADMIN')) {
            return true;
        }
        if (method_exists($emp, 'hasPermission') && $emp->hasPermission($code)) {
            return true;
        }

        $emp->loadMissing('jobLevel.roles.permissions');
        $codes = collect($emp->jobLevel?->roles ?? [])
            ->flatMap(fn ($r) => $r->permissions ?? collect())
            ->map(fn ($p) => strtolower((string) ($p->code ?? '')))
            ->filter();

        return $codes->contains(strtolower($code));
    }

    private function canAccess(string $action): bool
    {
        if (PermissionGate::allows('warehouse', $action)) {
            return true;
        }

        return match ($action) {
            'view'    => $this->hasPerm('menu.warehouse.view') || $this->hasPerm('warehouse.material_issue.view'),
            'issue'   => $this->hasPerm('warehouse.material_issue.issue') || $this->hasPerm('warehouse.material_issue.request_excess'),
            'approve' => $this->hasPerm('warehouse.material_issue.approve'),
            default   => false,
        };
    }

    public function index(Request $request): View
    {
        abort_unless($this->canAccess('view'), 403, 'Anda tidak memiliki hak akses Material Issue Gudang.');

        $woStatus = strtoupper((string) $request->input('wo_status', 'ACTIVE'));
        $bcFilter = strtoupper(trim((string) $request->input('bc', '')));
        $tab = (string) $request->input('tab', 'reservations'); // reservations | approvals
        $search = trim((string) $request->input('q', ''));
        $selectedWoId = (int) $request->input('wo_id', 0);

        $workOrders = DB::table('work_orders as wo')
            ->leftJoin('sales_orders as so', 'so.id', '=', 'wo.sales_order_id')
            ->leftJoin('items as it', 'it.id', '=', 'wo.item_id')
            ->leftJoin('work_centers as wc', 'wc.id', '=', 'wo.work_center_id')
            ->select([
                'wo.*',
                'so.so_number',
                'it.sku as item_sku',
                'it.name as item_name',
                'wc.code as line_code',
            ])
            ->when($woStatus === 'ACTIVE', fn ($q) => $q->whereIn('wo.status', ['SCHEDULED', 'IN_PROGRESS']))
            ->when(in_array($woStatus, ['SCHEDULED', 'IN_PROGRESS', 'COMPLETED'], true), fn ($q) => $q->where('wo.status', $woStatus))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('wo.wo_number', 'like', "%{$search}%")
                        ->orWhere('so.so_number', 'like', "%{$search}%")
                        ->orWhere('it.sku', 'like', "%{$search}%");
                });
            })
            ->orderByRaw("CASE WHEN wo.status = 'SCHEDULED' THEN 0 WHEN wo.status = 'IN_PROGRESS' THEN 1 ELSE 2 END")
            ->orderByDesc('wo.id')
            ->paginate(12)
            ->withQueryString();

        $selectedWo = $selectedWoId > 0
            ? collect($workOrders->items())->firstWhere('id', $selectedWoId) ?? DB::table('work_orders')->where('id', $selectedWoId)->first()
            : collect($workOrders->items())->first();

        $reservations = collect();
        $movements = collect();
        $approvalRequests = collect();

        if ($selectedWo && Schema::hasTable('stock_reservations')) {
            $reservations = StockReservation::query()
                ->with(['warehouseStock.warehouse', 'warehouseStock.item'])
                ->where('sales_order_id', $selectedWo->sales_order_id)
                ->when($bcFilter !== '' && $bcFilter !== 'ALL', function ($q) use ($bcFilter) {
                    $q->whereHas('warehouseStock', fn ($sq) => $sq->whereRaw('UPPER(bc_doc_type) = ?', [$bcFilter]));
                })
                ->orderByRaw("CASE WHEN status = 'RESERVED' THEN 0 ELSE 1 END")
                ->orderByDesc('id')
                ->get();
        }

        if ($selectedWo && Schema::hasTable('warehouse_stock_movements')) {
            $movements = DB::table('warehouse_stock_movements as m')
                ->leftJoin('items as it', 'it.id', '=', 'm.item_id')
                ->leftJoin('employees as e', 'e.id', '=', 'm.created_by_employee_id')
                ->where('m.movement_type', 'ISSUE_WO')
                ->where('m.reference_code', $selectedWo->wo_number)
                ->select(['m.*', 'it.sku', 'it.name as item_name', 'e.name as actor_name'])
                ->orderByDesc('m.id')
                ->limit(30)
                ->get();
        }

        if (Schema::hasTable('warehouse_issue_requests')) {
            $approvalRequests = DB::table('warehouse_issue_requests as r')
                ->join('work_orders as wo', 'wo.id', '=', 'r.work_order_id')
                ->leftJoin('employees as req_emp', 'req_emp.id', '=', 'r.requested_by_employee_id')
                ->leftJoin('employees as app_emp', 'app_emp.id', '=', 'r.approved_by_employee_id')
                ->when($selectedWo, fn ($q) => $q->where('r.work_order_id', $selectedWo->id))
                ->select([
                    'r.*',
                    'wo.wo_number',
                    'req_emp.name as requester_name',
                    'app_emp.name as approver_name',
                ])
                ->orderByRaw("CASE WHEN r.status = 'PENDING' THEN 0 ELSE 1 END")
                ->orderByDesc('r.id')
                ->limit(30)
                ->get();
        }

        $bcTypes = Schema::hasTable('warehouse_stocks')
            ? DB::table('warehouse_stocks')
                ->whereNotNull('bc_doc_type')
                ->where('bc_doc_type', '!=', '')
                ->distinct()
                ->orderBy('bc_doc_type')
                ->pluck('bc_doc_type')
                ->map(fn ($b) => strtoupper((string) $b))
                ->unique()
                ->values()
            : collect();

        $stats = [
            'ready_wo'           => DB::table('work_orders')->where('status', 'SCHEDULED')->count(),
            'pending_approvals'  => Schema::hasTable('warehouse_issue_requests') ? DB::table('warehouse_issue_requests')->where('status', 'PENDING')->count() : 0,
            'reserved_lines'     => Schema::hasTable('stock_reservations') ? StockReservation::where('status', 'RESERVED')->count() : 0,
            'consumed_lines'     => Schema::hasTable('stock_reservations') ? StockReservation::where('status', 'CONSUMED')->count() : 0,
        ];

        $canIssue = $this->canAccess('issue');
        $canApprove = $this->canAccess('approve');

        return view('pages.warehouse.material-issue.index', compact(
            'workOrders',
            'selectedWo',
            'reservations',
            'movements',
            'approvalRequests',
            'bcTypes',
            'stats',
            'woStatus',
            'bcFilter',
            'tab',
            'search',
            'canIssue',
            'canApprove'
        ));
    }

    public function printPdf(Request $request, int $workOrderId): View
    {
        abort_unless($this->canAccess('view'), 403, 'Anda tidak memiliki hak mencetak Bukti Material Issue.');

        $workOrder = DB::table('work_orders as wo')
            ->leftJoin('sales_orders as so', 'so.id', '=', 'wo.sales_order_id')
            ->leftJoin('items as it', 'it.id', '=', 'wo.item_id')
            ->leftJoin('work_centers as wc', 'wc.id', '=', 'wo.work_center_id')
            ->where('wo.id', $workOrderId)
            ->select([
                'wo.*',
                'so.so_number',
                'it.sku as item_sku',
                'it.name as item_name',
                'wc.code as line_code',
                'wc.name as line_name',
            ])
            ->first();

        abort_unless((bool) $workOrder, 404, 'Work Order tidak ditemukan.');

        $bcFilter = strtoupper(trim((string) $request->input('bc', '')));

        $reservations = Schema::hasTable('stock_reservations')
            ? StockReservation::query()
                ->with(['warehouseStock.warehouse', 'warehouseStock.item'])
                ->where('sales_order_id', $workOrder->sales_order_id)
                ->when($bcFilter !== '' && $bcFilter !== 'ALL', function ($q) use ($bcFilter) {
                    $q->whereHas('warehouseStock', fn ($sq) => $sq->whereRaw('UPPER(bc_doc_type) = ?', [$bcFilter]));
                })
                ->orderByRaw("CASE WHEN status = 'RESERVED' THEN 0 ELSE 1 END")
                ->orderByDesc('id')
                ->get()
            : collect();

        $movements = Schema::hasTable('warehouse_stock_movements')
            ? DB::table('warehouse_stock_movements as m')
                ->leftJoin('items as it', 'it.id', '=', 'm.item_id')
                ->leftJoin('warehouse_stocks as ws', 'ws.id', '=', 'm.warehouse_stock_id')
                ->leftJoin('employees as e', 'e.id', '=', 'm.created_by_employee_id')
                ->where('m.movement_type', 'ISSUE_WO')
                ->where('m.reference_code', $workOrder->wo_number)
                ->when($bcFilter !== '' && $bcFilter !== 'ALL', fn ($q) => $q->whereRaw('UPPER(ws.bc_doc_type) = ?', [$bcFilter]))
                ->select([
                    'm.*',
                    'it.sku as item_sku',
                    'it.name as item_name',
                    'ws.bc_doc_type',
                    'e.name as actor_name',
                ])
                ->orderByDesc('m.id')
                ->limit(100)
                ->get()
            : collect();

        $issueRequests = Schema::hasTable('warehouse_issue_requests')
            ? DB::table('warehouse_issue_requests as r')
                ->leftJoin('employees as app_emp', 'app_emp.id', '=', 'r.approved_by_employee_id')
                ->where('r.work_order_id', $workOrder->id)
                ->select(['r.*', 'app_emp.name as approver_name'])
                ->orderByDesc('r.id')
                ->limit(50)
                ->get()
            : collect();

        $actor = $this->currentEmployee();
        $printedByName = $actor?->name ?? auth()->user()?->name ?? '-';
        $warehouseIssuerName = $movements->first()?->actor_name ?? $printedByName;
        $warehouseManagerName = $issueRequests->firstWhere('approver_name', '!=', null)?->approver_name ?? null;

        return view('pages.warehouse.material-issue.pdf', [
            'workOrder'              => $workOrder,
            'reservations'           => $reservations,
            'movements'              => $movements,
            'issueRequests'          => $issueRequests,
            'printedByName'          => $printedByName,
            'warehouseIssuerName'    => $warehouseIssuerName,
            'productionReceiverName' => null,
            'warehouseManagerName'   => $warehouseManagerName,
        ]);
    }

    public function store(Request $request, int $workOrderId, MaterialIssueService $service): RedirectResponse
    {
        abort_unless($this->canAccess('issue'), 403, 'Anda tidak memiliki hak eksekusi Material Issue.');

        $data = $request->validate([
            'reservation_id' => ['required', 'integer', 'exists:stock_reservations,id'],
            'issue_qty'      => ['required', 'numeric', 'gt:0'],
            'reason'         => ['nullable', 'string', 'max:500'],
        ]);

        $res = StockReservation::findOrFail((int) $data['reservation_id']);
        $isExcess = (float) $data['issue_qty'] > (float) $res->qty_reserved + 0.00001;

        if ($isExcess && blank($data['reason'] ?? null)) {
            return back()->withErrors(['reason' => 'Wajib mengisi alasan jika qty melebihi sisa reservasi (over-issue).'])->withInput();
        }

        $result = $service->issueOrRequest(
            workOrderId: $workOrderId,
            reservationId: (int) $data['reservation_id'],
            issueQty: (float) $data['issue_qty'],
            reason: (string) ($data['reason'] ?? ''),
            actor: $this->currentEmployee()
        );

        if ($result['mode'] === 'PENDING_APPROVAL') {
            return redirect()
                ->route('warehouse.material-issue.index', ['wo_id' => $workOrderId, 'tab' => 'approvals'])
                ->with('toast', [
                    'title'    => 'Menunggu Approval Manager Gudang',
                    'message'  => "Pengajuan {$result['request_no']} dikirim ke Manager Gudang.",
                    'severity' => 'warning',
                ]);
        }

        return redirect()
            ->route('warehouse.material-issue.index', ['wo_id' => $workOrderId])
            ->with('toast', [
                'title'    => 'Material Issue Tercatat',
                'message'  => 'Mutasi ISSUE_WO disimpan & reservasi diperbarui.',
                'severity' => 'success',
            ]);
    }

    public function approve(Request $request, int $requestId, MaterialIssueService $service): RedirectResponse
    {
        abort_unless($this->canAccess('approve'), 403, 'Hanya Manager Gudang yang dapat menyetujui over-issue.');

        $data = $request->validate([
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $service->approveRequest($requestId, $data['notes'] ?? null, $this->currentEmployee());

        return back()->with('toast', [
            'title'    => 'Over-Issue Disetujui',
            'message'  => 'Mutasi ISSUE_WO telah dieksekusi.',
            'severity' => 'success',
        ]);
    }

    public function reject(Request $request, int $requestId, MaterialIssueService $service): RedirectResponse
    {
        abort_unless($this->canAccess('approve'), 403, 'Hanya Manager Gudang yang dapat menolak over-issue.');

        $data = $request->validate([
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $service->rejectRequest($requestId, $data['notes'] ?? null, $this->currentEmployee());

        return back()->with('toast', [
            'title'    => 'Over-Issue Ditolak',
            'message'  => 'Status pengajuan diperbarui menjadi REJECTED.',
            'severity' => 'info',
        ]);
    }
}