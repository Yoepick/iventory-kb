<?php

namespace App\Models;

use App\Models\DeliveryOrderItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DeliveryOrder extends Model
{
    protected $fillable = [
        'delivery_number',
        'packing_list_id',
        'sales_order_id',
        'work_order_id',
        'warehouse_id',
        'customer_id',
        'bc_doc_type',
        'bc_doc_number',
        'bc_doc_date',
        'vehicle_no',
        'driver_name',
        'driver_phone',
        'destination',
        'delivery_date',
        'total_cartons',
        'total_qty',
        'status',
        'notes',
        'created_by',
        'shipped_by',
        'shipped_at',
    ];

    protected $casts = [
        'bc_doc_date'   => 'date',
        'delivery_date' => 'date',
        'shipped_at'    => 'datetime',
        'total_cartons' => 'integer',
        'total_qty'     => 'decimal:4',
    ];

    public function packingList(): BelongsTo
    {
        return $this->belongsTo(PackingList::class, 'packing_list_id');
    }

    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class, 'sales_order_id');
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class, 'work_order_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'created_by');
    }

    public function shipper(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'shipped_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(DeliveryOrderItem::class, 'delivery_order_id');
    }
    public function bcOutboundDocuments(): HasMany
{
    return $this->hasMany(BcOutboundDocument::class, 'delivery_order_id');
}
}