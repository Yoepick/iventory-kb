<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockReservation extends Model
{
    public const STATUS_RESERVED = 'RESERVED';
    public const STATUS_CONSUMED = 'CONSUMED';
    public const STATUS_RELEASED = 'RELEASED';

    protected $fillable = [
        'sales_order_id',
        'warehouse_stock_id',
        'warehouse_id',
        'item_id',
        'bc_doc_type',
        'qty_reserved',
        'status',
    ];

    protected $casts = [
        'qty_reserved' => 'decimal:4',
    ];

    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class);
    }

    public function warehouseStock(): BelongsTo
    {
        return $this->belongsTo(WarehouseStock::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }
}