<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PackingCartonItem extends Model
{
    protected $fillable = [
        'packing_carton_id',
        'fg_putaway_id',
        'item_id',
        'bc_doc_type',
        'qty',
    ];

    protected $casts = [
        'qty' => 'decimal:4',
    ];

    public function carton(): BelongsTo
    {
        return $this->belongsTo(PackingCarton::class, 'packing_carton_id');
    }

    public function fgPutaway(): BelongsTo
    {
        return $this->belongsTo(FgPutaway::class, 'fg_putaway_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'item_id');
    }
}