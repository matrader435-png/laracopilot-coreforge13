<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Teacher;
use App\Core\Services\Audit\AuditService;

/**
 * Teacher Policy
 * 
 * AUTHORIZATION:
 * - Role + Permission + Hierarchy (never role alone)
 * - AGPR immutability enforced
 * - User ≠ Teacher separation enforced
 * - All denials audited
 */
class TeacherPolicy extends BasePolicy
{
    /**
     * View any teachers (list)
     * 
     * ALLOWED:
     * - SADM (all teachers)
     * - DAQA, DDT, ADDM (hierarchy-scoped)
     * - SH (own school only)
     */
    public function viewAny(User $user): bool
    {
        if (!$this->hasPermission($user, 'teacher.view.any')) {
            $this->auditDenial($user, 'VIEW_ANY', 'Teacher', null, 'Missing permission: teacher.view.any');
            return false;
        }

        return true;
    }

    /**
     * View specific teacher
     * 
     * ALLOWED:
     * - SADM (any teacher)
     * - DAQA, DDT, ADDM (hierarchy-scoped)
     * - SH (own school teachers)
     * - TCH (self only if linked to user)
     */
    public function view(User $user, Teacher $teacher): bool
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
        if (!$this->hasPermission($user, 'teacher.view')) {
            $this->auditDenial($user, 'VIEW', 'Teacher', $teacher->id, 'Missing permission: teacher.view');
            return false;
        }

        // Hierarchy scope check
        if (!$this->canAccessTeacher($user, $teacher)) {
            $this->auditDenial($user, 'VIEW', 'Teacher', $teacher->id, 'Teacher outside hierarchy scope');
            return false;
        }

        return true;
    }

    /**
     * Create new teacher
     * 
     * ALLOWED:
     * - SADM only
     */
    public function create(User $user): bool
    {
        if (!$this->isSuperAdmin($user)) {
            $this->auditDenial($user, 'CREATE', 'Teacher', null, 'Only Super Admin can create teachers');
            return false;
        }

        if (!$this->hasPermission($user, 'teacher.create')) {
            $this->auditDenial($user, 'CREATE', 'Teacher', null, 'Missing permission: teacher.create');
            return false;
        }

        return true;
    }

    /**
     * Update teacher (restricted)
     * 
     * CRITICAL: Immutable fields protected at service level
     * 
     * ALLOWED:
     * - SADM (mutable fields only)
     * - DAQA (limited fields)
     */
    public function update(User $user, Teacher $teacher): bool
    {
        if (!$this->hasAnyRole($user, ['SADM', 'DAQA'])) {
            $this->auditDenial($user, 'UPDATE', 'Teacher', $teacher->id, 'Role not authorized for teacher updates');
            return false;
        }

        if (!$this->hasPermission($user, 'teacher.update')) {
            $this->auditDenial($user, 'UPDATE', 'Teacher', $teacher->id, 'Missing permission: teacher.update');
            return false;
        }

        // Hierarchy scope check
        if (!$this->canAccessTeacher($user, $teacher)) {
            $this->auditDenial($user, 'UPDATE', 'Teacher', $teacher->id, 'Teacher outside hierarchy scope');
            return false;
        }

        return true;
    }

    /**
     * Delete teacher (soft delete only)
     * 
     * ALLOWED:
     * - SADM only
     * 
     * FORBIDDEN:
     * - Hard delete (enforced at service level)
     */
    public function delete(User $user, Teacher $teacher): bool
    {
        if (!$this->isSuperAdmin($user)) {
            $this->auditDenial($user, 'DELETE', 'Teacher', $teacher->id, 'Only Super Admin can delete teachers');
            return false;
        }

        if (!$this->hasPermission($user, 'teacher.delete')) {
            $this->auditDenial($user, 'DELETE', 'Teacher', $teacher->id, 'Missing permission: teacher.delete');
            return false;
        }

        return true;
    }

    /**
     * Link teacher to user account
     * 
     * ALLOWED:
     * - SADM only
     */
    public function linkUser(User $user, Teacher $teacher): bool
    {
        if (!$this->isSuperAdmin($user)) {
            $this->auditDenial($user, 'LINK_USER', 'Teacher', $teacher->id, 'Only Super Admin can link user accounts');
            return false;
        }

        if (!$this->hasPermission($user, 'teacher.link_user')) {
            $this->auditDenial($user, 'LINK_USER', 'Teacher', $teacher->id, 'Missing permission: teacher.link_user');
            return false;
        }

        return true;
    }

    /**
     * Transfer teacher
     * 
     * ALLOWED:
     * - SADM, DAQA
     */
    public function transfer(User $user, Teacher $teacher): bool
    {
        if (!$this->hasAnyRole($user, ['SADM', 'DAQA'])) {
            $this->auditDenial($user, 'TRANSFER', 'Teacher', $teacher->id, 'Role not authorized for transfers');
            return false;
        }

        if (!$this->hasPermission($user, 'teacher.transfer')) {
            $this->auditDenial($user, 'TRANSFER', 'Teacher', $teacher->id, 'Missing permission: teacher.transfer');
            return false;
        }

        return true;
    }

    /**
     * Promote teacher
     * 
     * ALLOWED:
     * - SADM only
     */
    public function promote(User $user, Teacher $teacher): bool
    {
        if (!$this->isSuperAdmin($user)) {
            $this->auditDenial($user, 'PROMOTE', 'Teacher', $teacher->id, 'Only Super Admin can promote teachers');
            return false;
        }

        if (!$this->hasPermission($user, 'teacher.promote')) {
            $this->auditDenial($user, 'PROMOTE', 'Teacher', $teacher->id, 'Missing permission: teacher.promote');
            return false;
        }

        return true;
    }

    /**
     * Retire teacher
     * 
     * ALLOWED:
     * - SADM only
     */
    public function retire(User $user, Teacher $teacher): bool
    {
        if (!$this->isSuperAdmin($user)) {
            $this->auditDenial($user, 'RETIRE', 'Teacher', $teacher->id, 'Only Super Admin can retire teachers');
            return false;
        }

        if (!$this->hasPermission($user, 'teacher.retire')) {
            $this->auditDenial($user, 'RETIRE', 'Teacher', $teacher->id, 'Missing permission: teacher.retire');
            return false;
        }

        return true;
    }

    /**
     * View teacher history
     */
    public function viewHistory(User $user, Teacher $teacher): bool
    {
        return $this->view($user, $teacher);
    }

    /**
     * Helper: Check if user can access teacher via hierarchy
     */
    private function canAccessTeacher(User $user, Teacher $teacher): bool
    {
        // Super Admin: Full access
        if ($this->isSuperAdmin($user)) {
            return true;
        }

        // Get user's accessible hierarchy units
        $accessibleUnits = $this->getAccessibleHierarchyUnits($user);

        // Check if teacher's school is in accessible units
        if ($teacher->current_school_id && in_array($teacher->current_school_id, $accessibleUnits)) {
            return true;
        }

        return false;
    }
}