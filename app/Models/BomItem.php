<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BomItem extends Model
{
    protected $fillable = [
        'bom_header_id',
        'component_item_id',
        'unit_id',
        'usage_ratio',
        'scrap_percent',
        'sort_order',
    ];

    protected $casts = [
        'usage_ratio' => 'decimal:6',
        'scrap_percent' => 'decimal:4',
    ];

    public function header(): BelongsTo
    {
        return $this->belongsTo(BomHeader::class, 'bom_header_id');
    }

    public function componentItem(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'component_item_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }

    public function requiredQtyFor(float $orderQty, float $outputQty = 1.0): float
    {
        $base = ($orderQty / max($outputQty, 0.0001)) * (float) $this->usage_ratio;

        return $base * (1 + ((float) $this->scrap_percent / 100));
    }
}