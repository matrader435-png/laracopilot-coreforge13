<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Assessment;
use App\Models\AssessmentResult;
use App\Models\Teacher;
use Illuminate\Support\Facades\Log;

/**
 * Assessment Policy
 * 
 * PURPOSE: Authorize assessment operations based on roles and hierarchy
 * 
 * AUTHORIZATION MATRIX:
 * 
 * | Action | SADM | DAQA | MT | DDT | SH | TCH |
 * |--------|------|------|----|----|----|----|  
 * | create | ✅ | ✅ | ✅ Assigned | ❌ | ❌ | ❌ |
 * | evaluate | ✅ | ✅ Scope | ✅ Assigned | ❌ | ❌ | ❌ No self |
 * | lock | ✅ | ✅ | ✅ Assigned | ❌ | ❌ | ❌ |
 * | submitEvidence | ✅ On behalf | ✅ On behalf | ❌ | ❌ | ❌ | ✅ Own only |
 * | viewResult | ✅ | ✅ Scope | ✅ Assigned | ✅ Scope | ✅ Scope | ✅ Own only |
 * 
 * CRITICAL RULES:
 * - Teachers can ONLY submit evidence for themselves (no one else)
 * - Teachers CANNOT evaluate their own assessments
 * - Master Trainers can only evaluate trainings they are assigned to
 * - Locked results/evidence are immutable
 * - All denials logged
 */
class AssessmentPolicy extends BasePolicy
{
    /**
     * Create assessment
     * 
     * WHO CAN: SADM, DAQA, MT (for assigned trainings)
     * CANNOT: DDT, SH, TCH
     */
    public function create(User $user): bool
    {
        // SADM: Always allowed
        if ($this->isSuperAdmin($user)) {
            return true;
        }

        // DAQA: Allowed
        if ($this->hasRole($user, 'DAQA')) {
            if (!$this->hasPermission($user, 'assessment.create')) {
                $this->auditDenial($user, 'CREATE_ASSESSMENT', 'Assessment', null, 'Missing permission');
                return false;
            }
            return true;
        }

        // MT: Allowed (assignment checked in service layer)
        if ($this->hasRole($user, 'MT')) {
            if (!$this->hasPermission($user, 'assessment.create')) {
                $this->auditDenial($user, 'CREATE_ASSESSMENT', 'Assessment', null, 'Missing permission');
                return false;
            }
            return true;
        }

        // All other roles: Denied
        $this->auditDenial($user, 'CREATE_ASSESSMENT', 'Assessment', null, 'Insufficient role');
        return false;
    }

    /**
     * Submit evidence (teachers can only submit own evidence)
     * 
     * WHO CAN:
     * - Teacher: Own evidence only
     * - SADM, DAQA: On behalf of any teacher (with justification)
     * 
     * CRITICAL: Teachers cannot submit evidence for other teachers
     */
    public function submitEvidence(User $user, Assessment $assessment, Teacher $teacher): bool
    {
        // SADM: Can submit on behalf
        if ($this->isSuperAdmin($user)) {
            return true;
        }

        // DAQA: Can submit on behalf (for corrections/assistance)
        if ($this->hasRole($user, 'DAQA')) {
            if (!$this->hasPermission($user, 'assessment.submit_on_behalf')) {
                $this->auditDenial($user, 'SUBMIT_EVIDENCE', 'Assessment', $assessment->id, 'Missing permission');
                return false;
            }
            return true;
        }

        // TCH: Own evidence only
        if ($this->hasRole($user, 'TCH')) {
            if (!$this->hasPermission($user, 'assessment.submit_evidence')) {
                $this->auditDenial($user, 'SUBMIT_EVIDENCE', 'Assessment', $assessment->id, 'Missing permission');
                return false;
            }

            // Check if user is this teacher
            if ($teacher->user_id !== $user->id) {
                $this->auditDenial($user, 'SUBMIT_EVIDENCE', 'Assessment', $assessment->id, 'Can only submit own evidence');
                return false;
            }

            return true;
        }

        // All other roles: Denied
        $this->auditDenial($user, 'SUBMIT_EVIDENCE', 'Assessment', $assessment->id, 'Insufficient role');
        return false;
    }

