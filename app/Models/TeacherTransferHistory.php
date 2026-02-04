<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Teacher Transfer History Model
 * 
 * PURPOSE: Track school transfers
 * 
 * RULES:
 * - Append-only (no updates)
 * - No deletes
 * - Immutable records
 */
class TeacherTransferHistory extends Model
{
    protected $table = 'teacher_transfer_history';

    protected $fillable = [];
    protected $guarded = ['id'];

    protected $casts = [
        'transfer_date' => 'date',
        'joining_date' => 'date',
        'order_date' => 'date',
        'recorded_at' => 'datetime'
    ];

    /**
     * Relationships
     */

    public function teacher()
    {
        return $this->belongsTo(Teacher::class);
    }

    public function fromSchool()
    {
        return $this->belongsTo(HierarchyUnit::class, 'from_school_id');
    }

    public function toSchool()
    {
        return $this->belongsTo(HierarchyUnit::class, 'to_school_id');
    }

    public function recordedBy()
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /**
     * Enforce immutability
     */
    protected static function booted()
    {
        static::updating(function ($history) {
            \Log::error('IMMUTABILITY VIOLATION: Attempted to update teacher_transfer_history', [
                'id' => $history->id,
                'teacher_id' => $history->teacher_id,
                'user_id' => auth()->id()
            ]);
            return false;
        });

        static::deleting(function ($history) {
            \Log::error('IMMUTABILITY VIOLATION: Attempted to delete teacher_transfer_history', [
                'id' => $history->id,
                'teacher_id' => $history->teacher_id,
                'user_id' => auth()->id()
            ]);
            return false;
        });
    }

    /**
     * Query Scopes
     */

    public function scopeFromSchool($query, int $schoolId)
    {
        return $query->where('from_school_id', $schoolId);
    }

    public function scopeToSchool($query, int $schoolId)
    {
        return $query->where('to_school_id', $schoolId);
    }

    public function scopeAfterDate($query, $date)
    {
        return $query->where('transfer_date', '>=', $date);
    }
}