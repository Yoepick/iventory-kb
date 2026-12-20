<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Models\Warehouse;
use App\Models\WarehouseStock;


class WarehouseStockMovement extends Model
{
    protected $fillable = [
        'warehouse_stock_id',
        'warehouse_id',
        'item_id',
        'bc_doc_type',
        'movement_type',
        'qty_before',
        'qty_delta',
        'qty_after',
        'reference_code',
        'reason',
        'created_by_employee_id',
    ];

    protected $casts = [
        'qty_before' => 'decimal:4',
        'qty_delta'  => 'decimal:4',
        'qty_after'  => 'decimal:4',
    ];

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

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'created_by_employee_id');
    }
}