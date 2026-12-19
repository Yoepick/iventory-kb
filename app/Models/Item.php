<?php

namespace App\Models;

use App\Models\QcParameter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Item extends Model
{
    protected $fillable = [
        'sku',
        'name',
        'hs_code',
        'category_id',
        'unit_id',
        'item_type',
        'min_stock',
        'reorder_point',
        'standard_cost',
        'is_active',
    ];

    protected $casts = [
        'min_stock' => 'decimal:4',
        'reorder_point' => 'decimal:4',
        'standard_cost' => 'decimal:4',
        'is_active' => 'boolean',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(ItemCategory::class, 'category_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }

    public function bomHeaders(): HasMany
    {
        return $this->hasMany(BomHeader::class, 'finished_item_id');
    }

    public function bomComponents(): HasMany
    {
        return $this->hasMany(BomItem::class, 'component_item_id');
    }

    public function qcParameters(): HasMany
    {
        return $this->hasMany(QcParameter::class, 'item_id');
    }
}