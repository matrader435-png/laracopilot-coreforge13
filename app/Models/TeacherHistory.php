<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Teacher History Model
 * 
 * PURPOSE: Immutable version history of teacher professional changes
 * 
 * RULES:
 * - Append-only (no updates)
 * - No hard deletes
 * - Full audit trail
 */
class TeacherHistory extends Model
{
    /**
     * CRITICAL: No mass assignment allowed
     * Records must be created through TeacherService only
     */
    protected $fillable = [];

    protected $guarded = ['id'];

    protected $table = 'teacher_history';

    public $timestamps = true;

    protected $casts = [
        'effective_date' => 'date',
        'order_date' => 'date',
        'recorded_at' => 'datetime',
        'old_bps' => 'integer',
        'new_bps' => 'integer'
    ];

    /**
     * Relationships
     */

    public function teacher()
    {
        return $this->belongsTo(Teacher::class);
    }

    public function oldSchool()
    {
        return $this->belongsTo(HierarchyUnit::class, 'old_school_id');
    }

    public function newSchool()
    {
        return $this->belongsTo(HierarchyUnit::class, 'new_school_id');
    }

    public function changedBy()
    {
        return $this->belongsTo(User::class, 'changed_by');
    }

    /**
     * Model Events - Enforce immutability
     */
    protected static function booted()
    {
        // Prevent updates
        static::updating(function ($history) {
            \Log::error('IMMUTABILITY VIOLATION: Attempted to update teacher_history record', [
                'history_id' => $history->id,
                'teacher_id' => $history->teacher_id,
                'user_id' => auth()->id()
            ]);
            
            return false; // Block update
        });

        // Prevent hard deletes
        static::deleting(function ($history) {
            \Log::error('IMMUTABILITY VIOLATION: Attempted to delete teacher_history record', [
                'history_id' => $history->id,
                'teacher_id' => $history->teacher_id,
                'user_id' => auth()->id()
            ]);
            
            return false; // Block delete
        });
    }

    /**
     * Query Scopes
     */

    public function scopeOfType($query, string $changeType)
    {
        return $query->where('change_type', $changeType);
    }

    public function scopeEffectiveAfter($query, $date)
    {
        return $query->where('effective_date', '>=', $date);
    }

    public function scopeEffectiveBefore($query, $date)
    {
        return $query->where('effective_date', '<=', $date);
    }
}