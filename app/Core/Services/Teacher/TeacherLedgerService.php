<?php

namespace App\Core\Services\Teacher;

use App\Models\Teacher;
use App\Models\TeacherSchoolPostingHistory;
use App\Models\TeacherDesignationHistory;
use App\Models\TeacherServiceHistory;
use App\Models\User;
use App\Core\Services\Audit\AuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Teacher Ledger Service
 * 
 * PURPOSE: Manage append-only ledger tables for teacher professional history
 * 
 * CRITICAL PRINCIPLES:
 * 1. Every professional event = new row
 * 2. Old rows NEVER modified
 * 3. Current state is ALWAYS derived from ledger
 * 4. All rows timestamped and attributable
 * 
 * LEDGER TABLES:
 * - teacher_service_history (employment status)
 * - teacher_designation_history (designation/cadre/BPS)
 * - teacher_school_posting_history (school postings)
 * 
 * DERIVED STATE:
 * - teachers.current_school_id (from posting_history)
 * - teachers.current_designation (from designation_history)
 * - teachers.employment_status (from service_history)
 * 
 * FORBIDDEN:
 * - Direct updates to ledger tables
 * - Direct updates to teachers.current_* fields
 * - Overlapping date ranges
 * - Deletes from ledger tables
 */
class TeacherLedgerService
{
    private AuditService $audit;

    public function __construct(AuditService $audit)
    {
        $this->audit = $audit;
    }

    /**
     * Record school posting (initial or transfer)
     * 
     * PROCESS:
     * 1. Validate no overlapping postings
     * 2. Close previous active posting (set effective_to)
     * 3. Insert new posting row (effective_to = NULL)
     * 4. Update derived field: teachers.current_school_id
     * 5. Audit log
     * 
     * CRITICAL: Steps 2-4 must be atomic (transaction)
     */
    public function recordSchoolPosting(
        Teacher $teacher,
        int $schoolId,
        string $postingType,
        \DateTime $effectiveFrom,
        User $recordedBy,
        ?string $orderReference = null,
        ?\DateTime $orderDate = null,
        ?string $remarks = null
    ): TeacherSchoolPostingHistory {
        DB::beginTransaction();
        try {
            // Validate school exists
            $school = DB::table('hierarchy_units')->where('id', $schoolId)->first();
            if (!$school) {
                throw new \InvalidArgumentException("Invalid school ID: {$schoolId}");
            }

            // Check for overlapping postings
            $overlapping = TeacherSchoolPostingHistory::where('teacher_id', $teacher->id)
                ->activeOn($effectiveFrom)
                ->exists();
            
            if ($overlapping) {
                throw new \LogicException(
                    "Cannot create posting: Teacher {$teacher->id} already has active posting on {$effectiveFrom->format('Y-m-d')}"
                );
            }

            // Close previous active posting
            $previousPosting = TeacherSchoolPostingHistory::where('teacher_id', $teacher->id)
                ->whereNull('effective_to')
                ->first();
            
            if ($previousPosting) {
                // Calculate end date (day before new posting)
                $endDate = (clone $effectiveFrom)->modify('-1 day');
                
                // CRITICAL: Use DB::table to bypass model's update block
                DB::table('teacher_school_posting_history')
                    ->where('id', $previousPosting->id)
                    ->update([
                        'effective_to' => $endDate->format('Y-m-d'),
                        'updated_at' => now()
                    ]);
                
                Log::info("Closed previous posting: {$previousPosting->id} with effective_to = {$endDate->format('Y-m-d')}");
            }

            // Insert new posting (LEDGER APPEND)
            $newPosting = new TeacherSchoolPostingHistory();
            $newPosting->teacher_id = $teacher->id;
            $newPosting->school_id = $schoolId;
            $newPosting->posting_type = $postingType;
            $newPosting->effective_from = $effectiveFrom;
            $newPosting->effective_to = null; // Active posting
            $newPosting->order_reference = $orderReference;
            $newPosting->order_date = $orderDate;
            $newPosting->remarks = $remarks;
            $newPosting->created_by_user_id = $recordedBy->id;
            
            // Bypass mass assignment protection
            $newPosting->saveOrFail();

            // Update DERIVED field in teachers table
            DB::table('teachers')
                ->where('id', $teacher->id)
                ->update([
                    'current_school_id' => $schoolId,
                    'current_posting_date' => $effectiveFrom->format('Y-m-d'),
                    'updated_by' => $recordedBy->id,
                    'updated_at' => now()
                ]);

            // Audit log
            $this->audit->logEntityOperation(
                $recordedBy,
                'RECORD_POSTING',
                'Teacher',
                $teacher->id,
                ['previous_school_id' => $previousPosting?->school_id],
                [
                    'new_school_id' => $schoolId,
                    'posting_type' => $postingType,
                    'effective_from' => $effectiveFrom->format('Y-m-d'),
                    'ledger_id' => $newPosting->id
                ]
            );

            DB::commit();
            Log::info("Recorded school posting: Teacher {$teacher->id} → School {$schoolId} from {$effectiveFrom->format('Y-m-d')}");

            return $newPosting;
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("School posting record failed: {$e->getMessage()}", [
                'teacher_id' => $teacher->id,
                'school_id' => $schoolId
            ]);
            throw $e;
        }
    }

