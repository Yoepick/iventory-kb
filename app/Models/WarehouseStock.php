<?php

namespace App\Models;

use App\Models\StockReservation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Models\WarehouseStockMovement;

class WarehouseStock extends Model
{
    protected $fillable = [
        'warehouse_id',
        'item_id',
        'bc_doc_type',
        'qty_on_hand',
        'qty_reserved',
        'min_stock',
        'rack_location',
        'last_movement_at',
    ];

    protected $casts = [
        'qty_on_hand'      => 'decimal:4',
        'qty_reserved'     => 'decimal:4',
        'min_stock'        => 'decimal:4',
        'last_movement_at' => 'datetime',
    ];

    public const BC_TYPES = [
        'BC_27'  => 'BC 2.7',
        'BC_30'  => 'BC 3.0',
        'BC_41'  => 'BC 4.1',
        'NON_BC' => 'NON-BC',
    ];

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(WarehouseStockMovement::class)->latest();
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(StockReservation::class);
    }

    public function getQtyAvailableAttribute(): float
    {
        return max(0, (float) $this->qty_on_hand - (float) $this->qty_reserved);
    }
}