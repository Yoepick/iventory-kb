<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AlertRoutingRule extends Model
{
    protected $table = 'alert_routing_rules';

    protected $fillable = [
        'module',
        'event_type',
        'target_type',
        'role_id',
        'permission_code',
        'employee_id',
        'work_center_id',
        'notify_actor',
        'is_active',
        'notes',
    ];

    protected $casts = [
        'notify_actor' => 'boolean',
        'is_active'    => 'boolean',
    ];

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function workCenter(): BelongsTo
    {
        return $this->belongsTo(WorkCenter::class, 'work_center_id');
    }
}