<?php

namespace App\Models;

use App\Models\Permission;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;


class Role extends Model
{
    protected $fillable = ['code', 'name', 'description', 'is_active'];

    protected $casts = [
        'is_active' => 'boolean',
    ];
    
public function jobLevels()
{
    return $this->belongsToMany(JobLevel::class, 'job_level_role', 'role_id', 'job_level_id');
}

public function permissions()
{
    return $this->belongsToMany(Permission::class, 'role_permission', 'role_id', 'permission_id');
}
    
   
}