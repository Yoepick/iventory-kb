<?php
// app/Models/QcInspection.php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QcInspection extends Model
{
    protected $fillable = [
        'inspection_number',
        'work_order_id',
        'sales_order_id',
        'work_center_id',
        'qty_from_wip',
        'qty_inspected',
        'qty_pass',
        'qty_reject',
        'qty_hold',
        'status',
        'defect_reason',
        'notes',
        'inspected_by',
        'inspected_at',
    ];

    protected $casts = [
        'inspected_at' => 'datetime',
    ];

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class, 'work_order_id');
    }

    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class, 'sales_order_id');
    }

    public function workCenter(): BelongsTo
    {
        return $this->belongsTo(WorkCenter::class, 'work_center_id');
    }

    public function inspector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inspected_by');
    }

    public function getEligibleForFgAttribute(): int
    {
        return in_array($this->status, ['PASSED', 'PARTIAL'], true)
            ? (int) $this->qty_pass
            : 0;
    }
    public function parameter(): BelongsTo
    {
        return $this->belongsTo(QcParameter::class, 'qc_parameter_id');
    }
}