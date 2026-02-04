<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Role extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'code',
        'name',
        'official_title',
        'description',
        'hierarchy_level',
        'max_count',
        'is_system_role',
        'is_active'
    ];

    protected $casts = [
        'hierarchy_level' => 'integer',
        'max_count' => 'integer',
        'is_system_role' => 'boolean',
        'is_active' => 'boolean'
    ];

    public function permissions()
    {
        return $this->belongsToMany(Permission::class, 'role_permission')
            ->withPivot('is_granted')
            ->withTimestamps();
    }

    public function users()
    {
        return $this->belongsToMany(User::class, 'user_role')
            ->withPivot(['assigned_by', 'valid_from', 'valid_to', 'is_active'])
            ->withTimestamps();
    }

    public function hasPermission(string $permissionCode): bool
    {
        return $this->permissions()
            ->where('permissions.code', $permissionCode)
            ->where('role_permission.is_granted', true)
            ->exists();
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeByLevel($query, int $level)
    {
        return $query->where('hierarchy_level', $level);
    }
}