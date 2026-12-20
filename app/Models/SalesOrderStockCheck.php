<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesOrderStockCheck extends Model
{
    protected $fillable = [
        'sales_order_id',
        'status_from',
        'status_to',
        'total_bom_lines',
        'shortage_lines',
        'total_required_qty',
        'total_available_qty',
        'total_shortage_qty',
        'outcome',
        'notes',
        'checked_by_employee_id',
        'checked_at',
    ];

    protected $casts = [
        'total_bom_lines'     => 'integer',
        'shortage_lines'      => 'integer',
        'total_required_qty'  => 'decimal:4',
        'total_available_qty' => 'decimal:4',
        'total_shortage_qty'  => 'decimal:4',
        'checked_at'          => 'datetime',
    ];

    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class);
    }

    public function checkedBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'checked_by_employee_id');
    }
}