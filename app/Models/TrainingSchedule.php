<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Training Schedule Model
 * 
 * PURPOSE: Time-bound execution instance of training program
 * 
 * SEPARATION:
 * - Training = the program
 * - TrainingSchedule = specific execution with dates
 * - Attendance = separate table (Module 8)
 * 
 * RULES:
 * - Multiple schedules per training allowed
 * - Each schedule has start/end dates, venue, trainers
 * - Enrollment capacity management
 * - Schedule can be cancelled
 */
class TrainingSchedule extends Model
{
    protected $fillable = [
        'training_id',
        'schedule_code',
        'batch_name',
        'start_date',
        'end_date',
        'session_times',
        'venue_name',
        'venue_school_id',
        'venue_address',
        'venue_city',
        'online_platform',
        'online_link',
        'meeting_id',
        'passcode',
        'trainer_ids',
        'trainer_notes',
        'enrolled_count',
        'max_capacity',
        'enrollment_status',
        'registration_start_date',
        'registration_end_date',
        'status',
        'cancellation_reason',
        'created_by_user_id',
        'updated_by_user_id'
    ];

    protected $casts = [
        'training_id' => 'integer',
        'start_date' => 'date',
        'end_date' => 'date',
        'registration_start_date' => 'date',
        'registration_end_date' => 'date',
        'session_times' => 'array',
        'trainer_ids' => 'array',
        'enrolled_count' => 'integer',
        'max_capacity' => 'integer'
    ];

    /**
     * Relationships
     */

    public function training()
    {
        return $this->belongsTo(Training::class);
    }

    public function venueSchool()
    {
        return $this->belongsTo(HierarchyUnit::class, 'venue_school_id');
    }

    public function enrollments()
    {
        return $this->hasMany(TrainingEnrollment::class);
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }

    /**
     * Query Scopes
     */

    public function scopeUpcoming($query)
    {
        return $query->where('start_date', '>', now())
            ->where('status', 'scheduled');
    }

    public function scopeOngoing($query)
    {
        return $query->where('start_date', '<=', now())
            ->where('end_date', '>=', now())
            ->where('status', 'ongoing');
    }

    public function scopeCompleted($query)
    {
        return $query->where('status', 'completed');
    }

    public function scopeOpenForEnrollment($query)
    {
        return $query->where('enrollment_status', 'open')
            ->where('status', 'scheduled');
    }

    /**
     * Business Logic
     */

    public function isUpcoming(): bool
    {
        return $this->start_date > now() && $this->status === 'scheduled';
    }

    public function isOngoing(): bool
    {
        return $this->status === 'ongoing';
    }

    public function isCompleted(): bool
    {
        return $this->status === 'completed';
    }

    public function isFull(): bool
    {
        return $this->max_capacity && $this->enrolled_count >= $this->max_capacity;
    }

    public function canEnroll(): bool
    {
        return $this->enrollment_status === 'open' && !$this->isFull();
    }

    public function getDurationInDays(): int
    {
        return $this->start_date->diffInDays($this->end_date) + 1;
    }

    /**
     * Generate unique schedule code
     */
    public static function generateScheduleCode(int $trainingId): string
    {
        $training = Training::find($trainingId);
        if (!$training) {
            throw new \InvalidArgumentException("Invalid training ID: {$trainingId}");
        }
        
        $lastSchedule = self::where('training_id', $trainingId)
            ->orderBy('schedule_code', 'desc')
            ->first();
        
        if ($lastSchedule && preg_match('/-SCH-(\d+)$/', $lastSchedule->schedule_code, $matches)) {
            $nextNumber = (int)$matches[1] + 1;
        } else {
            $nextNumber = 1;
        }
        
        return "{$training->training_code}-SCH-" . str_pad($nextNumber, 2, '0', STR_PAD_LEFT);
    }
}