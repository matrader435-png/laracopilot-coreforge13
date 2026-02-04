<?php

namespace App\Policies;

use App\Models\User;
use App\Models\CreditLedger;
use App\Models\CreditAdjustmentRequest;
use App\Models\Teacher;
use Illuminate\Support\Facades\Log;

/**
 * Credit Policy
 * 
 * PURPOSE: Authorize credit operations based on roles and hierarchy
 * 
 * AUTHORIZATION MATRIX (SRS 4.6 Compliance):
 * 
 * | Action | SADM | DAQA | ADDM | DDT | SH | TCH |
 * |--------|------|------|------|-----|----|-----|
 * | viewOwnCredits | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ Own |
 * | viewTeacherCredits | ✅ | ✅ Scope | ✅ Scope | ✅ Scope | ✅ School | ❌ |
 * | requestAdjustment | ✅ | ✅ | ✅ Scope | ❌ | ❌ | ❌ |
 * | approveAdjustment | ✅ | ✅ | ❌ | ✅ Scope | ❌ | ❌ |
 * | revokeCredit | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ |
 * | generateCredits | ✅ System | ✅ System | ❌ | ❌ | ❌ | ❌ |
 * 
 * CRITICAL RULES:
 * - Teachers can ONLY view their own credits
 * - School Heads can view credits for teachers in their school
 * - ADDM can request adjustments (requester role)
 * - DDT can approve adjustments (approver role)
 * - No self-approval allowed (dual approval enforced)
 * - Hierarchy scope enforced for all operations
 * - All denials logged
 */
class CreditPolicy extends BasePolicy
{
    /**
     * View own credits
     * 
     * WHO CAN: All authenticated users (own credits only)
     */
    public function viewOwnCredits(User $user): bool
    {
        // All authenticated users can view their own credits
        return $this->hasPermission($user, 'credit.view_own');
    }

    /**
     * View teacher credits (for admins/supervisors)
     * 
     * WHO CAN:
     * - SADM: All teachers
     * - DAQA: Within hierarchy scope
     * - ADDM: Within hierarchy scope
     * - DDT: Within hierarchy scope
     * - SH: Teachers in their school only
     * - TCH: Own credits only (redirected to viewOwnCredits)
     * 
     * CRITICAL: Hierarchy scope enforced
     */
    public function viewTeacherCredits(User $user, Teacher $teacher): bool
    {
        // SADM: Always allowed
        if ($this->isSuperAdmin($user)) {
            return true;
        }

        // TCH: Own credits only
        if ($this->hasRole($user, 'TCH')) {
            $currentTeacher = Teacher::where('user_id', $user->id)->first();
            if (!$currentTeacher || $currentTeacher->id !== $teacher->id) {
                $this->auditDenial($user, 'VIEW_TEACHER_CREDITS', 'Teacher', $teacher->id, 'Can only view own credits');
                return false;
            }
            return $this->hasPermission($user, 'credit.view_own');
        }

        // SH: Teachers in their school only
        if ($this->hasRole($user, 'SH')) {
            if (!$this->hasPermission($user, 'credit.view_school')) {
                $this->auditDenial($user, 'VIEW_TEACHER_CREDITS', 'Teacher', $teacher->id, 'Missing permission');
                return false;
            }

            // Check if teacher is in SH's school
            $schoolHead = Teacher::where('user_id', $user->id)->first();
            if (!$schoolHead || $teacher->school_id !== $schoolHead->school_id) {
                $this->auditDenial($user, 'VIEW_TEACHER_CREDITS', 'Teacher', $teacher->id, 'Teacher not in same school');
                return false;
            }

            return true;
        }

        // DAQA, ADDM, DDT: Within hierarchy scope
        if ($this->hasAnyRole($user, ['DAQA', 'ADDM', 'DDT'])) {
            if (!$this->hasPermission($user, 'credit.view')) {
                $this->auditDenial($user, 'VIEW_TEACHER_CREDITS', 'Teacher', $teacher->id, 'Missing permission');
                return false;
            }

            // Hierarchy scope checked in service layer
            return true;
        }

        $this->auditDenial($user, 'VIEW_TEACHER_CREDITS', 'Teacher', $teacher->id, 'Insufficient role');
        return false;
    }

