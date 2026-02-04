<?php

namespace App\Core\Services\Teacher;

use App\Models\Teacher;
use App\Models\TeacherSchoolPostingHistory;
use App\Models\TeacherDesignationHistory;
use App\Models\TeacherServiceHistory;
use App\Models\HierarchyUnit;
use App\Models\User;
use App\Core\Services\Audit\AuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Gate;

/**
 * Teacher History Service
 * 
 * PURPOSE: EXCLUSIVE interface for ledger operations
 * 
 * CRITICAL RULES:
 * 1. Insert-only methods (no update, no delete)
 * 2. Validate hierarchy authority before write
 * 3. Close previous active record (set effective_to)
 * 4. Insert new row atomically
 * 5. Update snapshot fields on teachers
 * 6. Write audit log
 * 7. Direct model access FORBIDDEN
 * 
 * AUTHORIZATION:
 * - All writes enforce RBAC + PBAC + Hierarchy
 * - School Head → Cannot change posting history
 * - DDT/ADDM → May add transfer/designation events
 * - Teacher → Read-only access to own ledger
 * 
 * AUDIT:
 * - Every write logged with actor, teacher, action, timestamp
 * - Failed/rejected attempts logged
 */
class TeacherHistoryService
{
    private AuditService $audit;

    public function __construct(AuditService $audit)
    {
        $this->audit = $audit;
    }

    /**
     * Add Service Event
     * 
     * VALIDATES:
     * - User has permission: teacher.service_event.add
     * - User has role: SADM, DAQA, ADDM
     * - No backdating without explicit approval
     * 
     * PROCESS:
     * 1. Authorization check
     * 2. Validate event date
     * 3. Insert service event row
     * 4. Update teachers.employment_status if applicable
     * 5. Audit log
     */
    public function addServiceEvent(
        Teacher $teacher,
        string $eventType,
        \DateTime $eventDate,
        User $actingUser,
        ?string $orderNumber = null,
        ?\DateTime $orderDate = null,
        ?string $description = null,
        ?string $remarks = null,
        bool $allowBackdating = false
    ): TeacherServiceHistory {
        DB::beginTransaction();
        try {
            // AUTHORIZATION CHECK
            if (!Gate::forUser($actingUser)->allows('addServiceEvent', $teacher)) {
                $this->auditFailedAttempt(
                    $actingUser,
                    'ADD_SERVICE_EVENT',
                    $teacher,
                    'Authorization denied: User lacks permission or role'
                );
                throw new \UnauthorizedException('You are not authorized to add service events.');
            }

            // VALIDATE DATE (no backdating without approval)
            if (!$allowBackdating && $eventDate < new \DateTime('-30 days')) {
                $this->auditFailedAttempt(
                    $actingUser,
                    'ADD_SERVICE_EVENT',
                    $teacher,
                    'Backdating not allowed: Event date older than 30 days'
                );
                throw new \InvalidArgumentException('Cannot backdate service events beyond 30 days without approval.');
            }

            // VALIDATE EVENT TYPE
            $validEventTypes = [
                'joining', 'confirmation', 'leave', 'return_from_leave',
                'deputation_start', 'deputation_end', 'suspension',
                'reinstatement', 'retirement', 'termination', 'resignation'
            ];
            
            if (!in_array($eventType, $validEventTypes)) {
                throw new \InvalidArgumentException("Invalid event type: {$eventType}");
            }

            // INSERT SERVICE EVENT (LEDGER APPEND)
            $serviceEvent = DB::table('teacher_service_history')->insertGetId([
                'teacher_id' => $teacher->id,
                'event_type' => $eventType,
                'event_date' => $eventDate->format('Y-m-d'),
                'order_number' => $orderNumber,
                'order_date' => $orderDate?->format('Y-m-d'),
                'description' => $description,
                'remarks' => $remarks,
                'recorded_by' => $actingUser->id,
                'recorded_at' => now(),
                'created_at' => now(),
                'updated_at' => null  // Append-only
            ]);

            // UPDATE SNAPSHOT (employment_status)
            $statusMap = [
                'joining' => 'active',
                'confirmation' => 'active',
                'leave' => 'on_leave',
                'return_from_leave' => 'active',
                'deputation_start' => 'deputation',
                'deputation_end' => 'active',
                'suspension' => 'suspended',
                'reinstatement' => 'active',
                'retirement' => 'retired',
                'termination' => 'retired',
                'resignation' => 'retired'
            ];

            if (isset($statusMap[$eventType])) {
                DB::table('teachers')
                    ->where('id', $teacher->id)
                    ->update([
                        'employment_status' => $statusMap[$eventType],
                        'updated_by' => $actingUser->id,
                        'updated_at' => now()
                    ]);
            }

            // AUDIT LOG
            $this->audit->logEntityOperation(
                $actingUser,
                'ADD_SERVICE_EVENT',
                'Teacher',
                $teacher->id,
                null,
                [
                    'event_type' => $eventType,
                    'event_date' => $eventDate->format('Y-m-d'),
                    'ledger_id' => $serviceEvent,
                    'order_number' => $orderNumber
                ]
            );

            DB::commit();
            Log::info("Service event added: Teacher {$teacher->id}, Event {$eventType}", [
                'actor' => $actingUser->id,
                'ledger_id' => $serviceEvent
            ]);

            return TeacherServiceHistory::find($serviceEvent);
        } catch (\Exception $e) {
            DB::rollBack();
            
            $this->auditFailedAttempt(
                $actingUser,
                'ADD_SERVICE_EVENT',
                $teacher,
                $e->getMessage()
            );
            
            Log::error("Service event add failed: {$e->getMessage()}", [
                'teacher_id' => $teacher->id,
                'actor' => $actingUser->id
            ]);
            
            throw $e;
        }
    }

