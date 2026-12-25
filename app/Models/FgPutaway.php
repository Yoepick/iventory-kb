<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FgPutaway extends Model
{
    protected $table = 'fg_putaways';

    protected $fillable = [
        'putaway_number',
        'qc_inspection_id',
        'work_order_id',
        'sales_order_id',
        'item_id',
        'warehouse_id',
        'bc_doc_type',
        'rack_location',
        'qty_putaway',
        'status',
        'notes',
        'putaway_by',
        'putaway_at',
    ];

    protected $casts = [
        'qty_putaway' => 'decimal:4',
        'putaway_at'  => 'datetime',
    ];

    public function qcInspection(): BelongsTo
    {
        return $this->belongsTo(QcInspection::class, 'qc_inspection_id');
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class, 'work_order_id');
    }

    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class, 'sales_order_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'item_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }

    public function operator(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'putaway_by');
    }
}