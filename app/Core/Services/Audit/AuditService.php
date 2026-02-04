<?php

namespace App\Core\Services\Audit;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Audit Service
 * 
 * Purpose: Record all authorization-sensitive actions in immutable audit log
 * 
 * Requirements:
 * - Every permission check must be audited
 * - No silent failures
 * - Audit records are immutable after 30 days
 * - 7-year retention policy
 */
class AuditService
{
    /**
     * Log access attempt (granted or denied)
     */
    public function logAccess(
        User $user,
        string $permission,
        string $result,
        ?string $entityType = null,
        ?int $entityId = null,
        ?string $denialReason = null
    ): void {
        $roleCode = $this->getUserPrimaryRole($user);

        DB::table('access_logs')->insert([
            'user_id' => $user->id,
            'role_code' => $roleCode,
            'permission_code' => $permission,
            'action' => $permission,
            'resource_type' => $entityType,
            'resource_id' => $entityId,
            'result' => $result,
            'denial_reason' => $denialReason,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'request_method' => request()->method(),
            'request_url' => request()->fullUrl(),
            'created_at' => now()
        ]);

        // Log to Laravel log for real-time monitoring
        if ($result === 'denied') {
            Log::warning("Access denied: User {$user->id} ({$roleCode}) attempted {$permission} on {$entityType}:{$entityId}. Reason: {$denialReason}");
        }
    }

    /**
     * Log successful action
     */
    public function logGranted(
        User $user,
        string $permission,
        ?string $entityType = null,
        ?int $entityId = null
    ): void {
        $this->logAccess($user, $permission, 'granted', $entityType, $entityId);
    }

    /**
     * Log denied action
     */
    public function logDenied(
        User $user,
        string $permission,
        string $reason,
        ?string $entityType = null,
        ?int $entityId = null
    ): void {
        $this->logAccess($user, $permission, 'denied', $entityType, $entityId, $reason);
    }

    /**
     * Log entity operation (CRUD)
     */
    public function logEntityOperation(
        User $user,
        string $operation,
        string $entityType,
        int $entityId,
        ?array $oldValues = null,
        ?array $newValues = null
    ): void {
        DB::table('audit_logs')->insert([
            'user_id' => $user->id,
            'action' => strtoupper($operation),
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'old_values' => $oldValues ? json_encode($oldValues) : null,
            'new_values' => $newValues ? json_encode($newValues) : null,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'created_at' => now()
        ]);
    }

    /**
     * Log security violation
     */
    public function logSecurityViolation(
        User $user,
        string $violationType,
        string $description,
        array $contextData = [],
        string $severity = 'medium'
    ): void {
        DB::table('security_violations')->insert([
            'user_id' => $user->id,
            'violation_type' => $violationType,
            'description' => $description,
            'context_data' => json_encode($contextData),
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'severity' => $severity,
            'is_investigated' => false,
            'created_at' => now()
        ]);

        Log::error("Security violation: {$violationType} by user {$user->id}. {$description}");
    }

    /**
     * Get user's primary role for logging
     */
    private function getUserPrimaryRole(User $user): ?string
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
            ->orderBy('roles.hierarchy_level', 'asc')
            ->value('roles.code');
    }

    /**
     * Check if audit record is immutable (older than 30 days)
     */
    public function isImmutable(int $auditLogId): bool
    {
        $createdAt = DB::table('audit_logs')
            ->where('id', $auditLogId)
            ->value('created_at');

        if (!$createdAt) {
            return false;
        }

        $immutableAfterDays = config('tlms.audit.immutable_after_days', 30);
        return now()->diffInDays($createdAt) >= $immutableAfterDays;
    }

    /**
     * Get user's access history
     */
    public function getUserAccessHistory(User $user, int $days = 30): array
    {
        return DB::table('access_logs')
            ->where('user_id', $user->id)
            ->where('created_at', '>=', now()->subDays($days))
            ->orderBy('created_at', 'desc')
            ->get()
            ->toArray();
    }

    /**
     * Get denied access attempts for monitoring
     */
    public function getDeniedAccessAttempts(int $days = 7): array
    {
        return DB::table('access_logs')
            ->where('result', 'denied')
            ->where('created_at', '>=', now()->subDays($days))
            ->orderBy('created_at', 'desc')
            ->get()
            ->toArray();
    }

    /**
     * Get security violations for investigation
     */
    public function getSecurityViolations(bool $uninvestigatedOnly = true, int $days = 30): array
    {
        $query = DB::table('security_violations')
            ->where('created_at', '>=', now()->subDays($days));

        if ($uninvestigatedOnly) {
            $query->where('is_investigated', false);
        }

        return $query->orderBy('severity', 'desc')
            ->orderBy('created_at', 'desc')
            ->get()
            ->toArray();
    }
}