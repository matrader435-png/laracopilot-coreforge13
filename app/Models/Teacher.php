<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

/**
 * Teacher Model
 * 
 * PURPOSE: Professional identity and lifecycle management
 * 
 * CRITICAL RULES (SRS 3.4, 4.2):
 * - Teacher ≠ User (separate entity)
 * - Teacher may exist without User account
 * - User deletion does NOT affect Teacher
 * - Professional data ONLY (no training/credit/promotion decisions)
 * 
 * IMMUTABLE FIELDS:
 * - agpr_number (globally unique, cannot change)
 * - date_of_birth
 * - initial_cadre
 * 
 * VERSIONED FIELDS (tracked in teacher_history):
 * - current_designation
 * - current_cadre
 * - current_bps
 * - current_school_id
 * - employment_status
 */
class Teacher extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        // Mutable personal data
        'full_name',
        'father_name',
        'mother_name',
        'gender',
        'contact_number',
        'emergency_contact',
        'address',
        
        // Current professional status (versionable)
        'current_designation',
        'current_cadre',
        'current_bps',
        'current_school_id',
        'employment_status',
        
        // Service dates
        'current_posting_date',
        'retirement_date',
        'actual_retirement_date',
        
        // Qualifications summary
        'highest_qualification',
        'professional_qualification',
        
        // Optional user linkage
        'user_id',
        
        // Metadata
        'remarks',
        'created_by',
        'updated_by'
    ];

    /**
     * CRITICAL: Fields NOT in $fillable (immutable)
     * - agpr_number (set only on creation)
     * - date_of_birth (set only on creation)
     * - initial_cadre (set only on creation)
     * - date_of_joining (set only on creation)
     * - cnic (set only on creation)
     */

    protected $hidden = [];

    protected $casts = [
        'date_of_birth' => 'date',
        'date_of_joining' => 'date',
        'current_posting_date' => 'date',
        'retirement_date' => 'date',
        'actual_retirement_date' => 'date',
        'current_bps' => 'integer',
        'deleted_at' => 'datetime'
    ];

    /**
     * Relationships
     */

    /**
     * Optional User account linkage
     * Teacher may exist without User
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Current school posting
     */
    public function currentSchool()
    {
        return $this->belongsTo(HierarchyUnit::class, 'current_school_id');
    }

    /**
     * Professional history (all changes)
     */
    public function history()
    {
        return $this->hasMany(TeacherHistory::class)
            ->orderBy('effective_date', 'desc');
    }

    /**
     * Academic and professional qualifications
     */
    public function qualifications()
    {
        return $this->hasMany(TeacherQualification::class);
    }

    /**
     * User who created this record
     */
    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * User who last updated this record
     */
    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Business Logic Methods
     */

    /**
     * Check if teacher has system user account
     */
    public function hasUserAccount(): bool
    {
        return $this->user_id !== null && $this->user()->exists();
    }

    /**
     * Check if teacher is currently active
     */
    public function isActive(): bool
    {
        return $this->employment_status === 'active';
    }

    /**
     * Check if teacher is retired
     */
    public function isRetired(): bool
    {
        return $this->employment_status === 'retired';
    }

    /**
     * Check if teacher is on deputation
     */
    public function isOnDeputation(): bool
    {
        return $this->employment_status === 'deputation';
    }

    /**
     * Calculate years of service
     */
    public function getYearsOfService(): float
    {
        $endDate = $this->actual_retirement_date ?? now();
        return $this->date_of_joining->diffInYears($endDate, true);
    }

    /**
     * Calculate months until retirement
     */
    public function getMonthsUntilRetirement(): ?int
    {
        if ($this->isRetired() || !$this->retirement_date) {
            return null;
        }
        
        return now()->diffInMonths($this->retirement_date, false);
    }

    /**
     * Get latest history record
     */
    public function getLatestHistoryRecord()
    {
        return $this->history()->first();
    }

    /**
     * Get verified qualifications only
     */
    public function verifiedQualifications()
    {
        return $this->qualifications()->where('is_verified', true);
    }

    /**
     * Query Scopes
     */

    public function scopeActive($query)
    {
        return $query->where('employment_status', 'active');
    }

    public function scopeRetired($query)
    {
        return $query->where('employment_status', 'retired');
    }

    public function scopeInSchool($query, int $schoolId)
    {
        return $query->where('current_school_id', $schoolId);
    }

    public function scopeWithCadre($query, string $cadre)
    {
        return $query->where('current_cadre', $cadre);
    }

    public function scopeWithBPS($query, int $bps)
    {
        return $query->where('current_bps', $bps);
    }

    public function scopeJoinedBetween($query, $startDate, $endDate)
    {
        return $query->whereBetween('date_of_joining', [$startDate, $endDate]);
    }

    public function scopeRetiringWithin($query, int $months)
    {
        $futureDate = now()->addMonths($months);
        return $query->where('employment_status', 'active')
            ->whereNotNull('retirement_date')
            ->where('retirement_date', '<=', $futureDate)
            ->where('retirement_date', '>=', now());
    }

    /**
     * Model Events
     */

    protected static function booted()
    {
        // Prevent updates to immutable fields
        static::updating(function ($teacher) {
            $immutableFields = ['agpr_number', 'date_of_birth', 'initial_cadre', 'date_of_joining', 'cnic'];
            
            foreach ($immutableFields as $field) {
                if ($teacher->isDirty($field)) {
                    // Log violation
                    \Log::error("IMMUTABILITY VIOLATION: Attempted to change {$field} for teacher {$teacher->id}", [
                        'teacher_id' => $teacher->id,
                        'agpr_number' => $teacher->agpr_number,
                        'field' => $field,
                        'old_value' => $teacher->getOriginal($field),
                        'new_value' => $teacher->getAttribute($field),
                        'user_id' => auth()->id()
                    ]);
                    
                    // Restore original value
                    $teacher->setAttribute($field, $teacher->getOriginal($field));
                }
            }
        });
    }

    /**
     * Accessors & Mutators
     */

    public function getFullNameWithAgprAttribute(): string
    {
        return "{$this->full_name} ({$this->agpr_number})";
    }

    public function getAgeAttribute(): int
    {
        return $this->date_of_birth->age;
    }
}