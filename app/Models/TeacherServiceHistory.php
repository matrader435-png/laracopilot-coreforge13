<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Teacher Service History Model
 * 
 * PURPOSE: Track service timeline events
 * 
 * RULES:
 * - Append-only (no updates)
 * - No deletes
 * - Immutable records
 */
class TeacherServiceHistory extends Model
{
    protected $table = 'teacher_service_history';

    /**
     * CRITICAL: No mass assignment
     * Records created through TeacherService only
     */
    protected $fillable = [];
    protected $guarded = ['id'];

    protected $casts = [
        'event_date' => 'date',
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
            \Log::error('IMMUTABILITY VIOLATION: Attempted to update teacher_service_history', [
                'id' => $history->id,
                'teacher_id' => $history->teacher_id,
                'user_id' => auth()->id()
            ]);
            return false;
        });

        static::deleting(function ($history) {
            \Log::error('IMMUTABILITY VIOLATION: Attempted to delete teacher_service_history', [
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

    public function scopeOfType($query, string $eventType)
    {
        return $query->where('event_type', $eventType);
    }

    public function scopeAfterDate($query, $date)
    {
        return $query->where('event_date', '>=', $date);
    }
}