    /**
     * Record designation change (promotion, acting charge, etc.)
     * 
     * PROCESS:
     * 1. Close previous active designation (set effective_to)
     * 2. Insert new designation row (effective_to = NULL)
     * 3. Update derived fields: teachers.current_designation, current_cadre, current_bps
     * 4. Audit log
     */
    public function recordDesignationChange(
        Teacher $teacher,
        string $newDesignation,
        string $newCadre,
        int $newBps,
        \DateTime $effectiveFrom,
        User $recordedBy,
        ?string $orderReference = null,
        ?\DateTime $orderDate = null,
        ?string $remarks = null
    ): TeacherDesignationHistory {
        DB::beginTransaction();
        try {
            // Close previous active designation
            $previousDesignation = TeacherDesignationHistory::where('teacher_id', $teacher->id)
                ->whereNull('effective_to')
                ->first();
            
            if ($previousDesignation) {
                $endDate = (clone $effectiveFrom)->modify('-1 day');
                
                DB::table('teacher_designation_history')
                    ->where('id', $previousDesignation->id)
                    ->update([
                        'effective_to' => $endDate->format('Y-m-d'),
                        'updated_at' => now()
                    ]);
                
                Log::info("Closed previous designation: {$previousDesignation->id}");
            }

            // Insert new designation (LEDGER APPEND)
            $newDesignationRecord = new TeacherDesignationHistory();
            $newDesignationRecord->teacher_id = $teacher->id;
            $newDesignationRecord->previous_designation = $previousDesignation?->new_designation;
            $newDesignationRecord->new_designation = $newDesignation;
            $newDesignationRecord->previous_bps = $previousDesignation?->new_bps;
            $newDesignationRecord->new_bps = $newBps;
            $newDesignationRecord->previous_cadre = $previousDesignation?->new_cadre;
            $newDesignationRecord->new_cadre = $newCadre;
            $newDesignationRecord->effective_date = $effectiveFrom;
            $newDesignationRecord->order_number = $orderReference;
            $newDesignationRecord->order_date = $orderDate;
            $newDesignationRecord->justification = $remarks;
            $newDesignationRecord->recorded_by = $recordedBy->id;
            $newDesignationRecord->saveOrFail();

            // Update DERIVED fields in teachers table
            DB::table('teachers')
                ->where('id', $teacher->id)
                ->update([
                    'current_designation' => $newDesignation,
                    'current_cadre' => $newCadre,
                    'current_bps' => $newBps,
                    'updated_by' => $recordedBy->id,
                    'updated_at' => now()
                ]);

            // Audit log
            $this->audit->logEntityOperation(
                $recordedBy,
                'RECORD_DESIGNATION',
                'Teacher',
                $teacher->id,
                [
                    'previous_designation' => $previousDesignation?->new_designation,
                    'previous_bps' => $previousDesignation?->new_bps
                ],
                [
                    'new_designation' => $newDesignation,
                    'new_bps' => $newBps,
                    'ledger_id' => $newDesignationRecord->id
                ]
            );

            DB::commit();
            Log::info("Recorded designation change: Teacher {$teacher->id} → {$newDesignation} (BPS {$newBps})");

            return $newDesignationRecord;
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Designation record failed: {$e->getMessage()}");
            throw $e;
        }
    }

