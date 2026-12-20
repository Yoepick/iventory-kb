<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesOrderItem extends Model
{
    protected $fillable = [
        'sales_order_id', 'item_id', 'bom_header_id', 'unit_id',
        'qty_order', 'qty_reserved', 'qty_produced', 'qty_delivered',
        'unit_price', 'line_total', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'qty_order' => 'decimal:4',
            'qty_reserved' => 'decimal:4',
            'qty_produced' => 'decimal:4',
            'qty_delivered' => 'decimal:4',
            'unit_price' => 'decimal:2',
            'line_total' => 'decimal:2',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function bomHeader(): BelongsTo
    {
        return $this->belongsTo(BomHeader::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}