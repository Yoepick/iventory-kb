<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JobLevel extends Model
{
    use HasFactory;

    protected $fillable = [
        'department_id',
        'code',
        'name',
        'tier_rank',
        'description',
        'is_active',
    ];

    protected $casts = [
        'department_id' => 'integer',
        'tier_rank' => 'integer',
        'is_active' => 'boolean',
    ];

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }
    public function employees():HasMany
    {
        return $this->hasMany(Employee::class, 'job_level_id');
    }
   public function roles()
    {
        return $this->belongsToMany(Role::class, 'job_level_role', 'job_level_id', 'role_id');
    }
}