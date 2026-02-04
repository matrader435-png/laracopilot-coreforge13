<?php

namespace App\Core\Services\Auth;

use App\Models\User;
use App\Models\HierarchyUnit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class HierarchyService
{
    /**
     * Check if user can access specific hierarchy unit
     */
    public function canAccessUnit(User $user, int $hierarchyUnitId): bool
    {
        // Super Admin has access to everything
        if ($user->hasRole('SADM')) {
            return true;
        }

        // DPB has read-only access to everything (enforced at policy level)
        if ($user->hasRole('DPB')) {
            return true;
        }

        // Check if unit is within user's assigned hierarchy
        return DB::table('hierarchy_units as target')
            ->join('user_hierarchy_assignments as uha', function($join) {
                $join->on(DB::raw("target.path <@ (SELECT path FROM hierarchy_units WHERE id = uha.hierarchy_unit_id)"), DB::raw(''), DB::raw(''));
            })
            ->where('target.id', $hierarchyUnitId)
            ->where('uha.user_id', $user->id)
            ->where('uha.is_active', true)
            ->where(function($query) {
                $query->whereNull('uha.valid_to')
                    ->orWhere('uha.valid_to', '>=', now());
            })
            ->where('uha.valid_from', '<=', now())
            ->exists();
    }

    /**
     * Get all hierarchy unit IDs accessible by user
     */
    public function getAccessibleUnitIds(User $user): array
    {
        // Super Admin can access everything
        if ($user->hasRole('SADM')) {
            return HierarchyUnit::pluck('id')->toArray();
        }

        // DPB can access everything (read-only)
        if ($user->hasRole('DPB')) {
            return HierarchyUnit::pluck('id')->toArray();
        }

        // Get all units that are descendants of user's assigned units
        return DB::table('hierarchy_units as h')
            ->join('user_hierarchy_assignments as uha', function($join) {
                $join->on(DB::raw("h.path <@ (SELECT path FROM hierarchy_units WHERE id = uha.hierarchy_unit_id)"), DB::raw(''), DB::raw(''));
            })
            ->where('uha.user_id', $user->id)
            ->where('uha.is_active', true)
            ->where(function($query) {
                $query->whereNull('uha.valid_to')
                    ->orWhere('uha.valid_to', '>=', now());
            })
            ->where('uha.valid_from', '<=', now())
            ->distinct()
            ->pluck('h.id')
            ->toArray();
    }

    /**
     * Validate hierarchy boundary (prevent upward access)
     */
    public function validateHierarchyBoundary(User $user, int $targetUnitId): bool
    {
        // Super Admin bypass
        if ($user->hasRole('SADM')) {
            return true;
        }

        $userLevel = $this->getUserLowestLevel($user);
        $targetLevel = HierarchyUnit::where('id', $targetUnitId)->value('level');

        // Users cannot access units at higher levels (lower number = higher level)
        if ($targetLevel < $userLevel) {
            $this->logHierarchyViolation($user, 'UPWARD_ACCESS', $targetUnitId);
            return false;
        }

        return true;
    }

    /**
     * Get user's lowest hierarchy level
     */
    private function getUserLowestLevel(User $user): int
    {
        return DB::table('hierarchy_units')
            ->join('user_hierarchy_assignments', 'hierarchy_units.id', '=', 'user_hierarchy_assignments.hierarchy_unit_id')
            ->where('user_hierarchy_assignments.user_id', $user->id)
            ->where('user_hierarchy_assignments.is_active', true)
            ->min('hierarchy_units.level') ?? 5;
    }

    /**
     * Assign user to hierarchy unit with role
     */
    public function assignUserToUnit(
        User $user,
        int $hierarchyUnitId,
        int $roleId,
        User $assignedBy,
        string $scopeType = 'all',
        ?array $scopeMetadata = null,
        ?\DateTime $validFrom = null,
        ?\DateTime $validTo = null
    ): bool {
        // Verify hierarchy unit exists
        $unit = HierarchyUnit::find($hierarchyUnitId);
        if (!$unit) {
            Log::warning("Attempted to assign user to non-existent hierarchy unit: {$hierarchyUnitId}");
            return false;
        }

        // Deactivate existing assignments for same unit and role
        DB::table('user_hierarchy_assignments')
            ->where('user_id', $user->id)
            ->where('hierarchy_unit_id', $hierarchyUnitId)
            ->where('role_id', $roleId)
            ->where('is_active', true)
            ->update(['is_active' => false]);

        // Create new assignment
        DB::table('user_hierarchy_assignments')->insert([
            'user_id' => $user->id,
            'hierarchy_unit_id' => $hierarchyUnitId,
            'role_id' => $roleId,
            'scope_type' => $scopeType,
            'scope_metadata' => $scopeMetadata ? json_encode($scopeMetadata) : null,
            'assigned_by' => $assignedBy->id,
            'valid_from' => $validFrom ?? now(),
            'valid_to' => $validTo,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now()
        ]);

        Log::info("User {$user->id} assigned to hierarchy unit {$hierarchyUnitId} with role {$roleId} by {$assignedBy->id}");
        return true;
    }

    /**
     * Check if user can access resource based on hierarchy
     */
    public function canAccessResource(User $user, string $resourceType, int $resourceId): bool
    {
        // This will be implemented for specific resource types (Teacher, TrainingProgram, etc.)
        // For now, return true - will be refined in resource-specific policies
        return true;
    }

    /**
     * Log hierarchy violation
     */
    private function logHierarchyViolation(User $user, string $violationType, int $targetUnitId): void
    {
        DB::table('security_violations')->insert([
            'user_id' => $user->id,
            'violation_type' => 'HIERARCHY_BREACH',
            'description' => "User attempted {$violationType} to hierarchy unit {$targetUnitId}",
            'context_data' => json_encode([
                'target_unit_id' => $targetUnitId,
                'user_level' => $this->getUserLowestLevel($user),
                'accessible_units' => $this->getAccessibleUnitIds($user)
            ]),
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'severity' => 'high',
            'created_at' => now()
        ]);

        Log::warning("Hierarchy violation by user {$user->id}: {$violationType} to unit {$targetUnitId}");
    }
}