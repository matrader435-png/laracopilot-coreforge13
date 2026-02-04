<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Assessment Result Model
 * 
 * PURPOSE: Store teacher assessment outcomes
 * 
 * CRITICAL RULES:
 * - One result per teacher per assessment per attempt
 * - Results become read-only after lock
 * - Locked results cannot be modified
 * - No score changes after lock
 * - Corrections require new assessment cycle
 */
class AssessmentResult extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'assessment_id',
        'teacher_id',
        'score',
        'result_status',
        'evaluated_by_user_id',
        'evaluated_at',
        'evaluator_remarks',
        'submitted_at',
        'attempt_number',
        'is_locked',
        'locked_at',
        'locked_by_user_id',
        'lock_reason'
    ];

    protected $casts = [
        'assessment_id' => 'integer',
        'teacher_id' => 'integer',
        'score' => 'decimal:2',
        'evaluated_at' => 'datetime',
        'submitted_at' => 'datetime',
        'attempt_number' => 'integer',
        'is_locked' => 'boolean',
        'locked_at' => 'datetime',
        'deleted_at' => 'datetime'
    ];

    /**
     * Relationships
     */

    public function assessment()
    {
        return $this->belongsTo(Assessment::class);
    }

    public function teacher()
    {
        return $this->belongsTo(Teacher::class);
    }

    public function evaluatedBy()
    {
        return $this->belongsTo(User::class, 'evaluated_by_user_id');
    }

    public function lockedBy()
    {
        return $this->belongsTo(User::class, 'locked_by_user_id');
    }

    public function evidence()
    {
        return $this->hasMany(AssessmentEvidence::class);
    }

    public function currentEvidence()
    {
        return $this->hasMany(AssessmentEvidence::class)->where('is_current_version', true);
    }

    /**
     * Query Scopes
     */

    public function scopePending($query)
    {
        return $query->where('result_status', 'pending');
    }

    public function scopePassed($query)
    {
        return $query->where('result_status', 'pass');
    }

    public function scopeFailed($query)
    {
        return $query->where('result_status', 'fail');
    }

    public function scopeEvaluated($query)
    {
        return $query->whereNotNull('evaluated_at');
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

    public function isPending(): bool
    {
        return $this->result_status === 'pending';
    }

    public function isPassed(): bool
    {
        return $this->result_status === 'pass';
    }

    public function isFailed(): bool
    {
        return $this->result_status === 'fail';
    }

    public function isIncomplete(): bool
    {
        return $this->result_status === 'incomplete';
    }

    public function isEvaluated(): bool
    {
        return !empty($this->evaluated_at);
    }

    public function isLocked(): bool
    {
        return $this->is_locked;
    }

    public function canModify(): bool
    {
        return !$this->is_locked;
    }

    public function canAddEvidence(): bool
    {
        return !$this->is_locked;
    }

    public function hasEvidence(): bool
    {
        return $this->evidence()->exists();
    }

    /**
     * Determine pass/fail based on score
     */
    public function determineStatus(): string
    {
        if ($this->score === null) {
            return 'pending';
        }

        if ($this->assessment->hasPassingScore($this->score)) {
            return 'pass';
        }

        return 'fail';
    }

    /**
     * Prevent modification if locked
     */
    protected static function boot()
    {
        parent::boot();
        
        static::updating(function ($result) {
            if ($result->is_locked && $result->isDirty(['score', 'result_status', 'evaluated_by_user_id'])) {
                throw new \LogicException('Cannot modify locked assessment result. Results are read-only after lock.');
            }
        });
        
        static::deleting(function ($result) {
            if ($result->is_locked) {
                throw new \LogicException('Cannot delete locked assessment result.');
            }
        });
    }
}