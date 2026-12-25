<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BcOutboundItem extends Model
{
    protected $table = 'bc_outbound_items';

    protected $fillable = [
        'bc_outbound_document_id',
        'item_id',
        'sku',
        'item_name',
        'hs_code',
        'uom',
        'carton_count',
        'qty',
        'net_weight',
        'gross_weight',
        'unit_price',
        'amount',
    ];

    protected $casts = [
        'carton_count' => 'integer',
        'qty'          => 'decimal:4',
        'net_weight'   => 'decimal:4',
        'gross_weight' => 'decimal:4',
        'unit_price'   => 'decimal:4',
        'amount'       => 'decimal:2',
    ];

    public function document(): BelongsTo
    {
        return $this->belongsTo(BcOutboundDocument::class, 'bc_outbound_document_id');
    }
}