<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Training Trainer Pivot Model
 * 
 * PURPOSE: Link trainers to training programs
 * 
 * CRITICAL RULES:
 * - Only users with Master Trainer role may be assigned
 * - Validated before assignment
 * - Assignment is auditable
 */
class TrainingTrainer extends Model
{
    protected $fillable = [
        'training_id',
        'trainer_user_id',
        'role',
        'specialization',
        'responsibilities',
        'is_active',
        'assigned_by_user_id',
        'assigned_at'
    ];

    protected $casts = [
        'training_id' => 'integer',
        'trainer_user_id' => 'integer',
        'is_active' => 'boolean',
        'assigned_at' => 'datetime'
    ];

    /**
     * Relationships
     */

    public function training()
    {
        return $this->belongsTo(Training::class);
    }

    public function trainer()
    {
        return $this->belongsTo(User::class, 'trainer_user_id');
    }

    public function assignedBy()
    {
        return $this->belongsTo(User::class, 'assigned_by_user_id');
    }

    /**
     * Query Scopes
     */

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeLeadTrainers($query)
    {
        return $query->where('role', 'lead');
    }

    public function scopeCoTrainers($query)
    {
        return $query->where('role', 'co_trainer');
    }

    /**
     * Business Logic
     */

    public function isLeadTrainer(): bool
    {
        return $this->role === 'lead';
    }

    public function isActive(): bool
    {
        return $this->is_active;
    }
}