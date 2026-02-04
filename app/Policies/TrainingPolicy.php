<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Training;

/**
 * Training Policy
 * 
 * PURPOSE: Authorization for training management
 * 
 * WHO CAN CREATE TRAININGS:
 * - Super Admin (SADM)
 * - Director QA (DAQA)
 * - DDT (Directorate)
 * 
 * APPROVAL WORKFLOW:
 * - Creator cannot self-approve (unless SADM)
 * - Approval requires specific roles
 * 
 * VISIBILITY:
 * - Directorate users: All directorate trainings
 * - School users: Published trainings only
 * - Teachers: Published trainings open to them
 */
class TrainingPolicy extends BasePolicy
{
    /**
     * View training list
     */
    public function viewAny(User $user): bool
    {
        // All authenticated users can view published trainings
        return true;
    }

    /**
     * View specific training
     */
    public function view(User $user, Training $training): bool
    {
        // Super Admin: Full access
        if ($this->isSuperAdmin($user)) {
            return true;
        }

        // Creator can view own training
        if ($training->created_by_user_id === $user->id) {
            return true;
        }

        // Published trainings visible to all
        if ($training->status === 'published') {
            return true;
        }

        // Directorate users can view trainings in their scope
        if ($this->hasAnyRole($user, ['DAQA', 'DDT', 'ADDM'])) {
            // Check hierarchy scope (implementation depends on hierarchy structure)
            return true;
        }

        return false;
    }

    /**
     * Create training
     * 
     * ALLOWED:
     * - SADM (Super Admin)
     * - DAQA (Director QA)
     * - DDT (Directorate)
     */
    public function create(User $user): bool
    {
        if (!$this->hasAnyRole($user, ['SADM', 'DAQA', 'DDT'])) {
            $this->auditDenial($user, 'CREATE_TRAINING', 'Training', null, 'Insufficient role');
            return false;
        }

        if (!$this->hasPermission($user, 'training.create')) {
            $this->auditDenial($user, 'CREATE_TRAINING', 'Training', null, 'Missing permission');
            return false;
        }

        return true;
    }

    /**
     * Update training
     * 
     * ALLOWED:
     * - Creator (if training is draft or submitted)
     * - SADM (always)
     * - DAQA (within scope)
     */
    public function update(User $user, Training $training): bool
    {
        // Cannot update locked (published) trainings
        if ($training->is_locked) {
            $this->auditDenial($user, 'UPDATE_TRAINING', 'Training', $training->id, 'Training is locked (published)');
            return false;
        }

        // Super Admin: Always allowed
        if ($this->isSuperAdmin($user)) {
            return true;
        }

        // Creator can update draft or submitted
        if ($training->created_by_user_id === $user->id && in_array($training->status, ['draft', 'submitted'])) {
            return true;
        }

        // DAQA can update within scope
        if ($this->hasRole($user, 'DAQA') && $this->hasPermission($user, 'training.update')) {
            return true;
        }

        $this->auditDenial($user, 'UPDATE_TRAINING', 'Training', $training->id, 'Not creator or insufficient role');
        return false;
    }

    /**
     * Submit training for approval
     */
    public function submit(User $user, Training $training): bool
    {
        // Creator can submit own draft
        if ($training->created_by_user_id === $user->id && $training->status === 'draft') {
            return true;
        }

        $this->auditDenial($user, 'SUBMIT_TRAINING', 'Training', $training->id, 'Not creator or invalid status');
        return false;
    }

