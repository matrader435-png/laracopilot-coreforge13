<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Training Model
 * 
 * PURPOSE: Official training program
 * 
 * SRS 4.3: Training Management
 * SRS 4.3A: Mandatory classification via training_type_id
 * 
 * CRITICAL RULES:
 * - training_type_id is MANDATORY (cannot be null)
 * - training_code is system-generated, unique
 * - Published trainings require approval
 * - Soft delete only (no hard delete)
 * 
 * DOES NOT INCLUDE:
 * - Attendance (Module 8)
 * - Assessment (Module 9)
 * - Credit calculations (Module 7)
 */
class Training extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'training_code',
        'title',
        'description',
        'training_type_id',
        'provider_type',
        'provider_name',
        'accreditation_status',
        'accreditation_body',
        'npst_mapping',
        'mode',
        'total_contact_hours',
        'validity_years',
        'target_cadres',
        'max_participants',
        'learning_objectives',
        'expected_outcomes',
        'prerequisites',
        'status',
        'created_by_user_id',
        'updated_by_user_id'
    ];

    protected $casts = [
        'training_type_id' => 'integer',
        'total_contact_hours' => 'integer',
        'credit_hour_equivalence' => 'decimal:2',
        'validity_years' => 'integer',
        'max_participants' => 'integer',
        'target_cadres' => 'array',
        'approved_at' => 'datetime',
        'deleted_at' => 'datetime'
    ];

    /**
     * Relationships
     */

    public function trainingType()
    {
        return $this->belongsTo(TrainingType::class);
    }

    public function schedules()
    {
        return $this->hasMany(TrainingSchedule::class);
    }

    public function resources()
    {
        return $this->hasMany(TrainingResource::class);
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }

    public function approvedBy()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * Query Scopes
     */

    public function scopePublished($query)
    {
        return $query->where('status', 'published');
    }

    public function scopeApproved($query)
    {
        return $query->where('status', 'approved');
    }

    public function scopeDraft($query)
    {
        return $query->where('status', 'draft');
    }

    public function scopeByType($query, int $trainingTypeId)
    {
        return $query->where('training_type_id', $trainingTypeId);
    }

    public function scopeInternal($query)
    {
        return $query->where('provider_type', 'internal');
    }

    public function scopeExternal($query)
    {
        return $query->where('provider_type', 'external');
    }

    /**
     * Business Logic
     */

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function isPublished(): bool
    {
        return $this->status === 'published';
    }

    public function isApproved(): bool
    {
        return in_array($this->status, ['approved', 'published']);
    }

    public function canBePublished(): bool
    {
        return $this->status === 'approved';
    }

    public function isMandatory(): bool
    {
        return $this->trainingType?->is_mandatory ?? false;
    }

    public function hasSchedules(): bool
    {
        return $this->schedules()->exists();
    }

    /**
     * Generate unique training code
     */
    public static function generateTrainingCode(): string
    {
        $year = now()->year;
        $lastTraining = self::where('training_code', 'like', "TRN-{$year}-%")
            ->orderBy('training_code', 'desc')
            ->first();
        
        if ($lastTraining) {
            $lastNumber = (int) substr($lastTraining->training_code, -3);
            $nextNumber = $lastNumber + 1;
        } else {
            $nextNumber = 1;
        }
        
        return sprintf('TRN-%d-%03d', $year, $nextNumber);
    }
}