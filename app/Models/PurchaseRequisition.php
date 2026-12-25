<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseRequisition extends Model
{
    use HasFactory;

    public const STATUS_DRAFT            = 'DRAFT';
    public const STATUS_SUBMITTED        = 'SUBMITTED';
    public const STATUS_IN_REVIEW        = 'IN_REVIEW';
    public const STATUS_PENDING_APPROVAL = 'PENDING_APPROVAL';
    public const STATUS_APPROVED         = 'APPROVED';
    public const STATUS_REJECTED         = 'REJECTED';
    public const STATUS_CONVERTED_TO_PO  = 'CONVERTED_TO_PO';
    public const STATUS_CANCELLED        = 'CANCELLED';

    protected $table = 'purchase_requisitions';

    protected $guarded = [];

    protected $casts = [
        'request_date'            => 'date',
        'required_date'           => 'date',
        'expected_delivery_date'  => 'date',
        'submitted_at'            => 'datetime',
        'reviewed_at'             => 'datetime',
        'supplier_selected_at'    => 'datetime',
        'submitted_to_manager_at' => 'datetime',
        'approved_at'             => 'datetime',
        'rejected_at'             => 'datetime',
        'converted_at'            => 'datetime',
        'exchange_rate'           => 'decimal:6',
        'total_qty'               => 'decimal:4',
        'estimated_total'         => 'decimal:2',
    ];

    public static function statuses(): array
    {
        return [
            self::STATUS_DRAFT,
            self::STATUS_SUBMITTED,
            self::STATUS_IN_REVIEW,
            self::STATUS_PENDING_APPROVAL,
            self::STATUS_APPROVED,
            self::STATUS_REJECTED,
            self::STATUS_CONVERTED_TO_PO,
            self::STATUS_CANCELLED,
        ];
    }

    public static function purchasingQueueStatuses(): array
    {
        return [
            self::STATUS_SUBMITTED,
            self::STATUS_IN_REVIEW,
            self::STATUS_PENDING_APPROVAL,
            self::STATUS_REJECTED,
            self::STATUS_APPROVED,
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseRequisitionItem::class, 'purchase_requisition_id');
    }

    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class, 'sales_order_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function selectedSupplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'requested_by_employee_id');
    }

    public function submittedBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'submitted_by_employee_id');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'reviewed_by_employee_id');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'approved_by_employee_id');
    }

    public function rejectedBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'rejected_by_employee_id');
    }
}