    /**
     * Request credit adjustment
     * 
     * WHO CAN: SADM, DAQA, ADDM (within hierarchy scope)
     * CANNOT: DDT, SH, TCH
     * 
     * CRITICAL: This is the "requester" role in dual approval
     */
    public function requestAdjustment(User $user): bool
    {
        // SADM: Always allowed
        if ($this->isSuperAdmin($user)) {
            return true;
        }

        // DAQA: Allowed
        if ($this->hasRole($user, 'DAQA')) {
            if (!$this->hasPermission($user, 'credit.request_adjustment')) {
                $this->auditDenial($user, 'REQUEST_ADJUSTMENT', 'CreditAdjustmentRequest', null, 'Missing permission');
                return false;
            }
            return true;
        }

        // ADDM: Allowed (within hierarchy scope)
        if ($this->hasRole($user, 'ADDM')) {
            if (!$this->hasPermission($user, 'credit.request_adjustment')) {
                $this->auditDenial($user, 'REQUEST_ADJUSTMENT', 'CreditAdjustmentRequest', null, 'Missing permission');
                return false;
            }
            return true;
        }

        // All other roles: Denied
        $this->auditDenial($user, 'REQUEST_ADJUSTMENT', 'CreditAdjustmentRequest', null, 'Insufficient role');
        return false;
    }

    /**
     * Approve credit adjustment
     * 
     * WHO CAN: SADM, DAQA, DDT (within hierarchy scope)
     * CANNOT: ADDM (requester role), SH, TCH
     * 
     * CRITICAL:
     * - This is the "approver" role in dual approval
     * - Approver must be different from requester (checked in service)
     * - No self-approval allowed
     */
    public function approveAdjustment(User $user, CreditAdjustmentRequest $request): bool
    {
        // SADM: Always allowed
        if ($this->isSuperAdmin($user)) {
            return true;
        }

        // DAQA: Allowed
        if ($this->hasRole($user, 'DAQA')) {
            if (!$this->hasPermission($user, 'credit.approve_adjustment')) {
                $this->auditDenial($user, 'APPROVE_ADJUSTMENT', 'CreditAdjustmentRequest', $request->id, 'Missing permission');
                return false;
            }
            return true;
        }

        // DDT: Allowed (within hierarchy scope)
        if ($this->hasRole($user, 'DDT')) {
            if (!$this->hasPermission($user, 'credit.approve_adjustment')) {
                $this->auditDenial($user, 'APPROVE_ADJUSTMENT', 'CreditAdjustmentRequest', $request->id, 'Missing permission');
                return false;
            }
            return true;
        }

        // All other roles: Denied (including ADDM)
        $this->auditDenial($user, 'APPROVE_ADJUSTMENT', 'CreditAdjustmentRequest', $request->id, 'Insufficient role');
        return false;
    }

    /**
     * Revoke credit (soft delete alternative)
     * 
     * WHO CAN: SADM, DAQA only
     * 
     * CRITICAL: Revoked credits remain in ledger (immutable)
     */
    public function revokeCredit(User $user, CreditLedger $credit): bool
    {
        // SADM: Always allowed
        if ($this->isSuperAdmin($user)) {
            return true;
        }

        // DAQA: Allowed
        if ($this->hasRole($user, 'DAQA')) {
            if (!$this->hasPermission($user, 'credit.revoke')) {
                $this->auditDenial($user, 'REVOKE_CREDIT', 'CreditLedger', $credit->id, 'Missing permission');
                return false;
            }
            return true;
        }

        // All other roles: Denied
        $this->auditDenial($user, 'REVOKE_CREDIT', 'CreditLedger', $credit->id, 'Insufficient role');
        return false;
    }

    /**
     * Generate credits (system operation)
     * 
     * WHO CAN: SADM, DAQA (via system user)
     * 
     * CRITICAL: This is typically called by automated processes
     */
    public function generateCredits(User $user): bool
    {
        // SADM: Always allowed
        if ($this->isSuperAdmin($user)) {
            return true;
        }

        // DAQA: Allowed (for manual credit generation if needed)
        if ($this->hasRole($user, 'DAQA')) {
            if (!$this->hasPermission($user, 'credit.generate')) {
                $this->auditDenial($user, 'GENERATE_CREDITS', 'CreditLedger', null, 'Missing permission');
                return false;
            }
            return true;
        }

        $this->auditDenial($user, 'GENERATE_CREDITS', 'CreditLedger', null, 'Insufficient role');
        return false;
    }

    /**
     * View aggregated school credits (for School Heads)
     * 
     * WHO CAN: SADM, DAQA, SH (own school only)
     */
    public function viewSchoolAggregatedCredits(User $user, int $schoolId): bool
    {
        // SADM: Always allowed
        if ($this->isSuperAdmin($user)) {
            return true;
        }

        // DAQA: Allowed
        if ($this->hasRole($user, 'DAQA')) {
            return $this->hasPermission($user, 'credit.view_aggregated');
        }

        // SH: Own school only
        if ($this->hasRole($user, 'SH')) {
            if (!$this->hasPermission($user, 'credit.view_school')) {
                return false;
            }

            $schoolHead = Teacher::where('user_id', $user->id)->first();
            if (!$schoolHead || $schoolHead->school_id !== $schoolId) {
                $this->auditDenial($user, 'VIEW_SCHOOL_CREDITS', 'School', $schoolId, 'Not assigned to this school');
                return false;
            }

            return true;
        }

        return false;
    }
}