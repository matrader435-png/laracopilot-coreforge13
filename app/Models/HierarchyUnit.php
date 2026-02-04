<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class HierarchyUnit extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'code',
        'name',
        'type',
        'level',
        'parent_id',
        'path',
        'address',
        'contact_phone',
        'contact_email',
        'is_active'
    ];

    protected $casts = [
        'level' => 'integer',
        'is_active' => 'boolean'
    ];

    public function parent()
    {
        return $this->belongsTo(HierarchyUnit::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(HierarchyUnit::class, 'parent_id');
    }

    public function users()
    {
        return $this->belongsToMany(User::class, 'user_hierarchy_assignments')
            ->withPivot(['role_id', 'scope_type', 'scope_metadata', 'is_active'])
            ->withTimestamps();
    }

    /**
     * Get all descendants using ltree
     */
    public function descendants()
    {
        return static::where('path', '<@', $this->path)
            ->where('id', '!=', $this->id);
    }

    /**
     * Get all ancestors using ltree
     */
    public function ancestors()
    {
        return static::where('path', '@>', $this->path)
            ->where('id', '!=', $this->id);
    }

    /**
     * Check if this unit is ancestor of another
     */
    public function isAncestorOf(HierarchyUnit $other): bool
    {
        return DB::selectOne(
            "SELECT ? <@ ? as is_ancestor",
            [$other->path, $this->path]
        )->is_ancestor;
    }

    /**
     * Check if this unit is descendant of another
     */
    public function isDescendantOf(HierarchyUnit $other): bool
    {
        return $other->isAncestorOf($this);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeByType($query, string $type)
    {
        return $query->where('type', $type);
    }

    public function scopeByLevel($query, int $level)
    {
        return $query->where('level', $level);
    }

    /**
     * Auto-generate ltree path before saving
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            if ($model->parent_id) {
                $parent = static::find($model->parent_id);
                $model->path = $parent->path . '.' . $model->code;
                $model->level = $parent->level + 1;
            } else {
                $model->path = $model->code;
                $model->level = 0;
            }
        });
    }
}