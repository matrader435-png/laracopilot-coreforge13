<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * User Model
 * 
 * PURPOSE: System access identity ONLY
 * 
 * Responsibilities:
 * - Authentication
 * - Role/Permission linkage
 * - Organizational hierarchy assignment
 * - Session management
 * - Account security
 * 
 * CRITICAL RULE: User ≠ Teacher
 * This model must NEVER contain professional/career data:
 * - NO AGPR number
 * - NO designation
 * - NO service history
 * - NO training records
 * - NO credit hours
 * - NO promotion data
 * 
 * Professional data belongs in Teacher model (separate entity)
 */
class User extends Authenticatable
{
    use HasFactory, Notifiable, SoftDeletes;

    protected $fillable = [
        'name',
        'email',
        'password',
        'status',
        'hierarchy_unit_id',
        'password_change_required',
        'two_factor_enabled',
        'created_by'
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
        'last_login_at' => 'datetime',
        'locked_at' => 'datetime',
        'password_changed_at' => 'datetime',
        'suspended_at' => 'datetime',
        'password_change_required' => 'boolean',
        'two_factor_enabled' => 'boolean',
        'failed_login_attempts' => 'integer',
        'deleted_at' => 'datetime'
    ];

    /**
     * Relationships
     */

    public function roles()
    {
        return $this->belongsToMany(Role::class, 'user_role')
            ->withPivot(['assigned_by', 'valid_from', 'valid_to', 'assignment_justification', 'is_active'])
            ->withTimestamps();
    }

    public function activeRoles()
    {
        return $this->roles()
            ->wherePivot('is_active', true)
            ->where(function($query) {
                $query->whereNull('user_role.valid_to')
                    ->orWhere('user_role.valid_to', '>=', now());
            })
            ->where('user_role.valid_from', '<=', now());
    }

    public function hierarchyUnit()
    {
        return $this->belongsTo(HierarchyUnit::class);
    }

