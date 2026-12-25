<?php

namespace App\Models;

use App\Models\BcOutboundItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BcOutboundDocument extends Model
{
    protected $table = 'bc_outbound_documents';

    protected $fillable = [
        'bc_number',
        'bc_doc_type',
        'bc_doc_number',
        'bc_doc_date',
        'registration_no',
        'registration_date',
        'delivery_order_id',
        'packing_list_id',
        'sales_order_id',
        'customer_id',
        'warehouse_id',
        'destination_type',
        'destination_name',
        'vehicle_no',
        'container_no',
        'seal_no',
        'total_cartons',
        'total_qty',
        'total_net_weight',
        'total_gross_weight',
        'currency_code',
        'total_value',
        'status',
        'notes',
        'created_by',
        'approved_by',
        'approved_at',
        'released_by',
        'released_at',
    ];

    protected $casts = [
        'bc_doc_date'        => 'date',
        'registration_date'  => 'date',
        'total_cartons'      => 'integer',
        'total_qty'          => 'decimal:4',
        'total_net_weight'   => 'decimal:4',
        'total_gross_weight' => 'decimal:4',
        'total_value'        => 'decimal:2',
        'approved_at'        => 'datetime',
        'released_at'        => 'datetime',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(BcOutboundItem::class, 'bc_outbound_document_id');
    }

    public function deliveryOrder(): BelongsTo
    {
        return $this->belongsTo(DeliveryOrder::class, 'delivery_order_id');
    }

    public function packingList(): BelongsTo
    {
        return $this->belongsTo(PackingList::class, 'packing_list_id');
    }

    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class, 'sales_order_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }
}