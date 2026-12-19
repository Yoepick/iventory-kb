<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use InvalidArgumentException;

class Currency extends Model
{
    protected $fillable = [
        'code',
        'name',
        'symbol',
        'decimal_places',
        'exchange_rate_to_idr',
        'rate_effective_date',
        'is_base',
        'is_active',
    ];

    protected $casts = [
        'decimal_places' => 'integer',
        'exchange_rate_to_idr' => 'decimal:6',
        'rate_effective_date' => 'date',
        'is_base' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function exchangeRates(): HasMany
    {
        return $this->hasMany(CurrencyExchangeRate::class);
    }

    public function effectiveRateToIdr(): float
    {
        if ($this->is_base || strtoupper((string) $this->code) === 'IDR') {
            return 1.0;
        }

        $rate = (float) $this->exchange_rate_to_idr;

        return $rate > 0 ? $rate : 1.0;
    }

    public function convertToIdr(float $amount): float
    {
        return $amount * $this->effectiveRateToIdr();
    }

    public function convertFromIdr(float $amountIdr): float
    {
        return $amountIdr / max($this->effectiveRateToIdr(), 0.000001);
    }

    public function convertTo(self $target, float $amount, ?int $roundDecimals = null): float
    {
        $converted = $this->id === $target->id
            ? $amount
            : $target->convertFromIdr($this->convertToIdr($amount));

        $scale = $roundDecimals ?? (int) $target->decimal_places;

        return round($converted, max(0, $scale));
    }

    public static function convertBetween(string $fromCode, string $toCode, float $amount): float
    {
        $from = static::where('code', strtoupper(trim($fromCode)))->first();
        $to = static::where('code', strtoupper(trim($toCode)))->first();

        if (! $from || ! $to) {
            throw new InvalidArgumentException("Currency tidak ditemukan: {$fromCode} -> {$toCode}");
        }

        return $from->convertTo($to, $amount);
    }
}