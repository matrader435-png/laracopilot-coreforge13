<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Permission extends Model
{
    protected $fillable = [
        'code',
        'module',
        'action',
        'description',
        'requires_hierarchy_check',
        'is_system_permission',
        'is_active'
    ];

    protected $casts = [
        'requires_hierarchy_check' => 'boolean',
        'is_system_permission' => 'boolean',
        'is_active' => 'boolean'
    ];

    public function roles()
    {
        return $this->belongsToMany(Role::class, 'role_permission')
            ->withPivot('is_granted')
            ->withTimestamps();
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeByModule($query, string $module)
    {
        return $query->where('module', $module);
    }

    public function scopeRequiresHierarchy($query)
    {
        return $query->where('requires_hierarchy_check', true);
    }
}