<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * External Training Claim Model
 * 
 * PURPOSE: Teacher-submitted external training claims requiring verification
 * 
 * CRITICAL RULES:
 * - External training = claim, not fact (until verified)
 * - Teachers can only submit their own claims
 * - Claims immutable after decision (verified/rejected)
 * - Verification required before credit generation
 * - Status flow: submitted → verified/rejected
 */
class ExternalTrainingClaim extends Model
{
    protected $fillable = [
        'teacher_id',
        'training_title',
        'provider_name',
        'provider_email',
        'provider_domain',
        'contact_hours',
        'completion_date',
        'start_date',
        'certificate_path',
        'description',
        'submitted_by_user_id',
        'submitted_at',
        'status',
        'rejection_reason',
        'decided_by_user_id',
        'decided_at',
        'credit_ledger_id'
    ];

    protected $casts = [
        'teacher_id' => 'integer',
        'contact_hours' => 'decimal:2',
        'completion_date' => 'date',
        'start_date' => 'date',
        'submitted_at' => 'datetime',
        'decided_at' => 'datetime'
    ];

    /**
     * Relationships
     */

    public function teacher()
    {
        return $this->belongsTo(Teacher::class);
    }

    public function submittedBy()
    {
        return $this->belongsTo(User::class, 'submitted_by_user_id');
    }

    public function decidedBy()
    {
        return $this->belongsTo(User::class, 'decided_by_user_id');
    }

    public function verification()
    {
        return $this->hasOne(ExternalTrainingVerification::class);
    }

    public function creditLedger()
    {
        return $this->belongsTo(CreditLedger::class);
    }

    /**
     * Query Scopes
     */

    public function scopeSubmitted($query)
    {
        return $query->where('status', 'submitted');
    }

    public function scopeVerified($query)
    {
        return $query->where('status', 'verified');
    }

    public function scopeRejected($query)
    {
        return $query->where('status', 'rejected');
    }

    public function scopePending($query)
    {
        return $query->where('status', 'submitted');
    }

    /**
     * Business Logic
     */

    public function isSubmitted(): bool
    {
        return $this->status === 'submitted';
    }

    public function isVerified(): bool
    {
        return $this->status === 'verified';
    }

    public function isRejected(): bool
    {
        return $this->status === 'rejected';
    }

    public function hasDecision(): bool
    {
        return in_array($this->status, ['verified', 'rejected']);
    }

    public function hasVerification(): bool
    {
        return $this->verification !== null;
    }

    public function hasCredits(): bool
    {
        return !empty($this->credit_ledger_id);
    }

    public function hasCertificate(): bool
    {
        return !empty($this->certificate_path);
    }

    /**
     * Calculate equivalent credit hours
     * 
     * FORMULA: 16 contact hours = 1 credit hour
     */
    public function calculateCreditHours(): float
    {
        return round($this->contact_hours / 16, 2);
    }

    /**
     * Extract domain from provider email
     */
    public static function extractDomain(string $email): string
    {
        $parts = explode('@', $email);
        return isset($parts[1]) ? strtolower($parts[1]) : '';
    }

    /**
     * Prevent modification after decision
     */
    protected static function boot()
    {
        parent::boot();
        
        static::updating(function ($claim) {
            if ($claim->hasDecision() && $claim->isDirty(['training_title', 'provider_name', 'provider_email', 'contact_hours', 'completion_date'])) {
                throw new \LogicException('Cannot modify external training claim after verification decision.');
            }
        });
        
        static::deleting(function ($claim) {
            if ($claim->hasDecision()) {
                throw new \LogicException('Cannot delete external training claim with decision. Audit trail required.');
            }
        });
    }
}