    /**
     * Approve training
     * 
     * ALLOWED:
     * - SADM (Super Admin)
     * - DAQA (Director QA)
     * 
     * FORBIDDEN:
     * - Creator (no self-approval unless SADM)
     */
    public function approve(User $user, Training $training): bool
    {
        if (!$this->hasAnyRole($user, ['SADM', 'DAQA'])) {
            $this->auditDenial($user, 'APPROVE_TRAINING', 'Training', $training->id, 'Insufficient role');
            return false;
        }

        if (!$this->hasPermission($user, 'training.approve')) {
            $this->auditDenial($user, 'APPROVE_TRAINING', 'Training', $training->id, 'Missing permission');
            return false;
        }

        // No self-approval unless Super Admin
        if ($training->created_by_user_id === $user->id && !$this->isSuperAdmin($user)) {
            $this->auditDenial($user, 'APPROVE_TRAINING', 'Training', $training->id, 'Self-approval not allowed');
            return false;
        }

        return true;
    }

    /**
     * Publish training
     * 
     * ALLOWED:
     * - SADM (Super Admin)
     * - DAQA (Director QA)
     */
    public function publish(User $user, Training $training): bool
    {
        if (!$this->hasAnyRole($user, ['SADM', 'DAQA'])) {
            $this->auditDenial($user, 'PUBLISH_TRAINING', 'Training', $training->id, 'Insufficient role');
            return false;
        }

        if (!$this->hasPermission($user, 'training.publish')) {
            $this->auditDenial($user, 'PUBLISH_TRAINING', 'Training', $training->id, 'Missing permission');
            return false;
        }

        return true;
    }

    /**
     * Assign trainer
     * 
     * ALLOWED:
     * - SADM (Super Admin)
     * - DAQA (Director QA)
     * - DDT (Directorate)
     */
    public function assignTrainer(User $user, Training $training): bool
    {
        if (!$this->hasAnyRole($user, ['SADM', 'DAQA', 'DDT'])) {
            $this->auditDenial($user, 'ASSIGN_TRAINER', 'Training', $training->id, 'Insufficient role');
            return false;
        }

        if (!$this->hasPermission($user, 'training.assign_trainer')) {
            $this->auditDenial($user, 'ASSIGN_TRAINER', 'Training', $training->id, 'Missing permission');
            return false;
        }

        return true;
    }

    /**
     * Create schedule
     * 
     * ALLOWED:
     * - SADM (Super Admin)
     * - DAQA (Director QA)
     * - DDT (Directorate)
     */
    public function createSchedule(User $user, Training $training): bool
    {
        if (!$this->hasAnyRole($user, ['SADM', 'DAQA', 'DDT'])) {
            $this->auditDenial($user, 'CREATE_SCHEDULE', 'Training', $training->id, 'Insufficient role');
            return false;
        }

        if (!$this->hasPermission($user, 'training.create_schedule')) {
            $this->auditDenial($user, 'CREATE_SCHEDULE', 'Training', $training->id, 'Missing permission');
            return false;
        }

        return true;
    }

    /**
     * Archive training
     * 
     * ALLOWED:
     * - SADM (Super Admin)
     * - DAQA (Director QA)
     */
    public function archive(User $user, Training $training): bool
    {
        if (!$this->hasAnyRole($user, ['SADM', 'DAQA'])) {
            $this->auditDenial($user, 'ARCHIVE_TRAINING', 'Training', $training->id, 'Insufficient role');
            return false;
        }

        if (!$this->hasPermission($user, 'training.archive')) {
            $this->auditDenial($user, 'ARCHIVE_TRAINING', 'Training', $training->id, 'Missing permission');
            return false;
        }

        return true;
    }

    /**
     * Delete training (hard delete)
     * 
     * FORBIDDEN for approved trainings
     * ALLOWED only for drafts by Super Admin
     */
    public function delete(User $user, Training $training): bool
    {
        // Cannot delete approved trainings (use archive instead)
        if (in_array($training->status, ['approved', 'published'])) {
            $this->auditDenial($user, 'DELETE_TRAINING', 'Training', $training->id, 'Cannot delete approved training - use archive');
            return false;
        }

        // Only Super Admin can delete drafts
        if (!$this->isSuperAdmin($user)) {
            $this->auditDenial($user, 'DELETE_TRAINING', 'Training', $training->id, 'Insufficient role');
            return false;
        }

        return true;
    }
}