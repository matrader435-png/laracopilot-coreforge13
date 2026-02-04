<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Teacher Designation History Model
 * 
 * PURPOSE: Track designation/cadre/BPS changes
 * 
 * RULES:
 * - Append-only (no updates)
 * - No deletes
 * - Immutable records
 */
class TeacherDesignationHistory extends Model
{
    protected $table = 'teacher_designation_history';

    protected $fillable = [];
    protected $guarded = ['id'];

    protected $casts = [
        'previous_bps' => 'integer',
        'new_bps' => 'integer',
        'effective_date' => 'date',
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
            \Log::error('IMMUTABILITY VIOLATION: Attempted to update teacher_designation_history', [
                'id' => $history->id,
                'teacher_id' => $history->teacher_id,
                'user_id' => auth()->id()
            ]);
            return false;
        });

        static::deleting(function ($history) {
            \Log::error('IMMUTABILITY VIOLATION: Attempted to delete teacher_designation_history', [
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

    public function scopePromotions($query)
    {
        return $query->whereColumn('new_bps', '>', 'previous_bps');
    }

    public function scopeEffectiveAfter($query, $date)
    {
        return $query->where('effective_date', '>=', $date);
    }
}