<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Attendance Threshold Model
 * 
 * PURPOSE: Define minimum attendance requirements for training completion
 * 
 * SCOPE:
 * - Can be set at training type level (applies to all trainings of that type)
 * - Can be set at specific training level (overrides type threshold)
 * 
 * ENFORCEMENT:
 * - strict: Blocks completion if threshold not met
 * - warning: Warns but allows completion
 * - advisory: Informational only
 */
class AttendanceThreshold extends Model
{
    protected $fillable = [
        'training_type_id',
        'training_id',
        'minimum_attendance_percentage',
        'minimum_sessions_attended',
        'is_active',
        'enforcement_level',
        'description',
        'created_by_user_id',
        'updated_by_user_id'
    ];

    protected $casts = [
        'training_type_id' => 'integer',
        'training_id' => 'integer',
        'minimum_attendance_percentage' => 'decimal:2',
        'minimum_sessions_attended' => 'integer',
        'is_active' => 'boolean'
    ];

    /**
     * Relationships
     */

    public function trainingType()
    {
        return $this->belongsTo(TrainingType::class);
    }

    public function training()
    {
        return $this->belongsTo(Training::class);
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

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeForTrainingType($query, int $trainingTypeId)
    {
        return $query->where('training_type_id', $trainingTypeId)
            ->whereNull('training_id');
    }

    public function scopeForTraining($query, int $trainingId)
    {
        return $query->where('training_id', $trainingId);
    }

    public function scopeStrict($query)
    {
        return $query->where('enforcement_level', 'strict');
    }

    /**
     * Business Logic
     */

    public function isStrict(): bool
    {
        return $this->enforcement_level === 'strict';
    }

    public function isWarning(): bool
    {
        return $this->enforcement_level === 'warning';
    }

    public function isAdvisory(): bool
    {
        return $this->enforcement_level === 'advisory';
    }

    public function appliesToTrainingType(): bool
    {
        return !empty($this->training_type_id) && empty($this->training_id);
    }

    public function appliesToSpecificTraining(): bool
    {
        return !empty($this->training_id);
    }

    /**
     * Check if threshold is met
     * 
     * @param float $attendancePercentage - Teacher's attendance percentage
     * @param int $sessionsAttended - Number of sessions attended
     * @return bool
     */
    public function isMet(float $attendancePercentage, int $sessionsAttended): bool
    {
        $percentageMet = $attendancePercentage >= $this->minimum_attendance_percentage;
        
        if ($this->minimum_sessions_attended) {
            $sessionsMet = $sessionsAttended >= $this->minimum_sessions_attended;
            return $percentageMet && $sessionsMet;
        }
        
        return $percentageMet;
    }

    /**
     * Validation: Cannot have both training_type_id and training_id
     */
    protected static function boot()
    {
        parent::boot();
        
        static::saving(function ($threshold) {
            if (!empty($threshold->training_type_id) && !empty($threshold->training_id)) {
                throw new \InvalidArgumentException('AttendanceThreshold cannot have both training_type_id and training_id. Choose one.');
            }
            
            if (empty($threshold->training_type_id) && empty($threshold->training_id)) {
                throw new \InvalidArgumentException('AttendanceThreshold must have either training_type_id or training_id.');
            }
        });
    }
}