    /**
     * Add Designation Event (Promotion, Demotion, Acting Charge)
     * 
     * VALIDATES:
     * - User has permission: teacher.designation.change
     * - User has role: SADM, DAQA
     * - No overlapping active designations
     * 
     * PROCESS:
     * 1. Authorization check
     * 2. Close previous active designation (set effective_to)
     * 3. Insert new designation row
     * 4. Update teachers snapshot (current_designation, current_cadre, current_bps)
     * 5. Audit log
     */
    public function addDesignationEvent(
        Teacher $teacher,
        string $newDesignation,
        string $newCadre,
        int $newBps,
        \DateTime $effectiveDate,
        User $actingUser,
        ?string $orderReference = null,
        ?\DateTime $orderDate = null,
        ?string $justification = null,
        bool $allowBackdating = false
    ): TeacherDesignationHistory {
        DB::beginTransaction();
        try {
            // AUTHORIZATION CHECK
            if (!Gate::forUser($actingUser)->allows('addDesignationEvent', $teacher)) {
                $this->auditFailedAttempt(
                    $actingUser,
                    'ADD_DESIGNATION_EVENT',
                    $teacher,
                    'Authorization denied'
                );
                throw new \UnauthorizedException('You are not authorized to change designations.');
            }

            // VALIDATE DATE
            if (!$allowBackdating && $effectiveDate < new \DateTime('-30 days')) {
                $this->auditFailedAttempt(
                    $actingUser,
                    'ADD_DESIGNATION_EVENT',
                    $teacher,
                    'Backdating not allowed'
                );
                throw new \InvalidArgumentException('Cannot backdate designation changes beyond 30 days.');
            }

            // VALIDATE BPS RANGE
            if ($newBps < 1 || $newBps > 22) {
                throw new \InvalidArgumentException("Invalid BPS: {$newBps}. Must be 1-22.");
            }

            // CHECK FOR OVERLAPPING ACTIVE DESIGNATION
            $activeDesignation = DB::table('teacher_designation_history')
                ->where('teacher_id', $teacher->id)
                ->whereNull('effective_to')
                ->first();

            // CLOSE PREVIOUS ACTIVE DESIGNATION
            if ($activeDesignation) {
                $endDate = (clone $effectiveDate)->modify('-1 day');
                
                // Use raw query to bypass model protection (only for closing)
                DB::statement("
                    UPDATE teacher_designation_history
                    SET effective_to = ?, updated_at = ?
                    WHERE id = ? AND effective_to IS NULL
                ", [
                    $endDate->format('Y-m-d'),
                    now(),
                    $activeDesignation->id
                ]);
                
                Log::info("Closed previous designation: {$activeDesignation->id}");
            }

            // INSERT NEW DESIGNATION (LEDGER APPEND)
            $newDesignationId = DB::table('teacher_designation_history')->insertGetId([
                'teacher_id' => $teacher->id,
                'previous_designation' => $activeDesignation?->new_designation,
                'new_designation' => $newDesignation,
                'previous_bps' => $activeDesignation?->new_bps,
                'new_bps' => $newBps,
                'previous_cadre' => $activeDesignation?->new_cadre,
                'new_cadre' => $newCadre,
                'effective_date' => $effectiveDate->format('Y-m-d'),
                'effective_to' => null,  // Active
                'order_number' => $orderReference,
                'order_date' => $orderDate?->format('Y-m-d'),
                'justification' => $justification,
                'recorded_by' => $actingUser->id,
                'recorded_at' => now(),
                'created_at' => now(),
                'updated_at' => null
            ]);

            // UPDATE SNAPSHOT FIELDS
            DB::table('teachers')
                ->where('id', $teacher->id)
                ->update([
                    'current_designation' => $newDesignation,
                    'current_cadre' => $newCadre,
                    'current_bps' => $newBps,
                    'updated_by' => $actingUser->id,
                    'updated_at' => now()
                ]);

            // AUDIT LOG
            $this->audit->logEntityOperation(
                $actingUser,
                'ADD_DESIGNATION_EVENT',
                'Teacher',
                $teacher->id,
                [
                    'previous_designation' => $activeDesignation?->new_designation,
                    'previous_bps' => $activeDesignation?->new_bps
                ],
                [
                    'new_designation' => $newDesignation,
                    'new_bps' => $newBps,
                    'ledger_id' => $newDesignationId
                ]
            );

            DB::commit();
            Log::info("Designation event added: Teacher {$teacher->id} → {$newDesignation}", [
                'actor' => $actingUser->id,
                'ledger_id' => $newDesignationId
            ]);

            return TeacherDesignationHistory::find($newDesignationId);
        } catch (\Exception $e) {
            DB::rollBack();
            
            $this->auditFailedAttempt(
                $actingUser,
                'ADD_DESIGNATION_EVENT',
                $teacher,
                $e->getMessage()
            );
            
            Log::error("Designation event add failed: {$e->getMessage()}");
            throw $e;
        }
    }

    /**
     * Add School Posting Event (Transfer, Initial Posting)
     * 
     * VALIDATES:
     * - User has permission: teacher.posting.change
     * - User has role: SADM, DAQA, ADDM
     * - School exists and within hierarchy scope
     * - No overlapping active postings
     * 
     * PROCESS:
     * 1. Authorization check
     * 2. Validate school and hierarchy
     * 3. Check for overlapping postings
     * 4. Close previous active posting
     * 5. Insert new posting row
     * 6. Update teachers.current_school_id
     * 7. Audit log
     */
    public function addSchoolPostingEvent(
        Teacher $teacher,
        int $schoolId,
        string $postingType,
        \DateTime $effectiveFrom,
        User $actingUser,
        ?string $orderReference = null,
        ?\DateTime $orderDate = null,
        ?string $remarks = null,
        bool $allowBackdating = false
    ): TeacherSchoolPostingHistory {
        DB::beginTransaction();
        try {
            // AUTHORIZATION CHECK
            if (!Gate::forUser($actingUser)->allows('addSchoolPostingEvent', $teacher)) {
                $this->auditFailedAttempt(
                    $actingUser,
                    'ADD_POSTING_EVENT',
                    $teacher,
                    'Authorization denied'
                );
                throw new \UnauthorizedException('You are not authorized to change school postings.');
            }

            // VALIDATE SCHOOL EXISTS
            $school = HierarchyUnit::find($schoolId);
            if (!$school || $school->type !== 'school') {
                throw new \InvalidArgumentException("Invalid school ID: {$schoolId}");
            }

            // VALIDATE HIERARCHY SCOPE
            if (!$this->isSchoolInUserHierarchy($actingUser, $school)) {
                $this->auditFailedAttempt(
                    $actingUser,
                    'ADD_POSTING_EVENT',
                    $teacher,
                    'School outside user hierarchy scope'
                );
                throw new \UnauthorizedException('School is outside your hierarchy scope.');
            }

            // VALIDATE DATE
            if (!$allowBackdating && $effectiveFrom < new \DateTime('-30 days')) {
                $this->auditFailedAttempt(
                    $actingUser,
                    'ADD_POSTING_EVENT',
                    $teacher,
                    'Backdating not allowed'
                );
                throw new \InvalidArgumentException('Cannot backdate postings beyond 30 days.');
            }

            // CHECK FOR OVERLAPPING POSTINGS
            $overlapping = DB::table('teacher_school_posting_history')
                ->where('teacher_id', $teacher->id)
                ->where('effective_from', '<=', $effectiveFrom->format('Y-m-d'))
                ->where(function($q) use ($effectiveFrom) {
                    $q->whereNull('effective_to')
                      ->orWhere('effective_to', '>=', $effectiveFrom->format('Y-m-d'));
                })
                ->exists();
            
            if ($overlapping) {
                throw new \LogicException(
                    'Cannot create posting: Teacher already has active posting on ' . $effectiveFrom->format('Y-m-d')
                );
            }

            // CLOSE PREVIOUS ACTIVE POSTING
            $previousPosting = DB::table('teacher_school_posting_history')
                ->where('teacher_id', $teacher->id)
                ->whereNull('effective_to')
                ->first();
            
            if ($previousPosting) {
                $endDate = (clone $effectiveFrom)->modify('-1 day');
                
                DB::statement("
                    UPDATE teacher_school_posting_history
                    SET effective_to = ?, updated_at = ?
                    WHERE id = ? AND effective_to IS NULL
                ", [
                    $endDate->format('Y-m-d'),
                    now(),
                    $previousPosting->id
                ]);
                
                Log::info("Closed previous posting: {$previousPosting->id}");
            }

            // INSERT NEW POSTING (LEDGER APPEND)
            $newPostingId = DB::table('teacher_school_posting_history')->insertGetId([
                'teacher_id' => $teacher->id,
                'school_id' => $schoolId,
                'posting_type' => $postingType,
                'effective_from' => $effectiveFrom->format('Y-m-d'),
                'effective_to' => null,  // Active
                'order_reference' => $orderReference,
                'order_date' => $orderDate?->format('Y-m-d'),
                'remarks' => $remarks,
                'created_by_user_id' => $actingUser->id,
                'created_at' => now(),
                'updated_at' => null
            ]);

            // UPDATE SNAPSHOT FIELDS
            DB::table('teachers')
                ->where('id', $teacher->id)
                ->update([
                    'current_school_id' => $schoolId,
                    'current_posting_date' => $effectiveFrom->format('Y-m-d'),
                    'updated_by' => $actingUser->id,
                    'updated_at' => now()
                ]);

            // AUDIT LOG
            $this->audit->logEntityOperation(
                $actingUser,
                'ADD_POSTING_EVENT',
                'Teacher',
                $teacher->id,
                ['previous_school_id' => $previousPosting?->school_id],
                [
                    'new_school_id' => $schoolId,
                    'posting_type' => $postingType,
                    'effective_from' => $effectiveFrom->format('Y-m-d'),
                    'ledger_id' => $newPostingId
                ]
            );

            DB::commit();
            Log::info("Posting event added: Teacher {$teacher->id} → School {$schoolId}", [
                'actor' => $actingUser->id,
                'ledger_id' => $newPostingId
            ]);

            return TeacherSchoolPostingHistory::find($newPostingId);
        } catch (\Exception $e) {
            DB::rollBack();
            
            $this->auditFailedAttempt(
                $actingUser,
                'ADD_POSTING_EVENT',
                $teacher,
                $e->getMessage()
            );
            
            Log::error("Posting event add failed: {$e->getMessage()}");
            throw $e;
        }
    }

    /**
     * Get complete service history (read-only)
     */
    public function getServiceHistory(Teacher $teacher): \Illuminate\Support\Collection
    {
        return TeacherServiceHistory::where('teacher_id', $teacher->id)
            ->orderBy('event_date', 'desc')
            ->with('recordedBy')
            ->get();
    }

    /**
     * Get complete designation history (read-only)
     */
    public function getDesignationHistory(Teacher $teacher): \Illuminate\Support\Collection
    {
        return TeacherDesignationHistory::where('teacher_id', $teacher->id)
            ->orderBy('effective_date', 'desc')
            ->with('recordedBy')
            ->get();
    }

    /**
     * Get complete posting history (read-only)
     */
    public function getPostingHistory(Teacher $teacher): \Illuminate\Support\Collection
    {
        return TeacherSchoolPostingHistory::where('teacher_id', $teacher->id)
            ->orderBy('effective_from', 'desc')
            ->with(['school', 'createdBy'])
            ->get();
    }

    /**
     * Helper: Check if school is within user's hierarchy scope
     */
    private function isSchoolInUserHierarchy(User $user, HierarchyUnit $school): bool
    {
        // Super Admin: Full access
        if ($user->roles()->where('code', 'SADM')->exists()) {
            return true;
        }

        // Get user's accessible hierarchy units
        $accessibleUnits = $user->hierarchyUnits()->pluck('id')->toArray();
        
        // Check if school or any parent is accessible
        $schoolPath = [$school->id];
        $current = $school;
        
        while ($current->parent_id) {
            $current = HierarchyUnit::find($current->parent_id);
            if ($current) {
                $schoolPath[] = $current->id;
            }
        }

        return !empty(array_intersect($schoolPath, $accessibleUnits));
    }

    /**
     * Helper: Audit failed attempts
     */
    private function auditFailedAttempt(
        User $actingUser,
        string $action,
        Teacher $teacher,
        string $reason
    ): void {
        $this->audit->logEntityOperation(
            $actingUser,
            $action . '_FAILED',
            'Teacher',
            $teacher->id,
            null,
            ['reason' => $reason, 'status' => 'DENIED']
        );

        Log::warning("Ledger operation denied: {$action}", [
            'actor' => $actingUser->id,
            'teacher' => $teacher->id,
            'reason' => $reason
        ]);
    }
}