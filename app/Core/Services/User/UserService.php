<?php

namespace App\Core\Services\User;

use App\Models\User;
use App\Models\Role;
use App\Core\Services\Audit\AuditService;
use App\Core\Services\Auth\HierarchyScopeService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * User Service
 * 
 * CRITICAL: This service manages User entity ONLY (system access identity)
 * Professional data belongs in TeacherService (Module 5)
 * 
 * Responsibilities:
 * - User account creation/management
 * - Role assignment (never direct permissions)
 * - Account status management (active/suspended/locked)
 * - Hierarchy enforcement
 * - Comprehensive audit logging
 * 
 * Authorization Stack:
 * User authorization = Role + Permission + Hierarchy (NEVER role alone)
 */
class UserService
{
    private AuditService $audit;
    private HierarchyScopeService $hierarchyScope;

    public function __construct(
        AuditService $audit,
        HierarchyScopeService $hierarchyScope
    ) {
        $this->audit = $audit;
        $this->hierarchyScope = $hierarchyScope;
    }

    /**
     * Create new user account
     * 
     * ENFORCES:
     * - User must belong to exactly one hierarchy unit
     * - Creating user must have permission
     * - Hierarchy boundary validation
     * - Full audit trail
     */
    public function createUser(
        string $name,
        string $email,
        string $password,
        int $hierarchyUnitId,
        User $createdBy
    ): User {
        DB::beginTransaction();
        try {
            // Validate hierarchy unit exists and is active
            $hierarchyUnit = DB::table('hierarchy_units')
                ->where('id', $hierarchyUnitId)
                ->where('is_active', true)
                ->first();

            if (!$hierarchyUnit) {
                throw new \InvalidArgumentException("Invalid or inactive hierarchy unit: {$hierarchyUnitId}");
            }

            // Enforce hierarchy boundary: Creating user must have access to target unit
            if (!$this->hierarchyScope->canAccessUnit($createdBy, $hierarchyUnitId)) {
                $this->audit->logSecurityViolation(
                    $createdBy,
                    'UNAUTHORIZED_USER_CREATION',
                    "Attempted to create user in inaccessible hierarchy unit {$hierarchyUnitId}",
                    ['target_unit_id' => $hierarchyUnitId],
                    'high'
                );
                throw new \UnauthorizedHttpException('', 'Cannot create user in hierarchy unit outside your scope');
            }

            // Create user
            $user = User::create([
                'name' => $name,
                'email' => $email,
                'password' => Hash::make($password),
                'status' => 'active',
                'hierarchy_unit_id' => $hierarchyUnitId,
                'password_change_required' => true,
                'created_by' => $createdBy->id
            ]);

            // Audit log (MANDATORY)
            $this->audit->logEntityOperation(
                $createdBy,
                'CREATE',
                'User',
                $user->id,
                null,
                [
                    'name' => $name,
                    'email' => $email,
                    'status' => 'active',
                    'hierarchy_unit_id' => $hierarchyUnitId,
                    'hierarchy_unit_name' => $hierarchyUnit->name
                ]
            );

            DB::commit();
            Log::info("User created: {$user->id} ({$user->email}) by {$createdBy->id} in hierarchy unit {$hierarchyUnitId}");

            return $user;
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("User creation failed: {$e->getMessage()}", [
                'email' => $email,
                'hierarchy_unit_id' => $hierarchyUnitId,
                'created_by' => $createdBy->id
            ]);
            throw $e;
        }
    }

    /**
     * Update user profile
     * 
     * ALLOWED FIELDS: name, email, hierarchy_unit_id
     * FORBIDDEN: Any professional data (AGPR, designation, credits, etc.)
     */
    public function updateUser(
        User $user,
        array $data,
        User $updatedBy
    ): User {
        DB::beginTransaction();
        try {
            $oldValues = $user->only(['name', 'email', 'hierarchy_unit_id']);

            // Whitelist: Only allow updating system identity fields
            $allowedFields = ['name', 'email', 'hierarchy_unit_id'];
            $updateData = array_intersect_key($data, array_flip($allowedFields));

            // If hierarchy_unit_id is being changed, validate access
            if (isset($updateData['hierarchy_unit_id']) && $updateData['hierarchy_unit_id'] !== $user->hierarchy_unit_id) {
                if (!$this->hierarchyScope->canAccessUnit($updatedBy, $updateData['hierarchy_unit_id'])) {
                    throw new \UnauthorizedHttpException('', 'Cannot move user to hierarchy unit outside your scope');
                }
            }

            $user->update($updateData);

            // Audit log
            $this->audit->logEntityOperation(
                $updatedBy,
                'UPDATE',
                'User',
                $user->id,
                $oldValues,
                $user->only(['name', 'email', 'hierarchy_unit_id'])
            );

            DB::commit();
            Log::info("User updated: {$user->id} by {$updatedBy->id}");

            return $user->fresh();
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("User update failed: {$e->getMessage()}", ['user_id' => $user->id]);
            throw $e;
        }
    }

