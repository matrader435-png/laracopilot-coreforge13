<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Credit Ledger Model
 * 
 * PURPOSE: Immutable credit ledger (append-only)
 * 
 * CRITICAL RULES:
 * - Every credit event = new row
 * - No overwriting or deletion
 * - Totals derived by summation
 * - Expiry is date-based (auto-computed)
 * - Ledger = truth, balance = view
 * 
 * FORMULAS:
 * - credit_hours = contact_hours / 16
 * - expires_on = earned_on + 5 years
 * - status = auto-derivable by date
 */
class CreditLedger extends Model
{
    protected $table = 'credit_ledger';

    protected $fillable = [
        'teacher_id',
        'source_type',
        'source_reference_id',
        'contact_hours',
        'credit_hours',
        'earned_on',
        'expires_on',
        'status',
        'revoked_at',
        'revoked_by_user_id',
        'revocation_reason',
        'training_enrollment_id',
        'assessment_result_id',
        'created_by_user_id'
    ];

    protected $casts = [
        'teacher_id' => 'integer',
        'source_reference_id' => 'integer',
        'contact_hours' => 'decimal:2',
        'credit_hours' => 'decimal:2',
        'earned_on' => 'date',
        'expires_on' => 'date',
        'revoked_at' => 'datetime'
    ];

    /**
     * Relationships
     */

    public function teacher()
    {
        return $this->belongsTo(Teacher::class);
    }

    public function trainingEnrollment()
    {
        return $this->belongsTo(TrainingEnrollment::class);
    }

    public function assessmentResult()
    {
        return $this->belongsTo(AssessmentResult::class);
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function revokedBy()
    {
        return $this->belongsTo(User::class, 'revoked_by_user_id');
    }

    /**
     * Query Scopes
     */

    public function scopeValid($query)
    {
        return $query->where('status', 'valid')
            ->where('expires_on', '>=', now()->toDateString());
    }

    public function scopeExpired($query)
    {
        return $query->where('status', 'valid')
            ->where('expires_on', '<', now()->toDateString());
    }

    public function scopeRevoked($query)
    {
        return $query->where('status', 'revoked');
    }

    public function scopeFromTraining($query)
    {
        return $query->where('source_type', 'training');
    }

    public function scopeFromExternal($query)
    {
        return $query->where('source_type', 'external');
    }

    public function scopeFromAdjustment($query)
    {
        return $query->where('source_type', 'adjustment');
    }

    /**
     * Business Logic
     */

    public function isValid(): bool
    {
        return $this->status === 'valid' && !$this->isExpiredByDate();
    }

    public function isExpiredByDate(): bool
    {
        return $this->expires_on < now()->toDateString();
    }

    public function isRevoked(): bool
    {
        return $this->status === 'revoked';
    }

    public function isFromTraining(): bool
    {
        return $this->source_type === 'training';
    }

    public function isFromExternal(): bool
    {
        return $this->source_type === 'external';
    }

    public function isFromAdjustment(): bool
    {
        return $this->source_type === 'adjustment';
    }

    /**
     * Calculate credit hours from contact hours
     * 
     * FORMULA: 16 contact hours = 1 credit hour
     */
    public static function calculateCreditHours(float $contactHours): float
    {
        return round($contactHours / 16, 2);
    }

    /**
     * Calculate expiry date
     * 
     * FORMULA: earned_on + 5 years
     */
    public static function calculateExpiryDate(\DateTime $earnedOn): \DateTime
    {
        return (clone $earnedOn)->modify('+5 years');
    }

    /**
     * Get days until expiry
     */
    public function getDaysUntilExpiry(): int
    {
        $now = now()->startOfDay();
        $expiry = \Carbon\Carbon::parse($this->expires_on)->startOfDay();
        return $now->diffInDays($expiry, false);
    }

    /**
     * Check if expiring soon (within 90 days)
     */
    public function isExpiringSoon(): bool
    {
        $daysUntilExpiry = $this->getDaysUntilExpiry();
        return $daysUntilExpiry > 0 && $daysUntilExpiry <= 90;
    }

    /**
     * Prevent updates (immutable ledger)
     */
    public function update(array $attributes = [], array $options = [])
    {
        throw new \LogicException('Credit ledger entries are immutable. Create new entry for corrections.');
    }

    /**
     * Prevent deletion (immutable ledger)
     */
    public function delete()
    {
        throw new \LogicException('Credit ledger entries cannot be deleted. Use revocation for corrections.');
    }

    /**
     * Allow revocation only (soft delete alternative)
     */
    public function revoke(User $revokedBy, string $reason): bool
    {
        return $this->forceFill([
            'status' => 'revoked',
            'revoked_at' => now(),
            'revoked_by_user_id' => $revokedBy->id,
            'revocation_reason' => $reason
        ])->save();
    }
}