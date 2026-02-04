<?php

namespace App\Policies;

use App\Models\User;
use App\Core\Services\Auth\AccessControlService;
use App\Core\Services\Auth\HierarchyScopeService;
use App\Core\Services\Audit\AuditService;

/**
 * Base Policy
 * 
 * All entity policies must extend this class to enforce:
 * 1. RBAC (Role-Based Access Control)
 * 2. PBAC (Permission-Based Access Control)
 * 3. Hierarchy Scope
 * 4. Audit Logging
 * 
 * Why this matters:
 * - Controllers should NEVER contain authorization logic
 * - Policies are the single source of truth for "can user do X?"
 * - All policies must check: Role → Permission → Hierarchy → Audit
 */
abstract class BasePolicy
{
    protected AccessControlService $accessControl;
    protected HierarchyScopeService $hierarchyScope;
    protected AuditService $audit;

    public function __construct(
        AccessControlService $accessControl,
        HierarchyScopeService $hierarchyScope,
        AuditService $audit
    ) {
        $this->accessControl = $accessControl;
        $this->hierarchyScope = $hierarchyScope;
        $this->audit = $audit;
    }

    /**
     * Authorize action with full enforcement stack
     * 
     * @param User $user
     * @param string $permission Permission code (e.g., 'teachers.update')
     * @param mixed $resource Resource instance or ID
     * @return bool
     */
    protected function authorizeAction(User $user, string $permission, $resource = null): bool
    {
        $resourceType = $this->getResourceType($resource);
        $resourceId = $this->getResourceId($resource);

        // Step 1: RBAC + PBAC check via AccessControlService
        $authorized = $this->accessControl->authorize(
            $user,
            $permission,
            $resourceType,
            $resourceId
        );

        // Audit is handled internally by AccessControlService
        return $authorized;
    }

    /**
     * Check if user can access resource based on hierarchy
     */
    protected function canAccessResourceHierarchy(User $user, $resource): bool
    {
        $resourceType = $this->getResourceType($resource);
        return $this->hierarchyScope->canAccessResource($user, $resourceType, $resource);
    }

    /**
     * Extract resource type from resource
     */
    protected function getResourceType($resource): ?string
    {
        if (is_object($resource)) {
            return class_basename(get_class($resource));
        }
        return null;
    }

    /**
     * Extract resource ID from resource
     */
    protected function getResourceId($resource): ?int
    {
        if (is_numeric($resource)) {
            return (int) $resource;
        }
        if (is_object($resource) && isset($resource->id)) {
            return $resource->id;
        }
        return null;
    }

    /**
     * Check if user is viewing their own resource (self-access)
     */
    protected function isOwnResource(User $user, $resource): bool
    {
        if (!is_object($resource)) {
            return false;
        }

        // Check if resource has user_id and it matches
        if (isset($resource->user_id)) {
            return $resource->user_id === $user->id;
        }

        return false;
    }

    /**
     * DPB read-only check
     * DPB can view everything but cannot modify
     */
    protected function isDPBReadOnly(User $user, string $action): bool
    {
        if (!$user->hasRole('DPB')) {
            return false;
        }

        // DPB can only perform read actions and specific DPB actions
        $allowedActions = ['view', 'viewAny', 'verify', 'approve', 'reject'];
        return in_array($action, $allowedActions);
    }
}