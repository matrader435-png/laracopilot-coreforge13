<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * External Training Verification Model
 * 
 * PURPOSE: Record of verification actions for external training claims
 * 
 * CRITICAL RULES:
 * - One verification record per claim
 * - Two methods: email (primary), manual (fallback)
 * - Email verification: institutional contact responds to verification link
 * - Manual verification: requires justification and senior authority
 * - All verification attempts logged
 */
class ExternalTrainingVerification extends Model
{
    protected $fillable = [
        'external_training_claim_id',
        'verification_method',
        'verification_token',
        'verification_link',
        'verification_email_sent_at',
        'verification_link_expires_at',
        'responder_email',
        'responder_ip',
        'verified_at',
        'manual_verification_reason',
        'supporting_documents',
        'verification_decision',
        'verification_notes',
        'verified_by_user_id'
    ];

    protected $casts = [
        'external_training_claim_id' => 'integer',
        'verification_email_sent_at' => 'datetime',
        'verification_link_expires_at' => 'datetime',
        'verified_at' => 'datetime'
    ];

    /**
     * Relationships
     */

    public function externalTrainingClaim()
    {
        return $this->belongsTo(ExternalTrainingClaim::class);
    }

    public function verifiedBy()
    {
        return $this->belongsTo(User::class, 'verified_by_user_id');
    }

    /**
     * Query Scopes
     */

    public function scopeEmailVerification($query)
    {
        return $query->where('verification_method', 'email');
    }

    public function scopeManualVerification($query)
    {
        return $query->where('verification_method', 'manual');
    }

    public function scopeApproved($query)
    {
        return $query->where('verification_decision', 'approved');
    }

    public function scopeRejected($query)
    {
        return $query->where('verification_decision', 'rejected');
    }

    public function scopeExpired($query)
    {
        return $query->where('verification_method', 'email')
            ->where('verification_link_expires_at', '<', now())
            ->whereNull('verified_at');
    }

    /**
     * Business Logic
     */

    public function isEmailVerification(): bool
    {
        return $this->verification_method === 'email';
    }

    public function isManualVerification(): bool
    {
        return $this->verification_method === 'manual';
    }

    public function isApproved(): bool
    {
        return $this->verification_decision === 'approved';
    }

    public function isRejected(): bool
    {
        return $this->verification_decision === 'rejected';
    }

    public function isVerified(): bool
    {
        return !empty($this->verified_at);
    }

    public function isExpired(): bool
    {
        return $this->isEmailVerification() 
            && $this->verification_link_expires_at < now() 
            && !$this->isVerified();
    }

    public function isAwaitingResponse(): bool
    {
        return $this->isEmailVerification() 
            && !$this->isVerified() 
            && !$this->isExpired();
    }

    /**
     * Generate verification token
     */
    public static function generateToken(): string
    {
        return bin2hex(random_bytes(32));
    }

    /**
     * Calculate token expiry (default: 7 days)
     */
    public static function calculateExpiry(int $days = 7): \DateTime
    {
        return now()->addDays($days);
    }

    /**
     * Get days until expiry
     */
    public function getDaysUntilExpiry(): int
    {
        if (!$this->isEmailVerification() || $this->isVerified()) {
            return 0;
        }

        $now = now()->startOfDay();
        $expiry = \Carbon\Carbon::parse($this->verification_link_expires_at)->startOfDay();
        return $now->diffInDays($expiry, false);
    }
}