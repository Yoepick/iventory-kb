<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QcParameter extends Model
{
    protected $fillable = [
        'code',
        'name',
        'item_id',
        'stage',
        'pass_criteria',
        'reject_criteria',
        'scrap_criteria',
        'tolerance_percent',
        'is_active',
    ];

    protected $casts = [
        'tolerance_percent' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }
}