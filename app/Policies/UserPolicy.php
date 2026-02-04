<?php

namespace App\Policies;

use App\Models\User;

/**
 * User Policy
 * 
 * Authorization rules for User entity (system access identity)
 */
class UserPolicy extends BasePolicy
{
    /**
     * Determine if user can view any users
     */
    public function viewAny(User $user): bool
    {
        // Only Super Admin can list all users
        return $this->authorizeAction($user, 'system.users');
    }

    /**
     * Determine if user can view specific user
     */
    public function view(User $user, User $targetUser): bool
    {
        // Users can view their own profile
        if ($user->id === $targetUser->id) {
            return true;
        }

        // Super Admin can view any user
        if ($user->hasRole('SADM')) {
            return true;
        }

        // Check if target user is in accessible hierarchy
        if (!$this->hierarchyScope->canAccessUnit($user, $targetUser->hierarchy_unit_id)) {
            $this->audit->logDenied($user, 'system.users', 'User outside hierarchy', 'User', $targetUser->id);
            return false;
        }

        return $this->authorizeAction($user, 'system.users', $targetUser);
    }

    /**
     * Determine if user can create users
     */
    public function create(User $user): bool
    {
        // Only Super Admin can create users
        return $this->authorizeAction($user, 'system.users');
    }

    /**
     * Determine if user can update user
     */
    public function update(User $user, User $targetUser): bool
    {
        // Users can update their own profile (limited fields)
        if ($user->id === $targetUser->id) {
            return true;
        }

        // Super Admin can update any user
        if ($user->hasRole('SADM')) {
            return true;
        }

        // Check hierarchy access
        if (!$this->hierarchyScope->canAccessUnit($user, $targetUser->hierarchy_unit_id)) {
            $this->audit->logDenied($user, 'system.users', 'User outside hierarchy', 'User', $targetUser->id);
            return false;
        }

        return $this->authorizeAction($user, 'system.users', $targetUser);
    }

    /**
     * Determine if user can delete user
     */
    public function delete(User $user, User $targetUser): bool
    {
        // Cannot delete self
        if ($user->id === $targetUser->id) {
            $this->audit->logDenied($user, 'system.users', 'Cannot delete own account', 'User', $targetUser->id);
            return false;
        }

        // Only Super Admin can delete users
        return $this->authorizeAction($user, 'system.users', $targetUser);
    }

    /**
     * Determine if user can assign roles
     */
    public function assignRole(User $user): bool
    {
        // Only Super Admin can assign roles
        return $this->authorizeAction($user, 'system.roles');
    }

    /**
     * Determine if user can revoke roles
     */
    public function revokeRole(User $user): bool
    {
        // Only Super Admin can revoke roles
        return $this->authorizeAction($user, 'system.roles');
    }

    /**
     * Determine if user can lock accounts
     */
    public function lockAccount(User $user): bool
    {
        // Only Super Admin can lock accounts
        return $this->authorizeAction($user, 'system.users');
    }

    /**
     * Determine if user can suspend accounts
     */
    public function suspendAccount(User $user): bool
    {
        // Only Super Admin can suspend accounts
        return $this->authorizeAction($user, 'system.users');
    }
}