<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Currency;
use App\Models\Employee;
use App\Models\Supplier;
use App\Support\PermissionGate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SupplierController extends Controller
{
    private function canSupplier(string $action): bool
    {
        if (
            PermissionGate::allows('supplier', $action)
            || PermissionGate::allows('suppliers', $action)
        ) {
            return true;
        }

        $user = auth()->user();
        $emp = $user instanceof Employee ? $user : ($user?->employee ?? $user);
        if (! $emp) {
            return false;
        }

        if (method_exists($emp, 'hasRole') && $emp->hasRole('SUPER_ADMIN')) {
            return true;
        }

        $codes = match ($action) {
            'view'   => ['menu.suppliers.view', 'suppliers.view', 'supplier.view', 'suppliers.all', 'supplier.all', 'menu.master.view'],
            'create' => ['suppliers.create', 'supplier.create', 'suppliers.all', 'supplier.all'],
            'update' => ['suppliers.update', 'supplier.update', 'suppliers.all', 'supplier.all'],
            'delete' => ['suppliers.delete', 'supplier.delete', 'suppliers.all', 'supplier.all'],
            'export' => ['suppliers.export', 'supplier.export', 'suppliers.view', 'suppliers.all', 'supplier.all'],
            'bulk'   => ['suppliers.bulk', 'supplier.bulk', 'suppliers.update', 'suppliers.all', 'supplier.all'],
            default  => ["suppliers.{$action}", "supplier.{$action}", 'suppliers.all', 'supplier.all'],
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
            ->flatMap(fn ($role) => $role->permissions ?? collect())
            ->map(fn ($perm) => strtolower((string) ($perm->code ?? '')))
            ->filter();

        return $roleCodes->intersect(array_map('strtolower', $codes))->isNotEmpty();
    }

    private function actorId(): ?int
    {
        $user = auth()->user();
        if (! $user) {
            return null;
        }

        if ($user instanceof Employee) {
            return (int) $user->id;
        }

        return $user->employee?->id ? (int) $user->employee->id : (int) $user->id;
    }

    public function index(Request $request): View
    {
        abort_unless($this->canSupplier('view'), 403, 'Anda tidak memiliki hak akses View Supplier.');

        $search = trim((string) $request->input('q', ''));
        $type = strtoupper((string) $request->input('type', 'ALL'));
        if (! in_array($type, ['ALL', 'DOMESTIC', 'IMPORT', 'BONDED_ZONE', 'SUBCON'], true)) {
            $type = 'ALL';
        }

        $status = strtoupper((string) $request->input('status', 'ALL'));
        if (! in_array($status, ['ALL', 'ACTIVE', 'INACTIVE', 'BONDED'], true)) {
            $status = 'ALL';
        }

        $perPage = (int) $request->input('per_page', 20);
        if (! in_array($perPage, [10, 20, 50, 100], true)) {
            $perPage = 20;
        }

        $suppliers = Supplier::query()
            ->with('currency')
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('code', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%")
                        ->orWhere('contact_person', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('city', 'like', "%{$search}%")
                        ->orWhere('tax_id', 'like', "%{$search}%");
                });
            })
            ->when($type !== 'ALL', fn ($q) => $q->where('supplier_type', $type))
            ->when($status === 'ACTIVE', fn ($q) => $q->where('is_active', true))
            ->when($status === 'INACTIVE', fn ($q) => $q->where('is_active', false))
            ->when($status === 'BONDED', fn ($q) => $q->where('is_bonded_zone', true))
            ->orderByDesc('is_active')
            ->orderBy('code')
            ->paginate($perPage)
            ->withQueryString();

        $currencies = Currency::where('is_active', true)
            ->orderByDesc('is_base')
            ->orderBy('code')
            ->get(['code', 'name', 'symbol', 'is_base']);

        $stats = [
            'total' => Supplier::count(),
            'active' => Supplier::where('is_active', true)->count(),
            'bonded' => Supplier::where('is_bonded_zone', true)->count(),
            'avg_lead_time' => round((float) (Supplier::where('is_active', true)->avg('lead_time_days') ?? 0), 1),
        ];

        $abilities = [
            'view'   => true,
            'create' => $this->canSupplier('create'),
            'update' => $this->canSupplier('update'),
            'delete' => $this->canSupplier('delete'),
            'export' => $this->canSupplier('export'),
            'bulk'   => $this->canSupplier('bulk'),
        ];

        return view('pages.master.suppliers.index', compact(
            'suppliers',
            'currencies',
            'stats',
            'abilities',
            'search',
            'type',
            'status',
            'perPage'
        ));
    }

    public function show(Supplier $supplier): JsonResponse
    {
        abort_unless($this->canSupplier('view'), 403, 'Anda tidak memiliki hak akses View Supplier.');

        $supplier->load('currency');

        return response()->json([
            'supplier' => $supplier,
            'type_label' => $supplier->typeLabel(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->canSupplier('create'), 403, 'Anda tidak memiliki hak akses Create Supplier.');

        $this->normalizeInputs($request);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:40', 'alpha_dash', Rule::unique('suppliers', 'code')->whereNull('deleted_at')],
            'name' => ['required', 'string', 'max:160'],
            'supplier_type' => ['required', Rule::in(['DOMESTIC', 'IMPORT', 'BONDED_ZONE', 'SUBCON'])],
            'tax_id' => ['nullable', 'string', 'max:40'],
            'nib_license' => ['nullable', 'string', 'max:60'],
            'bc_registration_no' => ['nullable', 'string', 'max:60'],
            'contact_person' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:150'],
            'country' => ['required', 'string', 'max:80'],
            'city' => ['nullable', 'string', 'max:100'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:2000'],
            'pickup_address' => ['nullable', 'string', 'max:2000'],
            'currency_code' => ['required', 'string', 'exists:currencies,code'],
            'payment_terms_days' => ['required', 'integer', 'min:0', 'max:365'],
            'lead_time_days' => ['required', 'integer', 'min:0', 'max:365'],
            'credit_limit' => ['required', 'numeric', 'min:0'],
            'bank_name' => ['nullable', 'string', 'max:80'],
            'bank_account_no' => ['nullable', 'string', 'max:60'],
            'bank_account_name' => ['nullable', 'string', 'max:120'],
            'is_bonded_zone' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $actorId = $this->actorId();

        DB::transaction(function () use ($request, $validated, $actorId) {
            $isBonded = $request->boolean('is_bonded_zone', false) || $validated['supplier_type'] === 'BONDED_ZONE';

            $supplier = Supplier::create([
                ...$validated,
                'pickup_address' => $validated['pickup_address'] ?: ($validated['address'] ?? null),
                'is_bonded_zone' => $isBonded,
                'is_active' => $request->boolean('is_active', true),
                'created_by' => $actorId,
                'updated_by' => $actorId,
            ]);

            $this->writeSupplierLogs([$supplier->id], 'CREATED', $actorId, "Tambah supplier {$supplier->code}");
        });

        return redirect()
            ->route('master.suppliers.index')
            ->with('toast', [
                'title' => 'Supplier Tersimpan',
                'message' => "Supplier {$validated['code']} berhasil ditambahkan.",
            ]);
    }

    public function update(Request $request, Supplier $supplier): RedirectResponse
    {
        abort_unless($this->canSupplier('update'), 403, 'Anda tidak memiliki hak akses Update Supplier.');

        $this->normalizeInputs($request);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:40', 'alpha_dash', Rule::unique('suppliers', 'code')->ignore($supplier->id)->whereNull('deleted_at')],
            'name' => ['required', 'string', 'max:160'],
            'supplier_type' => ['required', Rule::in(['DOMESTIC', 'IMPORT', 'BONDED_ZONE', 'SUBCON'])],
            'tax_id' => ['nullable', 'string', 'max:40'],
            'nib_license' => ['nullable', 'string', 'max:60'],
            'bc_registration_no' => ['nullable', 'string', 'max:60'],
            'contact_person' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:150'],
            'country' => ['required', 'string', 'max:80'],
            'city' => ['nullable', 'string', 'max:100'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:2000'],
            'pickup_address' => ['nullable', 'string', 'max:2000'],
            'currency_code' => ['required', 'string', 'exists:currencies,code'],
            'payment_terms_days' => ['required', 'integer', 'min:0', 'max:365'],
            'lead_time_days' => ['required', 'integer', 'min:0', 'max:365'],
            'credit_limit' => ['required', 'numeric', 'min:0'],
            'bank_name' => ['nullable', 'string', 'max:80'],
            'bank_account_no' => ['nullable', 'string', 'max:60'],
            'bank_account_name' => ['nullable', 'string', 'max:120'],
            'is_bonded_zone' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $actorId = $this->actorId();

        DB::transaction(function () use ($request, $supplier, $validated, $actorId) {
            $isBonded = $request->boolean('is_bonded_zone', false) || $validated['supplier_type'] === 'BONDED_ZONE';

            $supplier->update([
                ...$validated,
                'pickup_address' => $validated['pickup_address'] ?: ($validated['address'] ?? null),
                'is_bonded_zone' => $isBonded,
                'is_active' => $request->boolean('is_active', false),
                'updated_by' => $actorId,
            ]);

            $this->writeSupplierLogs([$supplier->id], 'UPDATED', $actorId, "Update supplier {$supplier->code}");
        });

        return redirect()
            ->route('master.suppliers.index')
            ->with('toast', [
                'title' => 'Supplier Diperbarui',
                'message' => "Data supplier {$supplier->code} berhasil diperbarui.",
            ]);
    }

    public function toggleStatus(Supplier $supplier): RedirectResponse
    {
        abort_unless($this->canSupplier('update'), 403, 'Anda tidak memiliki hak akses Update Supplier.');

        $nextState = ! (bool) $supplier->is_active;
        $actorId = $this->actorId();

        $supplier->update([
            'is_active' => $nextState,
            'updated_by' => $actorId,
        ]);

        $this->writeSupplierLogs(
            [$supplier->id],
            'TOGGLED',
            $actorId,
            'Status ' . ($nextState ? 'Aktif' : 'Nonaktif')
        );

        return back()->with('toast', [
            'title' => 'Status Diperbarui',
            'message' => "Supplier {$supplier->code} kini " . ($nextState ? 'Aktif' : 'Nonaktif') . '.',
        ]);
    }

    public function cloneSupplier(Supplier $supplier): RedirectResponse
    {
        abort_unless($this->canSupplier('create'), 403, 'Anda tidak memiliki hak akses Create Supplier.');

        $actorId = $this->actorId();
        $baseCode = substr($supplier->code, 0, 28);
        $newCode = $baseCode . '-COPY';
        $counter = 1;
        while (Supplier::withTrashed()->where('code', $newCode)->exists()) {
            $counter++;
            $newCode = $baseCode . '-C' . $counter;
        }

        $copy = DB::transaction(function () use ($supplier, $newCode, $actorId) {
            $cloned = $supplier->replicate(['id', 'deleted_at']);
            $cloned->code = $newCode;
            $cloned->name = $supplier->name . ' (Copy)';
            $cloned->is_active = false;
            $cloned->created_by = $actorId;
            $cloned->updated_by = $actorId;
            $cloned->save();

            $this->writeSupplierLogs([$cloned->id], 'CLONED', $actorId, "Duplikat dari {$supplier->code}");
            return $cloned;
        });

        return back()->with('toast', [
            'title' => 'Supplier Diduplikasi',
            'message' => "Draft baru {$copy->code} dibuat (status Nonaktif).",
        ]);
    }

    public function bulkAction(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['activate', 'deactivate', 'delete'])],
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:suppliers,id'],
        ]);

        $requiredPerm = $data['action'] === 'delete' ? 'delete' : 'update';
        abort_unless($this->canSupplier($requiredPerm) || $this->canSupplier('bulk'), 403);

        $actorId = $this->actorId();
        $ids = array_values(array_unique(array_map('intval', $data['ids'])));

        DB::transaction(function () use ($data, $ids, $actorId) {
            if ($data['action'] === 'activate') {
                Supplier::whereIn('id', $ids)->update(['is_active' => true, 'updated_by' => $actorId]);
                $this->writeSupplierLogs($ids, 'TOGGLED', $actorId, 'Bulk aktifkan supplier');
            } elseif ($data['action'] === 'deactivate') {
                Supplier::whereIn('id', $ids)->update(['is_active' => false, 'updated_by' => $actorId]);
                $this->writeSupplierLogs($ids, 'TOGGLED', $actorId, 'Bulk nonaktifkan supplier');
            } else {
                $this->writeSupplierLogs($ids, 'DELETED', $actorId, 'Bulk hapus supplier');
                Supplier::whereIn('id', $ids)->delete();
            }
        });

        return back()->with('toast', [
            'title' => 'Aksi Massal Selesai',
            'message' => count($ids) . ' data supplier diproses.',
        ]);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        abort_unless($this->canSupplier('export') || $this->canSupplier('view'), 403);

        $search = trim((string) $request->input('q', ''));
        $type = strtoupper((string) $request->input('type', 'ALL'));
        $status = strtoupper((string) $request->input('status', 'ALL'));

        $rows = Supplier::query()
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('code', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%")
                        ->orWhere('city', 'like', "%{$search}%");
                });
            })
            ->when(in_array($type, ['DOMESTIC', 'IMPORT', 'BONDED_ZONE', 'SUBCON'], true), fn ($q) => $q->where('supplier_type', $type))
            ->when($status === 'ACTIVE', fn ($q) => $q->where('is_active', true))
            ->when($status === 'INACTIVE', fn ($q) => $q->where('is_active', false))
            ->when($status === 'BONDED', fn ($q) => $q->where('is_bonded_zone', true))
            ->orderBy('code')
            ->get();

        $filename = 'suppliers-' . now()->format('Ymd-His') . '.csv';

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
            fputcsv($out, [
                'Kode', 'Nama', 'Tipe', 'Bonded Zone', 'NPWP', 'NIB/KB', 'No. BC',
                'PIC', 'Telepon', 'Email', 'Negara', 'Kota', 'Currency',
                'TOP (Hari)', 'Lead Time (Hari)', 'Credit Limit', 'Bank', 'No. Rekening', 'Status',
            ]);

            foreach ($rows as $s) {
                fputcsv($out, [
                    $s->code,
                    $s->name,
                    $s->supplier_type,
                    $s->is_bonded_zone ? 'YA' : 'TIDAK',
                    $s->tax_id,
                    $s->nib_license,
                    $s->bc_registration_no,
                    $s->contact_person,
                    $s->phone,
                    $s->email,
                    $s->country,
                    $s->city,
                    $s->currency_code,
                    $s->payment_terms_days,
                    $s->lead_time_days,
                    $s->credit_limit,
                    $s->bank_name,
                    $s->bank_account_no,
                    $s->is_active ? 'AKTIF' : 'NONAKTIF',
                ]);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function destroy(Supplier $supplier): RedirectResponse
    {
        abort_unless($this->canSupplier('delete'), 403, 'Anda tidak memiliki hak akses Delete Supplier.');

        $code = $supplier->code;
        $actorId = $this->actorId();

        DB::transaction(function () use ($supplier, $actorId) {
            $this->writeSupplierLogs([$supplier->id], 'DELETED', $actorId, "Hapus supplier {$supplier->code}");
            $supplier->delete();
        });

        return redirect()
            ->route('master.suppliers.index')
            ->with('toast', [
                'title' => 'Dihapus',
                'message' => "Supplier {$code} telah dihapus.",
            ]);
    }

    private function writeSupplierLogs(array $ids, string $action, ?int $actorId, string $summary): void
    {
        if (! DB::getSchemaBuilder()->hasTable('supplier_activity_logs')) {
            return;
        }

        $now = now();
        $payload = array_map(fn ($id) => [
            'supplier_id' => $id,
            'action' => $action,
            'actor_id' => $actorId,
            'summary' => $summary,
            'changes_json' => null,
            'created_at' => $now,
        ], $ids);

        DB::table('supplier_activity_logs')->insert($payload);
    }

    private function normalizeInputs(Request $request): void
    {
        $request->merge([
            'code' => $request->filled('code') ? strtoupper(trim((string) $request->input('code'))) : null,
            'supplier_type' => $request->filled('supplier_type') ? strtoupper(trim((string) $request->input('supplier_type'))) : 'DOMESTIC',
            'currency_code' => $request->filled('currency_code') ? strtoupper(trim((string) $request->input('currency_code'))) : 'IDR',
            'email' => $request->filled('email') ? strtolower(trim((string) $request->input('email'))) : null,
            'country' => $request->filled('country') ? trim((string) $request->input('country')) : 'Indonesia',
            'payment_terms_days' => $request->input('payment_terms_days', 30),
            'lead_time_days' => $request->input('lead_time_days', 7),
            'credit_limit' => $request->input('credit_limit', 0),
        ]);
    }
}