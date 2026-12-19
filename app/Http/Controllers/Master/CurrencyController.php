<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Currency;
use App\Models\CurrencyExchangeRate;
use App\Support\PermissionGate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CurrencyController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless(PermissionGate::allows('currency', 'view'), 403, 'Anda tidak memiliki hak akses View Currency.');

        $search = trim((string) $request->get('q', ''));
        $perPage = (int) $request->get('per_page', 20);
        if (! in_array($perPage, [10, 20, 50, 100], true)) {
            $perPage = 20;
        }

        $currencies = Currency::query()
            ->when($search !== '', function ($q) use ($search) {
                $q->where('code', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%")
                    ->orWhere('symbol', 'like', "%{$search}%");
            })
            ->orderByDesc('is_base')
            ->orderBy('code')
            ->paginate($perPage)
            ->withQueryString();

        $allCurrencies = Currency::where('is_active', true)
            ->orderByDesc('is_base')
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'symbol', 'decimal_places', 'exchange_rate_to_idr', 'is_base']);

        $recentRates = CurrencyExchangeRate::with('currency')
            ->orderByDesc('effective_date')
            ->orderByDesc('id')
            ->limit(15)
            ->get();

        $stats = [
            'total' => Currency::count(),
            'active' => Currency::where('is_active', true)->count(),
            'base' => Currency::where('is_base', true)->value('code') ?? 'IDR',
        ];

        return view('pages.master.currencies.index', compact(
            'currencies',
            'allCurrencies',
            'recentRates',
            'search',
            'stats'
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(PermissionGate::allows('currency', 'create'), 403, 'Anda tidak memiliki hak akses Create Currency.');

        $data = $request->validate([
            'code' => ['required', 'string', 'max:10', 'unique:currencies,code'],
            'name' => ['required', 'string', 'max:80'],
            'symbol' => ['required', 'string', 'max:10'],
            'decimal_places' => ['required', 'integer', 'min:0', 'max:6'],
            'exchange_rate_to_idr' => ['required', 'numeric', 'gt:0'],
            'rate_effective_date' => ['nullable', 'date'],
            'rate_type' => ['nullable', Rule::in(['SPOT', 'TAX_BC', 'INTERNAL'])],
            'is_base' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $code = strtoupper(trim($data['code']));
        $isBase = $request->boolean('is_base', false) || $code === 'IDR';
        $effectiveDate = $data['rate_effective_date'] ?? now()->toDateString();
        $rateType = $data['rate_type'] ?? 'INTERNAL';
        $rateToIdr = $isBase ? 1.0 : (float) $data['exchange_rate_to_idr'];

        DB::transaction(function () use ($request, $data, $code, $isBase, $effectiveDate, $rateType, $rateToIdr) {
            if ($isBase) {
                Currency::query()->update(['is_base' => false]);
            }

            $currency = Currency::create([
                'code' => $code,
                'name' => trim($data['name']),
                'symbol' => trim($data['symbol']),
                'decimal_places' => (int) $data['decimal_places'],
                'exchange_rate_to_idr' => $rateToIdr,
                'rate_effective_date' => $effectiveDate,
                'is_base' => $isBase,
                'is_active' => $request->boolean('is_active', true),
            ]);

            CurrencyExchangeRate::updateOrCreate(
                [
                    'currency_id' => $currency->id,
                    'effective_date' => $effectiveDate,
                    'rate_type' => $rateType,
                ],
                [
                    'rate_to_idr' => $rateToIdr,
                    'notes' => 'Input dari Master Currency',
                ]
            );
        });

        return back()->with('toast', ['title' => 'Tersimpan', 'message' => "Currency {$code} ditambahkan."]);
    }

    public function update(Request $request, Currency $currency): RedirectResponse
    {
        abort_unless(PermissionGate::allows('currency', 'update'), 403, 'Anda tidak memiliki hak akses Update Currency.');

        $data = $request->validate([
            'code' => ['required', 'string', 'max:10', Rule::unique('currencies', 'code')->ignore($currency->id)],
            'name' => ['required', 'string', 'max:80'],
            'symbol' => ['required', 'string', 'max:10'],
            'decimal_places' => ['required', 'integer', 'min:0', 'max:6'],
            'exchange_rate_to_idr' => ['required', 'numeric', 'gt:0'],
            'rate_effective_date' => ['nullable', 'date'],
            'rate_type' => ['nullable', Rule::in(['SPOT', 'TAX_BC', 'INTERNAL'])],
            'is_base' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $code = strtoupper(trim($data['code']));
        $isBase = $request->boolean('is_base', false) || $code === 'IDR';
        $effectiveDate = $data['rate_effective_date'] ?? now()->toDateString();
        $rateType = $data['rate_type'] ?? 'INTERNAL';
        $rateToIdr = $isBase ? 1.0 : (float) $data['exchange_rate_to_idr'];

        DB::transaction(function () use ($request, $currency, $data, $code, $isBase, $effectiveDate, $rateType, $rateToIdr) {
            if ($isBase) {
                Currency::where('id', '!=', $currency->id)->update(['is_base' => false]);
            }

            $currency->update([
                'code' => $code,
                'name' => trim($data['name']),
                'symbol' => trim($data['symbol']),
                'decimal_places' => (int) $data['decimal_places'],
                'exchange_rate_to_idr' => $rateToIdr,
                'rate_effective_date' => $effectiveDate,
                'is_base' => $isBase,
                'is_active' => $request->boolean('is_active', false),
            ]);

            CurrencyExchangeRate::updateOrCreate(
                [
                    'currency_id' => $currency->id,
                    'effective_date' => $effectiveDate,
                    'rate_type' => $rateType,
                ],
                [
                    'rate_to_idr' => $rateToIdr,
                    'notes' => 'Update dari Master Currency',
                ]
            );
        });

        return back()->with('toast', ['title' => 'Diperbarui', 'message' => "Currency {$code} diperbarui."]);
    }

    public function destroy(Currency $currency): RedirectResponse
    {
        abort_unless(PermissionGate::allows('currency', 'delete'), 403, 'Anda tidak memiliki hak akses Delete Currency.');

        if ($currency->is_base || strtoupper((string) $currency->code) === 'IDR') {
            return back()->with('toast', ['title' => 'Ditolak', 'message' => 'Base currency tidak bisa dihapus.']);
        }

        $code = $currency->code;
        $currency->delete();

        return back()->with('toast', ['title' => 'Dihapus', 'message' => "Currency {$code} dihapus."]);
    }
}