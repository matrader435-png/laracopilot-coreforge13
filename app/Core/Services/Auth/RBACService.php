<?php

namespace App\Core\Services\Auth;

use App\Models\User;
use App\Models\Role;
use App\Models\Permission;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class RBACService
{
    /**
     * Check if user has specific permission
     */
    public function hasPermission(User $user, string $permissionCode): bool
    {
        // Check if user has active role with this permission
        return DB::table('permissions')
            ->join('role_permission', 'permissions.id', '=', 'role_permission.permission_id')
            ->join('user_role', 'role_permission.role_id', '=', 'user_role.role_id')
            ->where('user_role.user_id', $user->id)
            ->where('user_role.is_active', true)
            ->where('permissions.code', $permissionCode)
            ->where('role_permission.is_granted', true)
            ->where('permissions.is_active', true)
            ->where(function($query) {
                $query->whereNull('user_role.valid_to')
                    ->orWhere('user_role.valid_to', '>=', now());
            })
            ->where('user_role.valid_from', '<=', now())
            ->exists();
    }

    /**
     * Check if user has any of the permissions
     */
    public function hasAnyPermission(User $user, array $permissionCodes): bool
    {
        foreach ($permissionCodes as $code) {
            if ($this->hasPermission($user, $code)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Check if user has all permissions
     */
    public function hasAllPermissions(User $user, array $permissionCodes): bool
    {
        foreach ($permissionCodes as $code) {
            if (!$this->hasPermission($user, $code)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Get all permissions for user
     */
    public function getUserPermissions(User $user): array
    {
        return DB::table('permissions')
            ->join('role_permission', 'permissions.id', '=', 'role_permission.permission_id')
            ->join('user_role', 'role_permission.role_id', '=', 'user_role.role_id')
            ->where('user_role.user_id', $user->id)
            ->where('user_role.is_active', true)
            ->where('role_permission.is_granted', true)
            ->where('permissions.is_active', true)
            ->where(function($query) {
                $query->whereNull('user_role.valid_to')
                    ->orWhere('user_role.valid_to', '>=', now());
            })
            ->where('user_role.valid_from', '<=', now())
            ->distinct()
            ->pluck('permissions.code')
            ->toArray();
    }

    /**
     * Check if permission requires hierarchy validation
     */
    public function requiresHierarchyCheck(string $permissionCode): bool
    {
        return Permission::where('code', $permissionCode)
            ->where('requires_hierarchy_check', true)
            ->exists();
    }

    /**
     * Assign role to user
     */
    public function assignRole(User $user, string $roleCode, User $assignedBy, \DateTime $validFrom, ?\DateTime $validTo = null, ?string $justification = null): bool
    {
        $role = Role::where('code', $roleCode)->where('is_active', true)->first();
        
        if (!$role) {
            Log::warning("Attempted to assign non-existent role: {$roleCode}");
            return false;
        }

        // Check max count constraint
        if ($role->max_count) {
            $currentCount = DB::table('user_role')
                ->where('role_id', $role->id)
                ->where('is_active', true)
                ->count();
            
            if ($currentCount >= $role->max_count) {
                Log::warning("Role {$roleCode} max count ({$role->max_count}) exceeded");
                return false;
            }
        }

        // Deactivate existing active assignments for this role
        DB::table('user_role')
            ->where('user_id', $user->id)
            ->where('role_id', $role->id)
            ->where('is_active', true)
            ->update(['is_active' => false]);

        // Create new assignment
        DB::table('user_role')->insert([
            'user_id' => $user->id,
            'role_id' => $role->id,
            'assigned_by' => $assignedBy->id,
            'valid_from' => $validFrom,
            'valid_to' => $validTo,
            'assignment_justification' => $justification,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now()
        ]);

        Log::info("Role {$roleCode} assigned to user {$user->id} by {$assignedBy->id}");
        return true;
    }

    /**
     * Revoke role from user
     */
    public function revokeRole(User $user, string $roleCode, User $revokedBy, ?string $reason = null): bool
    {
        $role = Role::where('code', $roleCode)->first();
        
        if (!$role) {
            return false;
        }

        DB::table('user_role')
            ->where('user_id', $user->id)
            ->where('role_id', $role->id)
            ->where('is_active', true)
            ->update([
                'is_active' => false,
                'valid_to' => now(),
                'updated_at' => now()
            ]);

        Log::info("Role {$roleCode} revoked from user {$user->id} by {$revokedBy->id}. Reason: {$reason}");
        return true;
    }

    /**
     * Get user's active roles
     */
    public function getUserRoles(User $user): array
    {
        return DB::table('roles')
            ->join('user_role', 'roles.id', '=', 'user_role.role_id')
            ->where('user_role.user_id', $user->id)
            ->where('user_role.is_active', true)
            ->where(function($query) {
                $query->whereNull('user_role.valid_to')
                    ->orWhere('user_role.valid_to', '>=', now());
            })
            ->where('user_role.valid_from', '<=', now())
            ->pluck('roles.code')
            ->toArray();
    }

    /**
     * Get user's hierarchy level (lowest level from all roles)
     */
    public function getUserHierarchyLevel(User $user): int
    {
        $level = DB::table('roles')
            ->join('user_role', 'roles.id', '=', 'user_role.role_id')
            ->where('user_role.user_id', $user->id)
            ->where('user_role.is_active', true)
            ->where(function($query) {
                $query->whereNull('user_role.valid_to')
                    ->orWhere('user_role.valid_to', '>=', now());
            })
            ->where('user_role.valid_from', '<=', now())
            ->min('roles.hierarchy_level');

        return $level ?? 5; // Default to L5 (Individual) if no role
    }
}