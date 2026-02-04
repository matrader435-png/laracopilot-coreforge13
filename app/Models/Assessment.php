<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Assessment Model
 * 
 * PURPOSE: Assessment definition per training
 * 
 * SEPARATION:
 * - Assessment = what is being measured (definition)
 * - AssessmentResult = teacher's outcome (result)
 * - AssessmentEvidence = supporting files/links (evidence)
 * 
 * CRITICAL RULES:
 * - Each training may have zero or one pre-assessment
 * - Each training may have zero or one post-assessment
 * - Cannot be modified after results exist
 */
class Assessment extends Model
{
    protected $fillable = [
        'training_id',
        'assessment_type',
        'title',
        'description',
        'instructions',
        'max_score',
        'passing_score',
        'is_active',
        'is_locked',
        'locked_at',
        'locked_by_user_id',
        'duration_minutes',
        'attempts_allowed',
        'grading_type',
        'created_by_user_id',
        'updated_by_user_id'
    ];

    protected $casts = [
        'training_id' => 'integer',
        'max_score' => 'decimal:2',
        'passing_score' => 'decimal:2',
        'is_active' => 'boolean',
        'is_locked' => 'boolean',
        'locked_at' => 'datetime',
        'duration_minutes' => 'integer',
        'attempts_allowed' => 'integer'
    ];

    /**
     * Relationships
     */

    public function training()
    {
        return $this->belongsTo(Training::class);
    }

    public function results()
    {
        return $this->hasMany(AssessmentResult::class);
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function lockedBy()
    {
        return $this->belongsTo(User::class, 'locked_by_user_id');
    }

    /**
     * Query Scopes
     */

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopePreAssessment($query)
    {
        return $query->where('assessment_type', 'pre');
    }

    public function scopePostAssessment($query)
    {
        return $query->where('assessment_type', 'post');
    }

    public function scopeLocked($query)
    {
        return $query->where('is_locked', true);
    }

    public function scopeUnlocked($query)
    {
        return $query->where('is_locked', false);
    }

    /**
     * Business Logic
     */

    public function isPreAssessment(): bool
    {
        return $this->assessment_type === 'pre';
    }

    public function isPostAssessment(): bool
    {
        return $this->assessment_type === 'post';
    }

    public function isLocked(): bool
    {
        return $this->is_locked;
    }

    public function canModify(): bool
    {
        return !$this->is_locked && !$this->hasResults();
    }

    public function hasResults(): bool
    {
        return $this->results()->exists();
    }

    public function isManualGrading(): bool
    {
        return $this->grading_type === 'manual';
    }

    public function isAutomaticGrading(): bool
    {
        return $this->grading_type === 'automatic';
    }

    public function hasPassingScore(float $score): bool
    {
        return $score >= $this->passing_score;
    }

    /**
     * Prevent modification if results exist
     */
    protected static function boot()
    {
        parent::boot();
        
        static::updating(function ($assessment) {
            if ($assessment->is_locked) {
                throw new \LogicException('Cannot modify locked assessment.');
            }
            
            if ($assessment->hasResults() && !$assessment->is_locked) {
                throw new \LogicException('Cannot modify assessment with existing results. Lock the assessment first.');
            }
        });
        
        static::deleting(function ($assessment) {
            if ($assessment->hasResults()) {
                throw new \LogicException('Cannot delete assessment with existing results.');
            }
        });
    }
}