<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;

class Employee extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'nik',
        'name',
        'username',
        'password',
        'email',
        'phone',
        'birth_date',
        'joined_at',
        'department_id',
        'job_level_id',
        'photo_path',
        'is_active',
        'password_reset_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'birth_date' => 'date:Y-m-d',
        'joined_at' => 'date:Y-m-d',
        'is_active' => 'boolean',
        'password_reset_at' => 'datetime',
        'password' => 'hashed',
    ];

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function jobLevel(): BelongsTo
    {
        return $this->belongsTo(JobLevel::class);
    }

    public function getPhotoUrlAttribute(): ?string
    {
        if (!$this->photo_path) {
            return null;
        }

        return Storage::disk('public')->url($this->photo_path);
    }

    public function defaultPasswordPlain(): string
    {
        if ($this->birth_date) {
            return Carbon::parse($this->birth_date)->format('dmY');
        }

        return '01011990';
    }

    public function hasPermission(string $permissionCode): bool
    {
        if ($this->hasRole('SUPER_ADMIN')) {
            return true;
        }

        $roles = $this->jobLevel?->roles?->where('is_active', true);
        if (! $roles || $roles->isEmpty()) {
            return false;
        }

        foreach ($roles as $role) {
            $permissions = $role->permissions;
            if (! $permissions) {
                continue;
            }

            if ($permissions->contains(fn ($perm) => $perm->code === $permissionCode)) {
                return true;
            }
        }

        return false;
    }

    public function hasRole(string $roleCode): bool
    {
        $roles = $this->jobLevel?->roles;
        if (! $roles) {
            return false;
        }

        return $roles
            ->where('is_active', true)
            ->contains(fn ($role) => strcasecmp($role->code, $roleCode) === 0);
    }
}