<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Credit Adjustment Request Model
 * 
 * PURPOSE: Manual credit corrections with dual approval
 * 
 * CRITICAL RULES:
 * - No direct ledger write without approval
 * - Approved adjustments generate new ledger entry
 * - Dual approval enforced (requester ≠ approver)
 * - Self-approval FORBIDDEN
 * - All rejections logged
 */
class CreditAdjustmentRequest extends Model
{
    protected $fillable = [
        'teacher_id',
        'requested_credit_hours',
        'adjustment_type',
        'reason',
        'supporting_documents',
        'requested_by_user_id',
        'requested_at',
        'approval_status',
        'approved_by_user_id',
        'decided_at',
        'decision_remarks',
        'credit_ledger_id'
    ];

    protected $casts = [
        'teacher_id' => 'integer',
        'requested_credit_hours' => 'decimal:2',
        'requested_at' => 'datetime',
        'decided_at' => 'datetime',
        'credit_ledger_id' => 'integer'
    ];

    /**
     * Relationships
     */

    public function teacher()
    {
        return $this->belongsTo(Teacher::class);
    }

    public function requestedBy()
    {
        return $this->belongsTo(User::class, 'requested_by_user_id');
    }

    public function approvedBy()
    {
        return $this->belongsTo(User::class, 'approved_by_user_id');
    }

    public function creditLedger()
    {
        return $this->belongsTo(CreditLedger::class);
    }

    /**
     * Query Scopes
     */

    public function scopePending($query)
    {
        return $query->where('approval_status', 'pending');
    }

    public function scopeApproved($query)
    {
        return $query->where('approval_status', 'approved');
    }

    public function scopeRejected($query)
    {
        return $query->where('approval_status', 'rejected');
    }

    public function scopeAdditions($query)
    {
        return $query->where('adjustment_type', 'add');
    }

    public function scopeDeductions($query)
    {
        return $query->where('adjustment_type', 'deduct');
    }

    /**
     * Business Logic
     */

    public function isPending(): bool
    {
        return $this->approval_status === 'pending';
    }

    public function isApproved(): bool
    {
        return $this->approval_status === 'approved';
    }

    public function isRejected(): bool
    {
        return $this->approval_status === 'rejected';
    }

    public function isAddition(): bool
    {
        return $this->adjustment_type === 'add';
    }

    public function isDeduction(): bool
    {
        return $this->adjustment_type === 'deduct';
    }

    public function hasDecision(): bool
    {
        return !$this->isPending();
    }

    public function hasLedgerEntry(): bool
    {
        return !empty($this->credit_ledger_id);
    }

    /**
     * Prevent modification after decision
     */
    protected static function boot()
    {
        parent::boot();
        
        static::updating(function ($request) {
            if ($request->hasDecision() && $request->isDirty(['requested_credit_hours', 'adjustment_type', 'reason'])) {
                throw new \LogicException('Cannot modify adjustment request after approval/rejection.');
            }
        });
        
        static::deleting(function ($request) {
            if ($request->hasDecision()) {
                throw new \LogicException('Cannot delete adjustment request with decision. Audit trail required.');
            }
        });
    }
}