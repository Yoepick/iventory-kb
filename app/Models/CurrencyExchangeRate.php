<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CurrencyExchangeRate extends Model
{
    protected $fillable = [
        'currency_id',
        'rate_to_idr',
        'rate_type',
        'effective_date',
        'notes',
    ];

    protected $casts = [
        'rate_to_idr' => 'decimal:6',
        'effective_date' => 'date',
    ];

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }
}