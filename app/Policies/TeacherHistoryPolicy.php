<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Teacher;

/**
 * Teacher History Policy
 * 
 * PURPOSE: Authorization for ledger operations
 * 
 * CRITICAL RULES:
 * - School Head → Cannot change posting history
 * - DDT/ADDM → May add transfer/designation events
 * - Teacher → Read-only access to own ledger
 * - All writes enforce RBAC + PBAC + Hierarchy
 */
class TeacherHistoryPolicy extends BasePolicy
{
    /**
     * View teacher history (read-only)
     * 
     * ALLOWED:
     * - SADM (all teachers)
     * - DAQA, DDT, ADDM (hierarchy-scoped)
     * - SH (own school teachers)
     * - TCH (self only)
     */
    public function viewHistory(User $user, Teacher $teacher): bool
    {
        // Super Admin: Full access
        if ($this->isSuperAdmin($user)) {
            return true;
        }

        // Teacher viewing self
        if ($teacher->user_id === $user->id) {
            return true;
        }

        // Permission check
        if (!$this->hasPermission($user, 'teacher.history.view')) {
            return false;
        }

        // Hierarchy scope check
        return $this->canAccessTeacher($user, $teacher);
    }

    /**
     * Add service event
     * 
     * ALLOWED:
     * - SADM only
     * - DAQA only
     */
    public function addServiceEvent(User $user, Teacher $teacher): bool
    {
        if (!$this->hasAnyRole($user, ['SADM', 'DAQA'])) {
            $this->auditDenial($user, 'ADD_SERVICE_EVENT', 'Teacher', $teacher->id, 'Insufficient role');
            return false;
        }

        if (!$this->hasPermission($user, 'teacher.service_event.add')) {
            $this->auditDenial($user, 'ADD_SERVICE_EVENT', 'Teacher', $teacher->id, 'Missing permission');
            return false;
        }

        return true;
    }

    /**
     * Add designation event (promotion, acting charge)
     * 
     * ALLOWED:
     * - SADM only
     * - DAQA only (for acting charges)
     */
    public function addDesignationEvent(User $user, Teacher $teacher): bool
    {
        if (!$this->hasAnyRole($user, ['SADM', 'DAQA'])) {
            $this->auditDenial($user, 'ADD_DESIGNATION_EVENT', 'Teacher', $teacher->id, 'Insufficient role');
            return false;
        }

        if (!$this->hasPermission($user, 'teacher.designation.change')) {
            $this->auditDenial($user, 'ADD_DESIGNATION_EVENT', 'Teacher', $teacher->id, 'Missing permission');
            return false;
        }

        return true;
    }

    /**
     * Add school posting event (transfer)
     * 
     * ALLOWED:
     * - SADM
     * - DAQA
     * - ADDM (within directorate)
     * - DDT (within directorate)
     * 
     * FORBIDDEN:
     * - School Head (SH) → Cannot change posting history
     */
    public function addSchoolPostingEvent(User $user, Teacher $teacher): bool
    {
        // School Head explicitly forbidden
        if ($this->hasRole($user, 'SH')) {
            $this->auditDenial($user, 'ADD_POSTING_EVENT', 'Teacher', $teacher->id, 'School Head cannot modify posting history');
            return false;
        }

        if (!$this->hasAnyRole($user, ['SADM', 'DAQA', 'ADDM', 'DDT'])) {
            $this->auditDenial($user, 'ADD_POSTING_EVENT', 'Teacher', $teacher->id, 'Insufficient role');
            return false;
        }

        if (!$this->hasPermission($user, 'teacher.posting.change')) {
            $this->auditDenial($user, 'ADD_POSTING_EVENT', 'Teacher', $teacher->id, 'Missing permission');
            return false;
        }

        return true;
    }

    /**
     * Helper: Check if user can access teacher via hierarchy
     */
    private function canAccessTeacher(User $user, Teacher $teacher): bool
    {
        if ($this->isSuperAdmin($user)) {
            return true;
        }

        $accessibleUnits = $this->getAccessibleHierarchyUnits($user);

        if ($teacher->current_school_id && in_array($teacher->current_school_id, $accessibleUnits)) {
            return true;
        }

        return false;
    }
}