    /**
     * Assign role to user
     * 
     * CRITICAL RULES:
     * - Users receive roles ONLY (never direct permissions)
     * - Roles receive permissions (role_permission table)
     * - Authorization = Role + Permission + Hierarchy
     */
    public function assignRole(
        User $user,
        string $roleCode,
        User $assignedBy,
        \DateTime $validFrom,
        ?\DateTime $validTo = null,
        ?string $justification = null
    ): bool {
        $role = Role::where('code', $roleCode)->where('is_active', true)->first();
        
        if (!$role) {
            Log::warning("Attempted to assign non-existent role: {$roleCode}", [
                'user_id' => $user->id,
                'assigned_by' => $assignedBy->id
            ]);
            return false;
        }

        DB::beginTransaction();
        try {
            // Check max count constraint (e.g., SADM limited to 3)
            if ($role->max_count) {
                $currentCount = DB::table('user_role')
                    ->where('role_id', $role->id)
                    ->where('is_active', true)
                    ->where(function($query) {
                        $query->whereNull('valid_to')
                            ->orWhere('valid_to', '>=', now());
                    })
                    ->count();
                
                if ($currentCount >= $role->max_count) {
                    Log::warning("Role {$roleCode} max count ({$role->max_count}) exceeded", [
                        'current_count' => $currentCount,
                        'user_id' => $user->id
                    ]);
                    return false;
                }
            }

            // Deactivate existing active assignments for this role (if any)
            DB::table('user_role')
                ->where('user_id', $user->id)
                ->where('role_id', $role->id)
                ->where('is_active', true)
                ->update(['is_active' => false, 'updated_at' => now()]);

            // Create new role assignment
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

            // Audit log (MANDATORY)
            $this->audit->logEntityOperation(
                $assignedBy,
                'ASSIGN_ROLE',
                'User',
                $user->id,
                null,
                [
                    'role_code' => $roleCode,
                    'role_name' => $role->name,
                    'valid_from' => $validFrom->format('Y-m-d H:i:s'),
                    'valid_to' => $validTo?->format('Y-m-d H:i:s'),
                    'justification' => $justification
                ]
            );

            DB::commit();
            Log::info("Role {$roleCode} assigned to user {$user->id} by {$assignedBy->id}");

            return true;
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Role assignment failed: {$e->getMessage()}", [
                'user_id' => $user->id,
                'role_code' => $roleCode
            ]);
            return false;
        }
    }

    /**
     * Revoke role from user
     */
    public function revokeRole(
        User $user,
        string $roleCode,
        User $revokedBy,
        ?string $reason = null
    ): bool {
        $role = Role::where('code', $roleCode)->first();
        
        if (!$role) {
            return false;
        }

        DB::beginTransaction();
        try {
            $affected = DB::table('user_role')
                ->where('user_id', $user->id)
                ->where('role_id', $role->id)
                ->where('is_active', true)
                ->update([
                    'is_active' => false,
                    'valid_to' => now(),
                    'updated_at' => now()
                ]);

            if ($affected === 0) {
                DB::rollBack();
                Log::warning("Role {$roleCode} not active for user {$user->id}");
                return false;
            }

            // Audit log
            $this->audit->logEntityOperation(
                $revokedBy,
                'REVOKE_ROLE',
                'User',
                $user->id,
                ['role_code' => $roleCode],
                ['reason' => $reason, 'revoked_at' => now()]
            );

            DB::commit();
            Log::info("Role {$roleCode} revoked from user {$user->id} by {$revokedBy->id}. Reason: {$reason}");

            return true;
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Role revocation failed: {$e->getMessage()}");
            return false;
        }
    }

    /**
     * Update user status
     * 
     * Status rules:
     * - active → login allowed
     * - suspended → login blocked
     * - locked → login blocked + flagged for security
     */
    public function updateStatus(
        User $user,
        string $newStatus,
        User $updatedBy,
        ?string $reason = null
    ): bool {
        if (!in_array($newStatus, ['active', 'suspended', 'locked'])) {
            throw new \InvalidArgumentException("Invalid status: {$newStatus}");
        }

        DB::beginTransaction();
        try {
            $oldStatus = $user->status;

            // Update status
            $updateData = ['status' => $newStatus];

            if ($newStatus === 'locked') {
                $updateData['locked_at'] = now();
                $updateData['locked_reason'] = $reason;
            } elseif ($newStatus === 'suspended') {
                $updateData['suspended_at'] = now();
                $updateData['suspended_by'] = $updatedBy->id;
                $updateData['suspension_reason'] = $reason;
            } elseif ($newStatus === 'active') {
                // Clear lock/suspension data
                $updateData['locked_at'] = null;
                $updateData['locked_reason'] = null;
                $updateData['suspended_at'] = null;
                $updateData['suspended_by'] = null;
                $updateData['suspension_reason'] = null;
            }

            $user->update($updateData);

            // Audit log (MANDATORY)
            $this->audit->logEntityOperation(
                $updatedBy,
                'UPDATE_STATUS',
                'User',
                $user->id,
                ['status' => $oldStatus],
                ['status' => $newStatus, 'reason' => $reason]
            );

            // If locking account, log as security violation
            if ($newStatus === 'locked') {
                $this->audit->logSecurityViolation(
                    $user,
                    'ACCOUNT_LOCKED',
                    "Account locked by {$updatedBy->name}: {$reason}",
                    ['locked_by' => $updatedBy->id, 'old_status' => $oldStatus],
                    'high'
                );
            }

            DB::commit();
            Log::warning("User {$user->id} status changed: {$oldStatus} → {$newStatus} by {$updatedBy->id}. Reason: {$reason}");

            return true;
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Status update failed: {$e->getMessage()}");
            return false;
        }
    }

    /**
     * Record login attempt
     * 
     * MANDATORY AUDIT:
     * - Successful login
     * - Failed login
     * - Auto-lock after 5 failed attempts
     */
    public function recordLoginAttempt(User $user, bool $successful, ?string $ip = null): void
    {
        $ip = $ip ?? request()->ip();

        if ($successful) {
            $user->update([
                'last_login_at' => now(),
                'last_login_ip' => $ip,
                'failed_login_attempts' => 0
            ]);

            // Audit log: Successful login
            $this->audit->logEntityOperation(
                $user,
                'LOGIN',
                'User',
                $user->id,
                null,
                ['ip' => $ip, 'timestamp' => now()]
            );

            Log::info("User {$user->id} logged in from {$ip}");
        } else {
            $user->increment('failed_login_attempts');

            // Audit log: Failed login
            $this->audit->logEntityOperation(
                $user,
                'LOGIN_FAILED',
                'User',
                $user->id,
                null,
                [
                    'ip' => $ip,
                    'failed_attempts' => $user->failed_login_attempts,
                    'timestamp' => now()
                ]
            );

            // Auto-lock after 5 failed attempts
            if ($user->failed_login_attempts >= 5) {
                $this->updateStatus(
                    $user,
                    'locked',
                    $user, // Self-lock
                    'Exceeded maximum failed login attempts (5)'
                );

                Log::warning("User {$user->id} auto-locked after 5 failed login attempts from {$ip}");
            } else {
                Log::warning("Failed login attempt for user {$user->id} from {$ip}. Attempts: {$user->failed_login_attempts}/5");
            }
        }
    }

    /**
     * Record logout
     */
    public function recordLogout(User $user): void
    {
        // Audit log: Logout
        $this->audit->logEntityOperation(
            $user,
            'LOGOUT',
            'User',
            $user->id,
            null,
            ['timestamp' => now()]
        );

        Log::info("User {$user->id} logged out");
    }

    /**
     * Soft delete user
     * 
     * CRITICAL: Does NOT delete Teacher data if exists
     * User ≠ Teacher (separate entities)
     */
    public function deleteUser(User $user, User $deletedBy): bool
    {
        DB::beginTransaction();
        try {
            $hasTeacherRecord = $user->isTeacher();

            // Soft delete user
            $user->delete();

            // Audit log
            $this->audit->logEntityOperation(
                $deletedBy,
                'DELETE',
                'User',
                $user->id,
                $user->only(['name', 'email', 'status']),
                [
                    'deleted_at' => now(),
                    'has_teacher_record' => $hasTeacherRecord,
                    'teacher_preserved' => $hasTeacherRecord
                ]
            );

            DB::commit();
            Log::warning("User deleted: {$user->id} by {$deletedBy->id}. Teacher record preserved: " . ($hasTeacherRecord ? 'Yes' : 'No'));

            return true;
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("User deletion failed: {$e->getMessage()}");
            return false;
        }
    }
}