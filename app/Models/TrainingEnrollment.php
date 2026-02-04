<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Training Enrollment Model
 * 
 * PURPOSE: Track teacher enrollment in training schedules
 * 
 * CRITICAL:
 * - Links teacher to specific schedule (not just training)
 * - Enrollment workflow (pending → approved → completed)
 * - Completion tracking
 * - Certificate issuance
 * 
 * READ-ONLY FIELDS (updated by other modules):
 * - sessions_attended (Module 8 - Attendance)
 * - assessment_score (Module 9 - Assessment)
 * - credit_hours_earned (Module 7 - Credit Ledger)
 */
class TrainingEnrollment extends Model
{
    protected $fillable = [
        'teacher_id',
        'training_schedule_id',
        'enrollment_type',
        'enrollment_date',
        'enrollment_status',
        'approved_by',
        'approved_at',
        'rejection_reason',
        'withdrawal_reason',
        'completion_status',
        'completion_date',
        'completion_percentage',
        'certificate_issued',
        'certificate_number',
        'certificate_issue_date',
        'total_sessions',
        'teacher_feedback',
        'rating',
        'enrolled_by_user_id'
    ];

    protected $casts = [
        'teacher_id' => 'integer',
        'training_schedule_id' => 'integer',
        'enrollment_date' => 'date',
        'approved_at' => 'datetime',
        'completion_date' => 'date',
        'completion_percentage' => 'decimal:2',
        'certificate_issued' => 'boolean',
        'certificate_issue_date' => 'date',
        'sessions_attended' => 'integer',
        'total_sessions' => 'integer',
        'attendance_percentage' => 'decimal:2',
        'assessment_score' => 'decimal:2',
        'credit_hours_earned' => 'decimal:2',
        'rating' => 'integer'
    ];

    /**
     * Relationships
     */

    public function teacher()
    {
        return $this->belongsTo(Teacher::class);
    }

    public function trainingSchedule()
    {
        return $this->belongsTo(TrainingSchedule::class);
    }

    public function approvedByUser()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function enrolledByUser()
    {
        return $this->belongsTo(User::class, 'enrolled_by_user_id');
    }

    /**
     * Query Scopes
     */

    public function scopePending($query)
    {
        return $query->where('enrollment_status', 'pending');
    }

    public function scopeApproved($query)
    {
        return $query->where('enrollment_status', 'approved');
    }

    public function scopeCompleted($query)
    {
        return $query->where('enrollment_status', 'completed');
    }

    public function scopeForTeacher($query, int $teacherId)
    {
        return $query->where('teacher_id', $teacherId);
    }

    public function scopeForSchedule($query, int $scheduleId)
    {
        return $query->where('training_schedule_id', $scheduleId);
    }

    /**
     * Business Logic
     */

    public function isPending(): bool
    {
        return $this->enrollment_status === 'pending';
    }

    public function isApproved(): bool
    {
        return $this->enrollment_status === 'approved';
    }

    public function isCompleted(): bool
    {
        return $this->enrollment_status === 'completed';
    }

    public function hasCompletedTraining(): bool
    {
        return $this->completion_status === 'completed';
    }

    public function hasCertificate(): bool
    {
        return $this->certificate_issued;
    }

    public function canWithdraw(): bool
    {
        return in_array($this->enrollment_status, ['pending', 'approved']);
    }
}