    /**
     * Evaluate assessment
     * 
     * WHO CAN: SADM, DAQA, MT (for assigned trainings)
     * CANNOT: DDT, SH, TCH
     * 
     * CRITICAL: No self-evaluation allowed
     */
    public function evaluate(User $user, AssessmentResult $result): bool
    {
        // SADM: Always allowed
        if ($this->isSuperAdmin($user)) {
            return true;
        }

        // DAQA: Allowed with hierarchy scope
        if ($this->hasRole($user, 'DAQA')) {
            if (!$this->hasPermission($user, 'assessment.evaluate')) {
                $this->auditDenial($user, 'EVALUATE_ASSESSMENT', 'AssessmentResult', $result->id, 'Missing permission');
                return false;
            }
            // Hierarchy scope checked in service layer
            return true;
        }

        // MT: Allowed only for assigned trainings
        if ($this->hasRole($user, 'MT')) {
            if (!$this->hasPermission($user, 'assessment.evaluate')) {
                $this->auditDenial($user, 'EVALUATE_ASSESSMENT', 'AssessmentResult', $result->id, 'Missing permission');
                return false;
            }

            // Check if MT is assigned to this training
            $trainingId = $result->assessment->training_id;
            $isAssigned = \App\Models\TrainingTrainer::where('training_id', $trainingId)
                ->where('trainer_user_id', $user->id)
                ->exists();

            if (!$isAssigned) {
                $this->auditDenial($user, 'EVALUATE_ASSESSMENT', 'AssessmentResult', $result->id, 'Not assigned to this training');
                return false;
            }

            return true;
        }

        // All other roles: Denied
        $this->auditDenial($user, 'EVALUATE_ASSESSMENT', 'AssessmentResult', $result->id, 'Insufficient role');
        return false;
    }

    /**
     * Lock assessment result
     * 
     * WHO CAN: SADM, DAQA, MT (for assigned trainings)
     */
    public function lock(User $user, AssessmentResult $result): bool
    {
        // SADM: Always allowed
        if ($this->isSuperAdmin($user)) {
            return true;
        }

        // DAQA: Allowed
        if ($this->hasRole($user, 'DAQA')) {
            if (!$this->hasPermission($user, 'assessment.lock')) {
                $this->auditDenial($user, 'LOCK_RESULT', 'AssessmentResult', $result->id, 'Missing permission');
                return false;
            }
            return true;
        }

        // MT: Allowed for assigned trainings
        if ($this->hasRole($user, 'MT')) {
            if (!$this->hasPermission($user, 'assessment.lock')) {
                $this->auditDenial($user, 'LOCK_RESULT', 'AssessmentResult', $result->id, 'Missing permission');
                return false;
            }

            $trainingId = $result->assessment->training_id;
            $isAssigned = \App\Models\TrainingTrainer::where('training_id', $trainingId)
                ->where('trainer_user_id', $user->id)
                ->exists();

            if (!$isAssigned) {
                $this->auditDenial($user, 'LOCK_RESULT', 'AssessmentResult', $result->id, 'Not assigned to this training');
                return false;
            }

            return true;
        }

        $this->auditDenial($user, 'LOCK_RESULT', 'AssessmentResult', $result->id, 'Insufficient role');
        return false;
    }

    /**
     * View assessment result
     * 
     * WHO CAN:
     * - SADM: All results
     * - DAQA: Within hierarchy scope
     * - MT: Assigned trainings
     * - DDT, SH: Within hierarchy scope
     * - TCH: Own result only
     */
    public function viewResult(User $user, AssessmentResult $result): bool
    {
        // SADM: Always allowed
        if ($this->isSuperAdmin($user)) {
            return true;
        }

        // TCH: Own result only
        if ($this->hasRole($user, 'TCH')) {
            $teacher = \App\Models\Teacher::where('user_id', $user->id)->first();
            if (!$teacher || $result->teacher_id !== $teacher->id) {
                $this->auditDenial($user, 'VIEW_RESULT', 'AssessmentResult', $result->id, 'Not own result');
                return false;
            }
            return $this->hasPermission($user, 'assessment.view_own');
        }

        // DAQA, DDT, SH: Within hierarchy scope
        if ($this->hasAnyRole($user, ['DAQA', 'DDT', 'SH'])) {
            if (!$this->hasPermission($user, 'assessment.view')) {
                return false;
            }
            // Hierarchy scope checked in service layer
            return true;
        }

        // MT: Assigned trainings
        if ($this->hasRole($user, 'MT')) {
            if (!$this->hasPermission($user, 'assessment.view')) {
                return false;
            }

            $trainingId = $result->assessment->training_id;
            $isAssigned = \App\Models\TrainingTrainer::where('training_id', $trainingId)
                ->where('trainer_user_id', $user->id)
                ->exists();

            if (!$isAssigned) {
                $this->auditDenial($user, 'VIEW_RESULT', 'AssessmentResult', $result->id, 'Not assigned to this training');
                return false;
            }

            return true;
        }

        return false;
    }
}