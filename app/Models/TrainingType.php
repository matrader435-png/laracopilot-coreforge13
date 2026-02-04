<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Training Type Model
 * 
 * PURPOSE: Government-approved training classifications
 * 
 * SRS 4.3A: MANDATORY CLASSIFICATION
 * 
 * TYPES:
 * - MIP (Mandatory Induction Program)
 * - CPD_IE (CPD - Instructional Excellence)
 * - CPD_SL (CPD - Strategic Leadership)
 * - MT_CPD (Master Trainer CPD)
 * - EXT (External / Partner Training)
 * 
 * RULES:
 * - Master data (seeded, not user-created)
 * - Cannot be deleted if referenced by trainings
 * - Used for training classification
 */
class TrainingType extends Model
{
    protected $fillable = [
        'code',
        'name',
        'description',
        'is_mandatory',
        'default_credit_hours',
        'validity_years',
        'is_active',
        'sort_order'
    ];

    protected $casts = [
        'is_mandatory' => 'boolean',
        'is_active' => 'boolean',
        'default_credit_hours' => 'integer',
        'validity_years' => 'integer',
        'sort_order' => 'integer'
    ];

    /**
     * Relationships
     */

    public function trainings()
    {
        return $this->hasMany(Training::class);
    }

    /**
     * Query Scopes
     */

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeMandatory($query)
    {
        return $query->where('is_mandatory', true);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order');
    }

    /**
     * Business Logic
     */

    public function isMandatory(): bool
    {
        return $this->is_mandatory;
    }

    public function hasValidityPeriod(): bool
    {
        return $this->validity_years > 0;
    }
}