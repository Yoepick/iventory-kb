<?php

namespace App\Models;

use App\Models\PackingCartonItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PackingCarton extends Model
{
    protected $fillable = [
        'packing_list_id',
        'carton_no',
        'barcode',
        'rack_location',
        'net_weight',
        'gross_weight',
        'dimension_cm',
        'status',
        'sealed_at',
    ];

    protected $casts = [
        'net_weight'   => 'decimal:3',
        'gross_weight' => 'decimal:3',
        'sealed_at'    => 'datetime',
    ];

    public function packingList(): BelongsTo
    {
        return $this->belongsTo(PackingList::class, 'packing_list_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PackingCartonItem::class, 'packing_carton_id');
    }
}