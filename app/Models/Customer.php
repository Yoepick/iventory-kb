<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'code',
        'name',
        'customer_type',
        'tax_id',
        'nib_license',
        'contact_person',
        'phone',
        'email',
        'country',
        'city',
        'postal_code',
        'address',
        'shipping_address',
        'currency_code',
        'payment_terms_days',
        'credit_limit',
        'discount_percent',
        'is_bonded_zone',
        'is_active',
        'notes',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'payment_terms_days' => 'integer',
            'credit_limit' => 'decimal:2',
            'discount_percent' => 'decimal:2',
            'is_bonded_zone' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency_code', 'code');
    }

    public function typeLabel(): string
    {
        return match ($this->customer_type) {
            'EXPORT' => 'Export',
            'BONDED_ZONE' => 'Kawasan Berikat',
            'RETAIL' => 'Retail',
            default => 'Domestik',
        };
    }
}