<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkCenter extends Model
{
    protected $fillable = [
        'code',
        'name',
        'department_id',
        'capacity_per_hour',
        'capacity_unit',
        'shift_hours',
        'is_active',
    ];

    protected $casts = [
        'capacity_per_hour' => 'decimal:2',
        'shift_hours' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }
}