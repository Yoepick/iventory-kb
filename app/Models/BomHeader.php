<?php

namespace App\Models;

use App\Models\BomItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BomHeader extends Model
{
    protected $fillable = [
        'bom_code',
        'finished_item_id',
        'version',
        'output_qty',
        'unit_id',
        'is_active',
        'notes',
    ];

    protected $casts = [
        'output_qty' => 'decimal:4',
        'is_active' => 'boolean',
    ];

    public function finishedItem(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'finished_item_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(BomItem::class, 'bom_header_id')->orderBy('sort_order');
    }
}