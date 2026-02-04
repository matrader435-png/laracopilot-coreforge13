<?php

namespace App\Core\Services\Auth;

use App\Models\User;
use App\Models\HierarchyUnit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Hierarchy Scope Service
 * 
 * Purpose: Determine what organizational units and resources a user can access
 * based on their position in the FDE organizational hierarchy.
 * 
 * Rules:
 * - Users can only access data at their level or below (downward visibility)
 * - Lateral access is prohibited (School Head A cannot see School Head B's data)
 * - Upward access is strictly forbidden (School Head cannot access Directorate data)
 * - Super Admin has full access but is audited
 * - DPB has read-only access to all for verification purposes
 */
class HierarchyScopeService
{
    /**
     * Resolve user's organizational level in hierarchy
     * Returns the LOWEST level (highest number) where user has assignment
     */
    public function resolveUserLevel(User $user): int
    {
        // Cache key for performance
        $cacheKey = "user_level_{$user->id}";
        
        return Cache::remember($cacheKey, 3600, function() use ($user) {
            // Super Admin is at L0
            if ($user->hasRole('SADM')) {
                return 0;
            }

            // Get minimum level from user's hierarchy assignments
            $level = DB::table('hierarchy_units')
                ->join('user_hierarchy_assignments', 'hierarchy_units.id', '=', 'user_hierarchy_assignments.hierarchy_unit_id')
                ->where('user_hierarchy_assignments.user_id', $user->id)
                ->where('user_hierarchy_assignments.is_active', true)
                ->where(function($query) {
                    $query->whereNull('user_hierarchy_assignments.valid_to')
                        ->orWhere('user_hierarchy_assignments.valid_to', '>=', now());
                })
                ->where('user_hierarchy_assignments.valid_from', '<=', now())
                ->min('hierarchy_units.level');

            // Default to L5 (Individual) if no assignment found
            return $level ?? 5;
        });
    }

    /**
     * Get all hierarchy unit IDs that user can access (downward visibility)
     */
    public function getAccessibleUnitIds(User $user): array
    {
        $cacheKey = "user_accessible_units_{$user->id}";
        
        return Cache::remember($cacheKey, 3600, function() use ($user) {
            // Super Admin can access everything
            if ($user->hasRole('SADM')) {
                return HierarchyUnit::where('is_active', true)->pluck('id')->toArray();
            }

            // DPB can access everything (read-only enforced at policy level)
            if ($user->hasRole('DPB')) {
                return HierarchyUnit::where('is_active', true)->pluck('id')->toArray();
            }

            // For other users, get assigned units and all their descendants
            // Using PostgreSQL ltree <@ operator (is descendant of)
            $accessibleIds = DB::table('hierarchy_units as h')
                ->join('user_hierarchy_assignments as uha', function($join) {
                    // Get all units whose path is descendant of user's assigned unit
                    $join->on(DB::raw("h.path <@ (SELECT path FROM hierarchy_units WHERE id = uha.hierarchy_unit_id)"), DB::raw(''), DB::raw(''));
                })
                ->where('uha.user_id', $user->id)
                ->where('uha.is_active', true)
                ->where('h.is_active', true)
                ->where(function($query) {
                    $query->whereNull('uha.valid_to')
                        ->orWhere('uha.valid_to', '>=', now());
                })
                ->where('uha.valid_from', '<=', now())
                ->distinct()
                ->pluck('h.id')
                ->toArray();

            return $accessibleIds;
        });
    }

    /**
     * Check if user can access specific hierarchy unit
     */
    public function canAccessUnit(User $user, int $hierarchyUnitId): bool
    {
        $accessibleIds = $this->getAccessibleUnitIds($user);
        return in_array($hierarchyUnitId, $accessibleIds);
    }

    /**
     * Validate hierarchy boundary - prevent upward or lateral access
     * Returns TRUE if access is allowed, FALSE if it violates hierarchy rules
     */
    public function validateHierarchyBoundary(User $user, int $targetUnitId): bool
    {
        // Super Admin bypass (but still audited)
        if ($user->hasRole('SADM')) {
            return true;
        }

        // Get user's level
        $userLevel = $this->resolveUserLevel($user);
        
        // Get target unit's level
        $targetLevel = HierarchyUnit::where('id', $targetUnitId)->value('level');

        if ($targetLevel === null) {
            Log::warning("Hierarchy validation failed: Target unit {$targetUnitId} not found");
            return false;
        }

        // Rule: Users cannot access units at HIGHER organizational levels (lower number)
        // Example: School Head (L4) cannot access Regional Office (L2)
        if ($targetLevel < $userLevel) {
            $this->auditHierarchyViolation($user, 'UPWARD_ACCESS_ATTEMPT', $targetUnitId, [
                'user_level' => $userLevel,
                'target_level' => $targetLevel,
                'reason' => 'Attempted to access higher organizational level'
            ]);
            return false;
        }

        // Rule: Users can only access units in their tree (downward visibility)
        if (!$this->canAccessUnit($user, $targetUnitId)) {
            $this->auditHierarchyViolation($user, 'LATERAL_ACCESS_ATTEMPT', $targetUnitId, [
                'user_level' => $userLevel,
                'target_level' => $targetLevel,
                'reason' => 'Attempted to access unit outside assigned hierarchy tree'
            ]);
            return false;
        }

        return true;
    }

    /**
     * Get subordinate units for a user (direct reports)
     */
    public function getSubordinateUnits(User $user): array
    {
        $cacheKey = "user_subordinates_{$user->id}";
        
        return Cache::remember($cacheKey, 3600, function() use ($user) {
            $accessibleIds = $this->getAccessibleUnitIds($user);
            
            return HierarchyUnit::whereIn('id', $accessibleIds)
                ->where('is_active', true)
                ->orderBy('level')
                ->orderBy('name')
                ->get()
                ->toArray();
        });
    }

    /**
     * Apply hierarchy scope to Eloquent query
     * Usage: $query->where(function($q) use ($user) { $this->applyScope($q, $user, 'school_id'); })
     */
    public function applyScope($query, User $user, string $hierarchyColumn = 'hierarchy_unit_id')
    {
        // Super Admin sees everything
        if ($user->hasRole('SADM')) {
            return $query;
        }

        // DPB sees everything
        if ($user->hasRole('DPB')) {
            return $query;
        }

        // Apply hierarchy filter
        $accessibleIds = $this->getAccessibleUnitIds($user);
        
        if (empty($accessibleIds)) {
            // User has no hierarchy assignments - return no results
            return $query->whereRaw('1 = 0');
        }

        return $query->whereIn($hierarchyColumn, $accessibleIds);
    }

    /**
     * Check if user can access specific resource based on its hierarchy unit
     */
    public function canAccessResource(User $user, string $resourceType, $resource): bool
    {
        // Super Admin can access everything
        if ($user->hasRole('SADM')) {
            return true;
        }

        // Teachers can only access their own resources
        if ($user->hasRole('TCH')) {
            return $this->isOwnResource($user, $resourceType, $resource);
        }

        // Extract hierarchy unit ID from resource
        $hierarchyUnitId = $this->extractHierarchyUnitId($resourceType, $resource);
        
        if (!$hierarchyUnitId) {
            Log::warning("Could not extract hierarchy unit from {$resourceType}");
            return false;
        }

        // Check if user can access this hierarchy unit
        return $this->canAccessUnit($user, $hierarchyUnitId);
    }

    /**
     * Extract hierarchy unit ID from resource
     */
    private function extractHierarchyUnitId(string $resourceType, $resource): ?int
    {
        // Map resource types to hierarchy unit column
        $hierarchyMappings = [
            'Teacher' => 'school_id',
            'TrainingProgram' => 'training_center_id',
            'Enrollment' => 'school_id', // Via teacher relationship
            'Credit' => 'school_id', // Via teacher relationship
            'Promotion' => 'school_id', // Via teacher relationship
        ];

        if (!isset($hierarchyMappings[$resourceType])) {
            return null;
        }

        $column = $hierarchyMappings[$resourceType];

        // If resource is an object/model
        if (is_object($resource)) {
            return $resource->{$column} ?? null;
        }

        // If resource is an ID, query database
        if (is_numeric($resource)) {
            $table = strtolower($resourceType) . 's';
            return DB::table($table)->where('id', $resource)->value($column);
        }

        return null;
    }

    /**
     * Check if resource belongs to user (self-access)
     */
    private function isOwnResource(User $user, string $resourceType, $resource): bool
    {
        // Teachers accessing their own records
        if ($resourceType === 'Teacher') {
            if (is_object($resource)) {
                return $resource->user_id === $user->id;
            }
            if (is_numeric($resource)) {
                return DB::table('teachers')->where('id', $resource)->where('user_id', $user->id)->exists();
            }
        }

        // Other resources - check via teacher relationship
        // Will be implemented in specific resource policies
        return false;
    }

    /**
     * Audit hierarchy violation
     */
    private function auditHierarchyViolation(User $user, string $violationType, int $targetUnitId, array $context): void
    {
        DB::table('security_violations')->insert([
            'user_id' => $user->id,
            'violation_type' => 'HIERARCHY_BREACH',
            'description' => "{$violationType}: User attempted to access unit {$targetUnitId}",
            'context_data' => json_encode(array_merge($context, [
                'accessible_units' => $this->getAccessibleUnitIds($user),
                'user_roles' => $user->activeRoles()->pluck('code')->toArray()
            ])),
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'severity' => 'high',
            'is_investigated' => false,
            'created_at' => now()
        ]);

        Log::warning("Hierarchy violation: {$violationType} by user {$user->id} on unit {$targetUnitId}");
    }

    /**
     * Clear user's hierarchy cache (call after role/assignment changes)
     */
    public function clearUserCache(User $user): void
    {
        Cache::forget("user_level_{$user->id}");
        Cache::forget("user_accessible_units_{$user->id}");
        Cache::forget("user_subordinates_{$user->id}");
    }

    /**
     * Get hierarchy tree for user (for UI dropdowns)
     */
    public function getUserHierarchyTree(User $user): array
    {
        $accessibleIds = $this->getAccessibleUnitIds($user);
        
        $units = HierarchyUnit::whereIn('id', $accessibleIds)
            ->where('is_active', true)
            ->orderBy('path')
            ->get(['id', 'name', 'type', 'level', 'parent_id', 'code']);

        return $this->buildTree($units->toArray());
    }

    /**
     * Build hierarchical tree structure
     */
    private function buildTree(array $units, ?int $parentId = null): array
    {
        $tree = [];
        
        foreach ($units as $unit) {
            if ($unit['parent_id'] === $parentId) {
                $children = $this->buildTree($units, $unit['id']);
                if (!empty($children)) {
                    $unit['children'] = $children;
                }
                $tree[] = $unit;
            }
        }
        
        return $tree;
    }
}