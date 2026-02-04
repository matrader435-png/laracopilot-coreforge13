<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Teacher School Posting History (LEDGER MODEL)
 * 
 * PURPOSE: Append-only ledger of school postings
 * 
 * CRITICAL RULES:
 * - Every posting change = new row
 * - Old rows NEVER modified
 * - Effective_to = NULL means currently active
 * - Only ONE active posting per teacher at any time
 * - No overlapping date ranges allowed
 * 
 * CURRENT STATE DERIVATION:
 * - teachers.current_school_id = school_id WHERE effective_to IS NULL
 * 
 * FORBIDDEN:
 * - Update existing rows
 * - Delete rows
 * - Direct updates to teachers.current_school_id
 */
class TeacherSchoolPostingHistory extends Model
{
    protected $table = 'teacher_school_posting_history';

    /**
     * CRITICAL: No mass assignment
     * Records created through TeacherService ONLY
     */
    protected $fillable = [];
    protected $guarded = ['id'];

    /**
     * Disable updated_at (append-only)
     */
    const UPDATED_AT = null;

    protected $casts = [
        'effective_from' => 'date',
        'effective_to' => 'date',
        'order_date' => 'date',
        'created_at' => 'datetime'
    ];

    /**
     * Relationships
     */

    public function teacher()
    {
        return $this->belongsTo(Teacher::class);
    }

    public function school()
    {
        return $this->belongsTo(HierarchyUnit::class, 'school_id');
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /**
     * Business Logic
     */

    /**
     * Check if this posting is currently active
     */
    public function isActive(): bool
    {
        return $this->effective_to === null;
    }

    /**
     * Check if posting was active on a specific date
     */
    public function wasActiveOn(\DateTime $date): bool
    {
        $checkDate = $date->format('Y-m-d');
        $from = $this->effective_from->format('Y-m-d');
        $to = $this->effective_to?->format('Y-m-d');

        if ($to === null) {
            // Still active
            return $checkDate >= $from;
        }

        return $checkDate >= $from && $checkDate <= $to;
    }

    /**
     * Enforce immutability at model level
     */
    protected static function booted()
    {
        // Block updates (CRITICAL)
        static::updating(function ($posting) {
            \Log::error('LEDGER VIOLATION: Attempted to update teacher_school_posting_history', [
                'id' => $posting->id,
                'teacher_id' => $posting->teacher_id,
                'user_id' => auth()->id(),
                'attempted_changes' => $posting->getDirty()
            ]);
            
            return false; // Block update
        });

        // Block hard deletes (CRITICAL)
        static::deleting(function ($posting) {
            \Log::error('LEDGER VIOLATION: Attempted to delete teacher_school_posting_history', [
                'id' => $posting->id,
                'teacher_id' => $posting->teacher_id,
                'user_id' => auth()->id()
            ]);
            
            return false; // Block delete
        });
    }

    /**
     * Query Scopes
     */

    /**
     * Get currently active posting
     */
    public function scopeActive($query)
    {
        return $query->whereNull('effective_to');
    }

    /**
     * Get postings active on specific date
     */
    public function scopeActiveOn($query, $date)
    {
        $dateString = $date instanceof \DateTime ? $date->format('Y-m-d') : $date;
        
        return $query->where('effective_from', '<=', $dateString)
            ->where(function($q) use ($dateString) {
                $q->whereNull('effective_to')
                  ->orWhere('effective_to', '>=', $dateString);
            });
    }

    /**
     * Get postings at specific school
     */
    public function scopeAtSchool($query, int $schoolId)
    {
        return $query->where('school_id', $schoolId);
    }

    /**
     * Get postings of specific type
     */
    public function scopeOfType($query, string $type)
    {
        return $query->where('posting_type', $type);
    }

    /**
     * Get posting history for teacher, ordered chronologically
     */
    public function scopeForTeacher($query, int $teacherId)
    {
        return $query->where('teacher_id', $teacherId)
            ->orderBy('effective_from', 'desc');
    }
}