<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseRequisitionItem extends Model
{
    protected $fillable = [
        'purchase_requisition_id',
        'item_id',
        'unit_id',
        'bom_header_id',
        'qty_required',
        'qty_available',
        'qty_requested',
        'notes',
    ];

    protected $casts = [
        'qty_required'  => 'decimal:4',
        'qty_available' => 'decimal:4',
        'qty_requested' => 'decimal:4',
    ];

    public function requisition(): BelongsTo
    {
        return $this->belongsTo(PurchaseRequisition::class, 'purchase_requisition_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'item_id');
    }
}