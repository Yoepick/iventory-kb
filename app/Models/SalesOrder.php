<?php

namespace App\Models;

use App\Models\SalesOrderItem;
use App\Models\SalesOrderLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class SalesOrder extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'so_number', 'buyer_po_no', 'customer_id', 'currency_code', 'exchange_rate',
        'order_date', 'delivery_date', 'incoterms', 'bc_doc_type',
        'subtotal', 'discount_percent', 'discount_amount', 'tax_percent', 'tax_amount', 'grand_total',
        'status', 'revision_no', 'notes', 'rejection_reason',
        'created_by', 'submitted_by', 'submitted_at', 'approved_by', 'approved_at', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'order_date' => 'date',
            'delivery_date' => 'date',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'exchange_rate' => 'decimal:6',
            'subtotal' => 'decimal:2',
            'discount_percent' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'tax_percent' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'grand_total' => 'decimal:2',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency_code', 'code');
    }

    public function items(): HasMany
    {
        return $this->hasMany(SalesOrderItem::class)->orderBy('sort_order');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(SalesOrderLog::class)->latest('id');
    }
    public function getCodeAttribute(): ?string
    {
        return $this->attributes['so_number'] ?? null;
    }
}