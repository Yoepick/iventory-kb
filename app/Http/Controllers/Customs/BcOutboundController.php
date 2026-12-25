<?php

namespace App\Http\Controllers\Customs;

use App\Http\Controllers\Controller;
use App\Models\BcOutboundDocument;
use App\Models\DeliveryOrder;
use App\Services\Customs\BcOutboundNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class BcOutboundController extends Controller
{
    public function __construct(
        private readonly BcOutboundNotificationService $notifier
    ) {}

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $status = strtoupper(trim((string) $request->query('status', '')));

        $eligibleDeliveries = DeliveryOrder::query()
            ->with($this->deliveryEagerLoads())
            ->whereIn('status', ['DRAFT', 'SHIPPED'])
            ->when(
                method_exists(DeliveryOrder::class, 'bcOutboundDocuments'),
                fn ($q) => $q->whereDoesntHave(
                    'bcOutboundDocuments',
                    fn ($sub) => $sub->whereIn('status', ['DRAFT', 'SUBMITTED', 'APPROVED', 'RELEASED'])
                )
            )
            ->latest('id')
            ->limit(50)
            ->get();

        $documentsQuery = BcOutboundDocument::query()
            ->with(['deliveryOrder', 'salesOrder', 'customer', 'warehouse', 'items'])
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('bc_number', 'like', "%{$search}%")
                        ->orWhere('bc_doc_number', 'like', "%{$search}%")
                        ->orWhere('vehicle_no', 'like', "%{$search}%")
                        ->orWhere('container_no', 'like', "%{$search}%");
                });
            })
            ->latest('id');

        $documents = $documentsQuery->paginate(15)->withQueryString();

        $summary = [
            'pending_approval' => BcOutboundDocument::whereIn('status', ['DRAFT', 'SUBMITTED'])->count(),
            'ready_release'    => BcOutboundDocument::where('status', 'APPROVED')->count(),
            'released_today'   => BcOutboundDocument::where('status', 'RELEASED')->whereDate('released_at', today())->count(),
            'total_qty_month'  => (float) BcOutboundDocument::where('status', 'RELEASED')
                ->whereMonth('released_at', now()->month)
                ->whereYear('released_at', now()->year)
                ->sum('total_qty'),
        ];

        $actor = auth()->user()?->employee ?? auth()->user();

        return view('pages.customs.outbound.index', [
            'documents'          => $documents,
            'eligibleDeliveries' => $eligibleDeliveries,
            'summary'            => $summary,
            'search'             => $search,
            'status'             => $status,
            'canCreate'          => $this->canAction($actor, ['bc_outbound.create', 'menu.bc_outbound.view']),
            'canApprove'         => $this->canAction($actor, ['bc_outbound.approve']),
            'canRelease'         => $this->canAction($actor, ['bc_outbound.release']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'delivery_order_id' => ['required', 'integer', 'exists:delivery_orders,id'],
            'bc_doc_type'       => ['required', 'string', 'max:24'],
            'bc_doc_number'     => ['nullable', 'string', 'max:64'],
            'bc_doc_date'       => ['nullable', 'date'],
            'registration_no'   => ['nullable', 'string', 'max:64'],
            'registration_date' => ['nullable', 'date'],
            'destination_type'  => ['required', 'in:EXPORT,KB_TO_KB,DOMESTIC'],
            'destination_name'  => ['nullable', 'string', 'max:255'],
            'container_no'      => ['nullable', 'string', 'max:64'],
            'seal_no'           => ['nullable', 'string', 'max:64'],
            'currency_code'     => ['nullable', 'string', 'max:8'],
            'notes'             => ['nullable', 'string'],
            'submit_now'        => ['nullable', 'boolean'],
        ]);

        $actorId = auth()->id();

        $doc = DB::transaction(function () use ($data, $actorId) {
            $do = DeliveryOrder::query()
                ->with($this->deliveryEagerLoads())
                ->findOrFail($data['delivery_order_id']);

            $status = ! empty($data['submit_now']) ? 'SUBMITTED' : 'DRAFT';

            $doc = BcOutboundDocument::create([
                'bc_number'         => 'BCO-' . now()->format('Ymd') . '-' . str_pad((string) random_int(1, 9999), 4, '0', STR_PAD_LEFT),
                'bc_doc_type'       => strtoupper($data['bc_doc_type']),
                'bc_doc_number'     => $data['bc_doc_number'] ?? $do->bc_doc_number,
                'bc_doc_date'       => $data['bc_doc_date'] ?? $do->bc_doc_date,
                'registration_no'   => $data['registration_no'] ?? null,
                'registration_date' => $data['registration_date'] ?? null,
                'delivery_order_id' => $do->id,
                'packing_list_id'   => $do->packing_list_id,
                'sales_order_id'    => $do->sales_order_id,
                'customer_id'       => $do->customer_id,
                'warehouse_id'      => $do->warehouse_id,
                'destination_type'  => $data['destination_type'],
                'destination_name'  => $data['destination_name'] ?? ($do->salesOrder?->customer?->name ?? $do->destination),
                'vehicle_no'        => $do->vehicle_no,
                'container_no'      => $data['container_no'] ?? null,
                'seal_no'           => $data['seal_no'] ?? null,
                'total_cartons'     => (int) ($do->total_cartons ?? 0),
                'total_qty'         => (float) ($do->total_qty ?? 0),
                'currency_code'     => strtoupper($data['currency_code'] ?? 'USD'),
                'status'            => $status,
                'notes'             => $data['notes'] ?? null,
                'created_by'        => $actorId,
            ]);

            $rows = $this->extractPackingRows($do);
            $totalValue = 0.0;
            $totalQty = 0.0;
            $totalCartons = 0;

            foreach ($rows as $row) {
                $item = $row->item ?? null;
                $qty = (float) ($row->qty ?? 0);
                $price = (float) ($row->unit_price ?? $item?->unit_price ?? 0);
                $amount = round($qty * $price, 2);
                $cartonCount = (int) ($row->carton_count ?? 1);

                $totalValue += $amount;
                $totalQty += $qty;
                $totalCartons += $cartonCount;

                $doc->items()->create([
                    'item_id'      => $row->item_id ?? $item?->id,
                    'sku'          => (string) ($item?->sku ?? $row->sku ?? 'SKU'),
                    'item_name'    => (string) ($item?->name ?? $row->item_name ?? 'Item'),
                    'hs_code'      => $item?->hs_code ?? null,
                    'uom'          => (string) ($item?->uom ?? $row->uom ?? 'PCS'),
                    'carton_count' => $cartonCount,
                    'qty'          => $qty,
                    'net_weight'   => (float) ($row->net_weight ?? 0),
                    'gross_weight' => (float) ($row->gross_weight ?? 0),
                    'unit_price'   => $price,
                    'amount'       => $amount,
                ]);
            }

            $doc->update([
                'total_value'   => round($totalValue, 2),
                'total_qty'     => (float) ($do->total_qty ?? 0) > 0 ? (float) $do->total_qty : $totalQty,
                'total_cartons' => (int) ($do->total_cartons ?? 0) > 0 ? (int) $do->total_cartons : $totalCartons,
            ]);

            return $doc;
        });

        if ($doc->status === 'SUBMITTED') {
            $this->notifier->notify($doc, 'SUBMITTED', $actorId);
        }

        return redirect()
            ->route('customs.outbound.index', ['highlight' => $doc->id])
            ->with('toast', [
                'title'    => 'BC Keluar Tersimpan',
                'message'  => "Dokumen {$doc->bc_number} ({$doc->status}) berhasil dibuat.",
                'severity' => 'success',
            ]);
    }

    public function approve(BcOutboundDocument $bcOutbound): RedirectResponse
    {
        if (! in_array($bcOutbound->status, ['DRAFT', 'SUBMITTED'], true)) {
            return back()->with('toast', [
                'title'    => 'Status Tidak Valid',
                'message'  => 'Hanya DRAFT/SUBMITTED yang bisa di-approve.',
                'severity' => 'warning',
            ]);
        }

        $actorId = auth()->id();
        $bcOutbound->update([
            'status'      => 'APPROVED',
            'approved_by' => $actorId,
            'approved_at' => now(),
        ]);

        $this->notifier->notify($bcOutbound, 'APPROVED', $actorId);

        return back()->with('toast', [
            'title'    => 'Approved',
            'message'  => "{$bcOutbound->bc_number} disetujui.",
            'severity' => 'success',
        ]);
    }

    public function release(BcOutboundDocument $bcOutbound): RedirectResponse
    {
        if ($bcOutbound->status !== 'APPROVED') {
            return back()->with('toast', [
                'title'    => 'Belum Approved',
                'message'  => 'Dokumen harus APPROVED sebelum Gate Out.',
                'severity' => 'warning',
            ]);
        }

        $actorId = auth()->id();
        $bcOutbound->update([
            'status'      => 'RELEASED',
            'released_by' => $actorId,
            'released_at' => now(),
        ]);

        $this->notifier->notify($bcOutbound, 'RELEASED', $actorId);

        return back()->with('toast', [
            'title'    => 'Gate Out Berhasil',
            'message'  => "{$bcOutbound->bc_number} telah RELEASED.",
            'severity' => 'success',
        ]);
    }

    public function pdf(BcOutboundDocument $bcOutbound): View
    {
        $bcOutbound->load(['items', 'deliveryOrder', 'salesOrder.customer', 'warehouse']);

        return view('pages.customs.outbound.pdf', [
            'doc' => $bcOutbound,
        ]);
    }

    public function feed(): JsonResponse
    {
        $pendingCount = Schema::hasTable('bc_outbound_documents')
            ? BcOutboundDocument::whereIn('status', ['DRAFT', 'SUBMITTED', 'APPROVED'])->count()
            : 0;

        return response()->json([
            'pending_bc_outbound_count' => $pendingCount,
            'queue_count'                 => $pendingCount,
        ]);
    }

    private function deliveryEagerLoads(): array
    {
        $loads = ['salesOrder.customer', 'warehouse'];

        if (class_exists(\App\Models\PackingList::class)) {
            if (method_exists(\App\Models\PackingList::class, 'cartons')) {
                $loads[] = 'packingList.cartons.items.item';
            } elseif (method_exists(\App\Models\PackingList::class, 'items')) {
                $loads[] = 'packingList.items.item';
            } else {
                $loads[] = 'packingList';
            }
        }

        return $loads;
    }

    private function extractPackingRows(DeliveryOrder $do): Collection
    {
        $pl = $do->packingList;
        if (! $pl) {
            return collect();
        }

        if (method_exists($pl, 'cartons')) {
            $cartonItems = collect($pl->cartons ?? [])
                ->flatMap(fn ($carton) => collect($carton->items ?? []));
            if ($cartonItems->isNotEmpty()) {
                return $cartonItems;
            }
        }

        if (method_exists($pl, 'items')) {
            return collect($pl->items ?? []);
        }

        return collect();
    }

    private function canAction($actor, array $codes): bool
    {
        if (! $actor) {
            return false;
        }
        if (method_exists($actor, 'hasRole') && $actor->hasRole('SUPER_ADMIN')) {
            return true;
        }
        if (method_exists($actor, 'hasPermission')) {
            foreach ($codes as $code) {
                if ($actor->hasPermission($code)) {
                    return true;
                }
            }
        }

        return false;
    }
}