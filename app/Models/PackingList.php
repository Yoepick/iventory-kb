<?php

namespace App\Models;

use App\Models\PackingCarton;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PackingList extends Model
{
    protected $fillable = [
        'packing_number',
        'fg_putaway_id',
        'sales_order_id',
        'work_order_id',
        'warehouse_id',
        'bc_doc_type',
        'status',
        'total_cartons',
        'total_qty',
        'notes',
        'packed_by',
        'sealed_by',
        'sealed_at',
    ];

    protected $casts = [
        'total_cartons' => 'integer',
        'total_qty'     => 'decimal:4',
        'sealed_at'     => 'datetime',
    ];

    public function fgPutaway(): BelongsTo
    {
        return $this->belongsTo(FgPutaway::class, 'fg_putaway_id');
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

    public function packer(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'packed_by');
    }

    public function sealer(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'sealed_by');
    }

    public function cartons(): HasMany
    {
        return $this->hasMany(PackingCarton::class, 'packing_list_id');
    }
    public function items(): HasMany
    {
        return $this->hasMany(PackingListItem::class, 'packing_list_id');
    }
}