    public function hierarchyAssignments()
    {
        return $this->hasMany(UserHierarchyAssignment::class)
            ->where('is_active', true);
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function suspendedBy()
    {
        return $this->belongsTo(User::class, 'suspended_by');
    }

    /**
     * CRITICAL: User-Teacher relationship (optional)
     * A User MAY have a Teacher record, but they are separate entities
     * Deleting User must NOT cascade to Teacher
     */
    public function teacher()
    {
        return $this->hasOne(Teacher::class);
    }

    /**
     * Check if user is also a teacher (has professional identity)
     */
    public function isTeacher(): bool
    {
        return $this->teacher()->exists();
    }

    /**
     * Role checking methods
     */

    public function hasRole(string $roleCode): bool
    {
        return $this->activeRoles()->where('roles.code', $roleCode)->exists();
    }

    public function hasAnyRole(array $roleCodes): bool
    {
        return $this->activeRoles()->whereIn('roles.code', $roleCodes)->exists();
    }

    public function hasAllRoles(array $roleCodes): bool
    {
        $userRoles = $this->activeRoles()->pluck('roles.code')->toArray();
        return empty(array_diff($roleCodes, $userRoles));
    }

    /**
     * Permission checking methods
     */

    public function hasPermission(string $permissionCode): bool
    {
        return DB::table('permissions')
            ->join('role_permission', 'permissions.id', '=', 'role_permission.permission_id')
            ->join('user_role', 'role_permission.role_id', '=', 'user_role.role_id')
            ->where('user_role.user_id', $this->id)
            ->where('user_role.is_active', true)
            ->where('permissions.code', $permissionCode)
            ->where('permissions.is_active', true)
            ->where('role_permission.is_granted', true)
            ->where(function($query) {
                $query->whereNull('user_role.valid_to')
                    ->orWhere('user_role.valid_to', '>=', now());
            })
            ->where('user_role.valid_from', '<=', now())
            ->exists();
    }

    /**
     * Hierarchy access methods
     */

    public function getAccessibleHierarchyIds(): array
    {
        // Super Admin can access everything
        if ($this->hasRole('SADM')) {
            return HierarchyUnit::where('is_active', true)->pluck('id')->toArray();
        }

        // DPB can access everything (read-only)
        if ($this->hasRole('DPB')) {
            return HierarchyUnit::where('is_active', true)->pluck('id')->toArray();
        }

        // Get units from hierarchy assignments using ltree
        return DB::table('hierarchy_units as h')
            ->join('user_hierarchy_assignments as uha', function($join) {
                $join->on(DB::raw("h.path <@ (SELECT path FROM hierarchy_units WHERE id = uha.hierarchy_unit_id)"), DB::raw(''), DB::raw(''));
            })
            ->where('uha.user_id', $this->id)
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
    }

    public function canAccessHierarchyUnit(int $hierarchyUnitId): bool
    {
        return in_array($hierarchyUnitId, $this->getAccessibleHierarchyIds());
    }

    /**
     * Account status methods
     */

    public function isActive(): bool
    {
        return $this->status === 'active' && !$this->isLocked() && !$this->isSuspended();
    }

    public function isLocked(): bool
    {
        return $this->status === 'locked' || ($this->locked_at !== null);
    }

    public function isSuspended(): bool
    {
        return $this->status === 'suspended' || ($this->suspended_at !== null);
    }

    public function requiresPasswordChange(): bool
    {
        return $this->password_change_required === true;
    }

    /**
     * Security methods
     */

    public function recordLoginAttempt(bool $successful, ?string $ip = null): void
    {
        if ($successful) {
            $this->update([
                'last_login_at' => now(),
                'last_login_ip' => $ip ?? request()->ip(),
                'failed_login_attempts' => 0
            ]);
        } else {
            $this->increment('failed_login_attempts');
            
            // Auto-lock after 5 failed attempts
            if ($this->failed_login_attempts >= 5) {
                $this->lockAccount('Exceeded maximum failed login attempts');
            }
        }
    }

    public function lockAccount(string $reason): void
    {
        $this->update([
            'status' => 'locked',
            'locked_at' => now(),
            'locked_reason' => $reason
        ]);

        // Log security event
        DB::table('security_violations')->insert([
            'user_id' => $this->id,
            'violation_type' => 'ACCOUNT_LOCKED',
            'description' => "Account locked: {$reason}",
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'severity' => 'high',
            'created_at' => now()
        ]);
    }

    public function unlockAccount(): void
    {
        $this->update([
            'status' => 'active',
            'locked_at' => null,
            'locked_reason' => null,
            'failed_login_attempts' => 0
        ]);
    }

    public function suspendAccount(int $suspendedBy, string $reason): void
    {
        $this->update([
            'status' => 'suspended',
            'suspended_at' => now(),
            'suspended_by' => $suspendedBy,
            'suspension_reason' => $reason
        ]);
    }

    public function reactivateAccount(): void
    {
        $this->update([
            'status' => 'active',
            'suspended_at' => null,
            'suspended_by' => null,
            'suspension_reason' => null
        ]);
    }

    public function changePassword(string $newPassword): void
    {
        $this->update([
            'password' => Hash::make($newPassword),
            'password_changed_at' => now(),
            'password_change_required' => false
        ]);
    }

    /**
     * Query scopes
     */

    public function scopeActive($query)
    {
        return $query->where('status', 'active')
            ->whereNull('locked_at')
            ->whereNull('suspended_at');
    }

    public function scopeLocked($query)
    {
        return $query->where('status', 'locked')
            ->orWhereNotNull('locked_at');
    }

    public function scopeSuspended($query)
    {
        return $query->where('status', 'suspended')
            ->orWhereNotNull('suspended_at');
    }

    public function scopeWithRole($query, string $roleCode)
    {
        return $query->whereHas('activeRoles', function($q) use ($roleCode) {
            $q->where('roles.code', $roleCode);
        });
    }

    public function scopeInHierarchyUnit($query, int $hierarchyUnitId)
    {
        return $query->where('hierarchy_unit_id', $hierarchyUnitId);
    }
}