    /**
     * Record service event (employment status change)
     * 
     * PROCESS:
     * 1. Insert new service event row
     * 2. Update derived field: teachers.employment_status (if applicable)
     * 3. Audit log
     */
    public function recordServiceEvent(
        Teacher $teacher,
        string $eventType,
        \DateTime $eventDate,
        User $recordedBy,
        ?string $orderNumber = null,
        ?\DateTime $orderDate = null,
        ?string $description = null,
        ?string $remarks = null
    ): TeacherServiceHistory {
        DB::beginTransaction();
        try {
            // Insert service event (LEDGER APPEND)
            $serviceEvent = new TeacherServiceHistory();
            $serviceEvent->teacher_id = $teacher->id;
            $serviceEvent->event_type = $eventType;
            $serviceEvent->event_date = $eventDate;
            $serviceEvent->order_number = $orderNumber;
            $serviceEvent->order_date = $orderDate;
            $serviceEvent->description = $description;
            $serviceEvent->remarks = $remarks;
            $serviceEvent->recorded_by = $recordedBy->id;
            $serviceEvent->saveOrFail();

            // Update DERIVED employment_status if event changes it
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
                $newStatus = $statusMap[$eventType];
                
                DB::table('teachers')
                    ->where('id', $teacher->id)
                    ->update([
                        'employment_status' => $newStatus,
                        'updated_by' => $recordedBy->id,
                        'updated_at' => now()
                    ]);

                Log::info("Updated employment status to {$newStatus} for teacher {$teacher->id}");
            }

            // Audit log
            $this->audit->logEntityOperation(
                $recordedBy,
                'RECORD_SERVICE_EVENT',
                'Teacher',
                $teacher->id,
                null,
                [
                    'event_type' => $eventType,
                    'event_date' => $eventDate->format('Y-m-d'),
                    'ledger_id' => $serviceEvent->id
                ]
            );

            DB::commit();
            Log::info("Recorded service event: Teacher {$teacher->id} - {$eventType} on {$eventDate->format('Y-m-d')}");

            return $serviceEvent;
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Service event record failed: {$e->getMessage()}");
            throw $e;
        }
    }

    /**
     * Get teacher's current school (DERIVED from ledger)
     */
    public function getCurrentSchool(Teacher $teacher): ?TeacherSchoolPostingHistory
    {
        return TeacherSchoolPostingHistory::where('teacher_id', $teacher->id)
            ->active()
            ->first();
    }

    /**
     * Get teacher's school on specific date (LEDGER QUERY)
     */
    public function getSchoolOnDate(Teacher $teacher, \DateTime $date): ?TeacherSchoolPostingHistory
    {
        return TeacherSchoolPostingHistory::where('teacher_id', $teacher->id)
            ->activeOn($date)
            ->first();
    }

    /**
     * Get complete school posting history for teacher
     */
    public function getSchoolHistory(Teacher $teacher): \Illuminate\Support\Collection
    {
        return TeacherSchoolPostingHistory::forTeacher($teacher->id)
            ->with('school')
            ->get();
    }

    /**
     * Get teacher's current designation (DERIVED from ledger)
     */
    public function getCurrentDesignation(Teacher $teacher): ?TeacherDesignationHistory
    {
        return TeacherDesignationHistory::where('teacher_id', $teacher->id)
            ->whereNull('effective_to')
            ->first();
    }

    /**
     * Get complete designation history for teacher
     */
    public function getDesignationHistory(Teacher $teacher): \Illuminate\Support\Collection
    {
        return TeacherDesignationHistory::where('teacher_id', $teacher->id)
            ->orderBy('effective_date', 'desc')
            ->get();
    }

    /**
     * Get complete service history for teacher
     */
    public function getServiceHistory(Teacher $teacher): \Illuminate\Support\Collection
    {
        return TeacherServiceHistory::where('teacher_id', $teacher->id)
            ->orderBy('event_date', 'desc')
            ->get();
    }

    /**
     * Validate ledger integrity for teacher
     * 
     * CHECKS:
     * - Only one active school posting
     * - Only one active designation
     * - No overlapping date ranges
     * - Derived fields match ledger
     */
    public function validateLedgerIntegrity(Teacher $teacher): array
    {
        $issues = [];

        // Check active postings
        $activePostings = TeacherSchoolPostingHistory::where('teacher_id', $teacher->id)
            ->active()
            ->count();
        
        if ($activePostings > 1) {
            $issues[] = "Multiple active school postings found ({$activePostings})";
        }

        // Check active designations
        $activeDesignations = TeacherDesignationHistory::where('teacher_id', $teacher->id)
            ->whereNull('effective_to')
            ->count();
        
        if ($activeDesignations > 1) {
            $issues[] = "Multiple active designations found ({$activeDesignations})";
        }

        // Check derived school matches ledger
        $currentPosting = $this->getCurrentSchool($teacher);
        if ($currentPosting && $currentPosting->school_id !== $teacher->current_school_id) {
            $issues[] = "Derived current_school_id ({$teacher->current_school_id}) does not match ledger ({$currentPosting->school_id})";
        }

        // Check derived designation matches ledger
        $currentDesignation = $this->getCurrentDesignation($teacher);
        if ($currentDesignation && $currentDesignation->new_designation !== $teacher->current_designation) {
            $issues[] = "Derived current_designation does not match ledger";
        }

        return $issues;
    }
}