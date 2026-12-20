<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\Employee;
use App\Support\PermissionGate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CustomerController extends Controller
{
    private function canCustomer(string $action): bool
    {
        if (
            PermissionGate::allows('customer', $action)
            || PermissionGate::allows('customers', $action)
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
            'view'   => ['menu.customers.view', 'customers.view', 'customer.view', 'customers.all', 'customer.all', 'menu.master.view'],
            'create' => ['customers.create', 'customer.create', 'customers.all', 'customer.all'],
            'update' => ['customers.update', 'customer.update', 'customers.all', 'customer.all'],
            'delete' => ['customers.delete', 'customer.delete', 'customers.all', 'customer.all'],
            default  => ["customers.{$action}", "customer.{$action}", 'customers.all', 'customer.all'],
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
        abort_unless($this->canCustomer('view'), 403, 'Anda tidak memiliki hak akses View Pelanggan.');

        $search = trim((string) $request->input('q', ''));
        $type = strtoupper((string) $request->input('type', 'ALL'));
        if (! in_array($type, ['ALL', 'DOMESTIC', 'EXPORT', 'BONDED_ZONE', 'RETAIL'], true)) {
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

        $customers = Customer::query()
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
            ->when($type !== 'ALL', fn ($q) => $q->where('customer_type', $type))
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
            'total' => Customer::count(),
            'active' => Customer::where('is_active', true)->count(),
            'bonded' => Customer::where('is_bonded_zone', true)->count(),
            'credit_exposure' => (float) Customer::where('is_active', true)->sum('credit_limit'),
        ];

        $abilities = [
            'view'   => true,
            'create' => $this->canCustomer('create'),
            'update' => $this->canCustomer('update'),
            'delete' => $this->canCustomer('delete'),
        ];

        return view('pages.master.customers.index', compact(
            'customers',
            'currencies',
            'stats',
            'abilities',
            'search',
            'type',
            'status',
            'perPage'
        ));
    }

    public function show(Customer $customer): JsonResponse
    {
        abort_unless($this->canCustomer('view'), 403, 'Anda tidak memiliki hak akses View Pelanggan.');

        $customer->load('currency');

        return response()->json([
            'customer' => $customer,
            'type_label' => $customer->typeLabel(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->canCustomer('create'), 403, 'Anda tidak memiliki hak akses Create Pelanggan.');

        $this->normalizeInputs($request);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:40', 'alpha_dash', Rule::unique('customers', 'code')->whereNull('deleted_at')],
            'name' => ['required', 'string', 'max:160'],
            'customer_type' => ['required', Rule::in(['DOMESTIC', 'EXPORT', 'BONDED_ZONE', 'RETAIL'])],
            'tax_id' => ['nullable', 'string', 'max:40'],
            'nib_license' => ['nullable', 'string', 'max:60'],
            'contact_person' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:150'],
            'country' => ['required', 'string', 'max:80'],
            'city' => ['nullable', 'string', 'max:100'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:2000'],
            'shipping_address' => ['nullable', 'string', 'max:2000'],
            'currency_code' => ['required', 'string', 'exists:currencies,code'],
            'payment_terms_days' => ['required', 'integer', 'min:0', 'max:365'],
            'credit_limit' => ['required', 'numeric', 'min:0'],
            'discount_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'is_bonded_zone' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $actorId = $this->actorId();

        DB::transaction(function () use ($request, $validated, $actorId) {
            $isBonded = $request->boolean('is_bonded_zone', false) || $validated['customer_type'] === 'BONDED_ZONE';

            Customer::create([
                ...$validated,
                'shipping_address' => $validated['shipping_address'] ?: ($validated['address'] ?? null),
                'is_bonded_zone' => $isBonded,
                'is_active' => $request->boolean('is_active', true),
                'created_by' => $actorId,
                'updated_by' => $actorId,
            ]);
        });

        return redirect()
            ->route('master.customers.index')
            ->with('toast', [
                'title' => 'Pelanggan Tersimpan',
                'message' => "Pelanggan {$validated['code']} berhasil ditambahkan.",
            ]);
    }

    public function update(Request $request, Customer $customer): RedirectResponse
    {
        abort_unless($this->canCustomer('update'), 403, 'Anda tidak memiliki hak akses Update Pelanggan.');

        $this->normalizeInputs($request);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:40', 'alpha_dash', Rule::unique('customers', 'code')->ignore($customer->id)->whereNull('deleted_at')],
            'name' => ['required', 'string', 'max:160'],
            'customer_type' => ['required', Rule::in(['DOMESTIC', 'EXPORT', 'BONDED_ZONE', 'RETAIL'])],
            'tax_id' => ['nullable', 'string', 'max:40'],
            'nib_license' => ['nullable', 'string', 'max:60'],
            'contact_person' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:150'],
            'country' => ['required', 'string', 'max:80'],
            'city' => ['nullable', 'string', 'max:100'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:2000'],
            'shipping_address' => ['nullable', 'string', 'max:2000'],
            'currency_code' => ['required', 'string', 'exists:currencies,code'],
            'payment_terms_days' => ['required', 'integer', 'min:0', 'max:365'],
            'credit_limit' => ['required', 'numeric', 'min:0'],
            'discount_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'is_bonded_zone' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $actorId = $this->actorId();

        DB::transaction(function () use ($request, $customer, $validated, $actorId) {
            $isBonded = $request->boolean('is_bonded_zone', false) || $validated['customer_type'] === 'BONDED_ZONE';

            $customer->update([
                ...$validated,
                'shipping_address' => $validated['shipping_address'] ?: ($validated['address'] ?? null),
                'is_bonded_zone' => $isBonded,
                'is_active' => $request->boolean('is_active', false),
                'updated_by' => $actorId,
            ]);
        });

        return redirect()
            ->route('master.customers.index')
            ->with('toast', [
                'title' => 'Pelanggan Diperbarui',
                'message' => "Data pelanggan {$customer->code} berhasil diperbarui.",
            ]);
    }

    public function toggleStatus(Customer $customer): RedirectResponse
    {
        abort_unless($this->canCustomer('update'), 403, 'Anda tidak memiliki hak akses Update Pelanggan.');

        $nextState = ! (bool) $customer->is_active;
        $customer->update([
            'is_active' => $nextState,
            'updated_by' => $this->actorId(),
        ]);

        return back()->with('toast', [
            'title' => 'Status Diperbarui',
            'message' => "Pelanggan {$customer->code} kini " . ($nextState ? 'Aktif' : 'Nonaktif') . '.',
        ]);
    }

    public function destroy(Customer $customer): RedirectResponse
    {
        abort_unless($this->canCustomer('delete'), 403, 'Anda tidak memiliki hak akses Delete Pelanggan.');

        $code = $customer->code;
        $customer->delete();

        return redirect()
            ->route('master.customers.index')
            ->with('toast', [
                'title' => 'Dihapus',
                'message' => "Pelanggan {$code} telah dihapus.",
            ]);
    }

    private function normalizeInputs(Request $request): void
    {
        $request->merge([
            'code' => $request->filled('code') ? strtoupper(trim((string) $request->input('code'))) : null,
            'customer_type' => $request->filled('customer_type') ? strtoupper(trim((string) $request->input('customer_type'))) : 'DOMESTIC',
            'currency_code' => $request->filled('currency_code') ? strtoupper(trim((string) $request->input('currency_code'))) : 'IDR',
            'email' => $request->filled('email') ? strtolower(trim((string) $request->input('email'))) : null,
            'country' => $request->filled('country') ? trim((string) $request->input('country')) : 'Indonesia',
            'payment_terms_days' => $request->input('payment_terms_days', 30),
            'credit_limit' => $request->input('credit_limit', 0),
            'discount_percent' => $request->input('discount_percent', 0),
        ]);
    }
}