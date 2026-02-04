<?php

namespace App\Core\Services\Auth;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AccessControlService
{
    private RBACService $rbacService;
    private HierarchyService $hierarchyService;

    public function __construct(RBACService $rbacService, HierarchyService $hierarchyService)
    {
        $this->rbacService = $rbacService;
        $this->hierarchyService = $hierarchyService;
    }

    /**
     * Complete authorization check (RBAC + PBAC)
     */
    public function authorize(User $user, string $permissionCode, $resource = null, int $resourceId = null): bool
    {
        // Step 1: RBAC - Check if user has permission
        if (!$this->rbacService->hasPermission($user, $permissionCode)) {
            $this->logAccessDenied($user, $permissionCode, 'PERMISSION_DENIED', $resource, $resourceId);
            return false;
        }

        // Step 2: PBAC - Check hierarchy if required
        if ($this->rbacService->requiresHierarchyCheck($permissionCode) && $resource) {
            $hierarchyUnitId = $this->extractHierarchyUnit($resource, $resourceId);
            
            if ($hierarchyUnitId && !$this->hierarchyService->canAccessUnit($user, $hierarchyUnitId)) {
                $this->logAccessDenied($user, $permissionCode, 'HIERARCHY_DENIED', $resource, $resourceId);
                return false;
            }

            // Validate hierarchy boundary (no upward access)
            if ($hierarchyUnitId && !$this->hierarchyService->validateHierarchyBoundary($user, $hierarchyUnitId)) {
                $this->logAccessDenied($user, $permissionCode, 'HIERARCHY_BOUNDARY_VIOLATION', $resource, $resourceId);
                return false;
            }
        }

        // Step 3: Context validation (time-based, IP-based if needed)
        // Future enhancement

        // Step 4: Log successful access
        $this->logAccessGranted($user, $permissionCode, $resource, $resourceId);

        return true;
    }

    /**
     * Extract hierarchy unit ID from resource
     */
    private function extractHierarchyUnit($resource, ?int $resourceId): ?int
    {
        if (!$resourceId) {
            return null;
        }

        // Map resource types to their hierarchy unit relationship
        $hierarchyMappings = [
            'Teacher' => 'school_id',
            'TrainingProgram' => 'training_center_id',
            'School' => 'id'
        ];

        if (isset($hierarchyMappings[$resource])) {
            $table = strtolower($resource) . 's';
            $column = $hierarchyMappings[$resource];
            
            return DB::table($table)->where('id', $resourceId)->value($column);
        }

        return null;
    }

    /**
     * Log access granted
     */
    private function logAccessGranted(User $user, string $permissionCode, $resource, $resourceId): void
    {
        DB::table('access_logs')->insert([
            'user_id' => $user->id,
            'role_code' => $this->getUserPrimaryRole($user),
            'permission_code' => $permissionCode,
            'action' => $permissionCode,
            'resource_type' => $resource,
            'resource_id' => $resourceId,
            'result' => 'granted',
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'request_method' => request()->method(),
            'request_url' => request()->fullUrl(),
            'created_at' => now()
        ]);
    }

    /**
     * Log access denied
     */
    private function logAccessDenied(User $user, string $permissionCode, string $reason, $resource, $resourceId): void
    {
        DB::table('access_logs')->insert([
            'user_id' => $user->id,
            'role_code' => $this->getUserPrimaryRole($user),
            'permission_code' => $permissionCode,
            'action' => $permissionCode,
            'resource_type' => $resource,
            'resource_id' => $resourceId,
            'result' => 'denied',
            'denial_reason' => $reason,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'request_method' => request()->method(),
            'request_url' => request()->fullUrl(),
            'created_at' => now()
        ]);

        Log::warning("Access denied for user {$user->id}: {$reason} on {$permissionCode}");
    }

    /**
     * Get user's primary role (for logging)
     */
    private function getUserPrimaryRole(User $user): ?string
    {
        return DB::table('roles')
            ->join('user_role', 'roles.id', '=', 'user_role.role_id')
            ->where('user_role.user_id', $user->id)
            ->where('user_role.is_active', true)
            ->orderBy('roles.hierarchy_level', 'asc')
            ->value('roles.code');
    }

    /**
     * Check if user can perform action on specific resource
     */
    public function can(User $user, string $action, $resource, ?int $resourceId = null): bool
    {
        // Map action to permission code
        $permissionCode = $this->buildPermissionCode($resource, $action);
        
        return $this->authorize($user, $permissionCode, $resource, $resourceId);
    }

    /**
     * Build permission code from resource and action
     */
    private function buildPermissionCode($resource, string $action): string
    {
        $module = strtolower(is_string($resource) ? $resource : class_basename($resource));
        return "{$module}.{$action}";
    }
}