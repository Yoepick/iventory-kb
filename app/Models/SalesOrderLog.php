<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesOrderLog extends Model
{
    protected $table = 'sales_order_logs';

    protected $fillable = [
        'sales_order_id',
        'action',
        'from_status',
        'to_status',
        'notes',
        'meta',
        'actor_employee_id',
        'created_by',
    ];

    protected $casts = [
        'meta' => 'array',
    ];

    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class, 'sales_order_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'actor_employee_id');
    }
}