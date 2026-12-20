<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Supplier extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'code',
        'name',
        'supplier_type',
        'tax_id',
        'nib_license',
        'bc_registration_no',
        'contact_person',
        'phone',
        'email',
        'country',
        'city',
        'postal_code',
        'address',
        'pickup_address',
        'currency_code',
        'payment_terms_days',
        'lead_time_days',
        'credit_limit',
        'bank_name',
        'bank_account_no',
        'bank_account_name',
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
            'lead_time_days' => 'integer',
            'credit_limit' => 'decimal:2',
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
        return match ($this->supplier_type) {
            'IMPORT' => 'Import',
            'BONDED_ZONE' => 'Kawasan Berikat',
            'SUBCON' => 'Subkon',
            default => 'Domestik',
        };
    }
}