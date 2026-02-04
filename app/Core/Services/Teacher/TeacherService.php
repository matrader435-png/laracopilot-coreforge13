<?php

namespace App\Core\Services\Teacher;

use App\Models\Teacher;
use App\Models\TeacherHistory;
use App\Models\User;
use App\Core\Services\Audit\AuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Teacher Service
 * 
 * CRITICAL RULES (SRS 3.4, 4.2, 4.2A):
 * - Teacher ≠ User (separate entity)
 * - AGPR number is globally unique and immutable
 * - Core identity fields are immutable
 * - Professional changes are versioned in teacher_history
 * - All operations audited
 * - No hard deletes (soft delete only)
 */
class TeacherService
{
    private AuditService $audit;

    public function __construct(AuditService $audit)
    {
        $this->audit = $audit;
    }

    /**
     * Create new teacher record
     * 
     * ENFORCES:
     * - AGPR uniqueness
     * - CNIC uniqueness (if provided)
     * - Immutable core fields set on creation
     * - Initial history record created
     */
    public function createTeacher(
        string $agprNumber,
        string $fullName,
        string $fatherName,
        \DateTime $dateOfBirth,
        string $gender,
        string $initialCadre,
        string $currentDesignation,
        int $currentBps,
        \DateTime $dateOfJoining,
        ?int $currentSchoolId,
        User $createdBy,
        ?string $cnic = null,
        array $additionalData = []
    ): Teacher {
        DB::beginTransaction();
        try {
            // CRITICAL: Validate AGPR uniqueness
            if (Teacher::where('agpr_number', $agprNumber)->exists()) {
                Log::error("AGPR VIOLATION: Duplicate AGPR number attempted", [
                    'agpr_number' => $agprNumber,
                    'attempted_by' => $createdBy->id
                ]);
                throw new \InvalidArgumentException("AGPR number {$agprNumber} already exists. AGPR numbers must be globally unique.");
            }

            // Validate CNIC uniqueness (if provided)
            if ($cnic && Teacher::where('cnic', $cnic)->exists()) {
                throw new \InvalidArgumentException("CNIC {$cnic} already exists.");
            }

            // Validate school exists
            if ($currentSchoolId && !DB::table('hierarchy_units')->where('id', $currentSchoolId)->exists()) {
                throw new \InvalidArgumentException("Invalid school ID: {$currentSchoolId}");
            }

            // Calculate retirement date (60 years from DOB)
            $retirementDate = (clone $dateOfBirth)->modify('+60 years');

            // Create teacher
            $teacher = Teacher::create(array_merge([
                // IMMUTABLE CORE IDENTITY
                'agpr_number' => $agprNumber,
                'date_of_birth' => $dateOfBirth,
                'initial_cadre' => $initialCadre,
                'date_of_joining' => $dateOfJoining,
                'cnic' => $cnic,
                
                // REQUIRED PERSONAL DATA
                'full_name' => $fullName,
                'father_name' => $fatherName,
                'gender' => $gender,
                
                // CURRENT PROFESSIONAL STATUS
                'current_designation' => $currentDesignation,
                'current_cadre' => $initialCadre, // Initially same as initial_cadre
                'current_bps' => $currentBps,
                'current_school_id' => $currentSchoolId,
                'employment_status' => 'active',
                'current_posting_date' => $dateOfJoining,
                'retirement_date' => $retirementDate,
                
                // METADATA
                'created_by' => $createdBy->id,
                'updated_by' => $createdBy->id
            ], $additionalData));

            // Create initial history record
            $this->recordHistoryChange(
                $teacher,
                'initial_appointment',
                null, // No old values
                [
                    'designation' => $currentDesignation,
                    'cadre' => $initialCadre,
                    'bps' => $currentBps,
                    'school_id' => $currentSchoolId,
                    'employment_status' => 'active'
                ],
                $dateOfJoining,
                $createdBy,
                $additionalData['order_number'] ?? null,
                $additionalData['order_date'] ?? null,
                'Initial appointment in FDE'
            );

            // Audit log
            $this->audit->logEntityOperation(
                $createdBy,
                'CREATE',
                'Teacher',
                $teacher->id,
                null,
                [
                    'agpr_number' => $agprNumber,
                    'full_name' => $fullName,
                    'initial_cadre' => $initialCadre,
                    'current_school_id' => $currentSchoolId
                ]
            );

            DB::commit();
            Log::info("Teacher created: {$teacher->id} (AGPR: {$agprNumber}) by {$createdBy->id}");

            return $teacher;
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Teacher creation failed: {$e->getMessage()}", [
                'agpr_number' => $agprNumber,
                'created_by' => $createdBy->id
            ]);
            throw $e;
        }
    }

    /**
     * Update teacher mutable fields
     * 
     * ENFORCES:
     * - Immutable fields cannot be changed
     * - Professional status changes trigger history records
     */
    public function updateTeacher(
        Teacher $teacher,
        array $data,
        User $updatedBy
    ): Teacher {
        DB::beginTransaction();
        try {
            $oldValues = $teacher->only([
                'full_name',
                'father_name',
                'mother_name',
                'contact_number',
                'address',
                'current_designation',
                'current_cadre',
                'current_bps',
                'current_school_id',
                'employment_status'
            ]);

            // Block immutable fields
            $immutableFields = ['agpr_number', 'date_of_birth', 'initial_cadre', 'date_of_joining', 'cnic'];
            foreach ($immutableFields as $field) {
                if (isset($data[$field])) {
                    Log::error("IMMUTABILITY VIOLATION: Attempted to update {$field}", [
                        'teacher_id' => $teacher->id,
                        'agpr_number' => $teacher->agpr_number,
                        'field' => $field,
                        'attempted_value' => $data[$field],
                        'user_id' => $updatedBy->id
                    ]);
                    unset($data[$field]);
                }
            }

            // Check if professional status fields are changing
            $professionalFields = ['current_designation', 'current_cadre', 'current_bps', 'current_school_id', 'employment_status'];
            $professionalChanged = false;
            foreach ($professionalFields as $field) {
                if (isset($data[$field]) && $data[$field] != $oldValues[$field]) {
                    $professionalChanged = true;
                    break;
                }
            }

            // Update teacher
            $data['updated_by'] = $updatedBy->id;
            $teacher->update($data);

            // If professional status changed, create history record
            if ($professionalChanged) {
                $this->recordHistoryChange(
                    $teacher->fresh(),
                    'status_change',
                    $oldValues,
                    $teacher->only($professionalFields),
                    now(),
                    $updatedBy,
                    null,
                    null,
                    $data['remarks'] ?? 'Professional status updated'
                );
            }

            // Audit log
            $this->audit->logEntityOperation(
                $updatedBy,
                'UPDATE',
                'Teacher',
                $teacher->id,
                $oldValues,
                $teacher->only(array_keys($oldValues))
            );

            DB::commit();
            Log::info("Teacher updated: {$teacher->id} (AGPR: {$teacher->agpr_number}) by {$updatedBy->id}");

            return $teacher->fresh();
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Teacher update failed: {$e->getMessage()}", ['teacher_id' => $teacher->id]);
            throw $e;
        }
    }

    /**
     * Transfer teacher to new school
     * 
     * CREATES HISTORY RECORD
     */
    public function transferTeacher(
        Teacher $teacher,
        int $newSchoolId,
        \DateTime $effectiveDate,
        User $transferredBy,
        ?string $orderNumber = null,
        ?\DateTime $orderDate = null,
        ?string $justification = null
    ): bool {
        DB::beginTransaction();
        try {
            $oldSchoolId = $teacher->current_school_id;

            // Update teacher
            $teacher->update([
                'current_school_id' => $newSchoolId,
                'current_posting_date' => $effectiveDate,
                'updated_by' => $transferredBy->id
            ]);

            // Create history record
            $this->recordHistoryChange(
                $teacher,
                'school_transfer',
                [
                    'designation' => $teacher->current_designation,
                    'cadre' => $teacher->current_cadre,
                    'bps' => $teacher->current_bps,
                    'school_id' => $oldSchoolId,
                    'employment_status' => $teacher->employment_status
                ],
                [
                    'designation' => $teacher->current_designation,
                    'cadre' => $teacher->current_cadre,
                    'bps' => $teacher->current_bps,
                    'school_id' => $newSchoolId,
                    'employment_status' => $teacher->employment_status
                ],
                $effectiveDate,
                $transferredBy,
                $orderNumber,
                $orderDate,
                $justification ?? 'School transfer'
            );

            // Audit log
            $this->audit->logEntityOperation(
                $transferredBy,
                'TRANSFER',
                'Teacher',
                $teacher->id,
                ['school_id' => $oldSchoolId],
                ['school_id' => $newSchoolId, 'effective_date' => $effectiveDate]
            );

            DB::commit();
            Log::info("Teacher transferred: {$teacher->id} from school {$oldSchoolId} to {$newSchoolId}");

            return true;
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Teacher transfer failed: {$e->getMessage()}");
            return false;
        }
    }

    /**
     * Promote teacher (change designation, cadre, BPS)
     * 
     * CREATES HISTORY RECORD
     */
    public function promoteTeacher(
        Teacher $teacher,
        string $newDesignation,
        string $newCadre,
        int $newBps,
        \DateTime $effectiveDate,
        User $promotedBy,
        string $orderNumber,
        \DateTime $orderDate,
        ?string $justification = null
    ): bool {
        DB::beginTransaction();
        try {
            $oldValues = [
                'designation' => $teacher->current_designation,
                'cadre' => $teacher->current_cadre,
                'bps' => $teacher->current_bps,
                'school_id' => $teacher->current_school_id,
                'employment_status' => $teacher->employment_status
            ];

            // Update teacher
            $teacher->update([
                'current_designation' => $newDesignation,
                'current_cadre' => $newCadre,
                'current_bps' => $newBps,
                'updated_by' => $promotedBy->id
            ]);

            // Create history record
            $this->recordHistoryChange(
                $teacher,
                'promotion',
                $oldValues,
                [
                    'designation' => $newDesignation,
                    'cadre' => $newCadre,
                    'bps' => $newBps,
                    'school_id' => $teacher->current_school_id,
                    'employment_status' => $teacher->employment_status
                ],
                $effectiveDate,
                $promotedBy,
                $orderNumber,
                $orderDate,
                $justification ?? 'Promotion'
            );

            // Audit log
            $this->audit->logEntityOperation(
                $promotedBy,
                'PROMOTE',
                'Teacher',
                $teacher->id,
                $oldValues,
                [
                    'designation' => $newDesignation,
                    'cadre' => $newCadre,
                    'bps' => $newBps,
                    'order_number' => $orderNumber
                ]
            );

            DB::commit();
            Log::info("Teacher promoted: {$teacher->id} to {$newDesignation} (BPS {$newBps})");

            return true;
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Teacher promotion failed: {$e->getMessage()}");
            return false;
        }
    }

    /**
     * Retire teacher
     * 
     * CREATES HISTORY RECORD
     */
    public function retireTeacher(
        Teacher $teacher,
        \DateTime $retirementDate,
        User $retiredBy,
        ?string $orderNumber = null,
        ?\DateTime $orderDate = null
    ): bool {
        DB::beginTransaction();
        try {
            $oldValues = [
                'designation' => $teacher->current_designation,
                'cadre' => $teacher->current_cadre,
                'bps' => $teacher->current_bps,
                'school_id' => $teacher->current_school_id,
                'employment_status' => $teacher->employment_status
            ];

            // Update teacher
            $teacher->update([
                'employment_status' => 'retired',
                'actual_retirement_date' => $retirementDate,
                'updated_by' => $retiredBy->id
            ]);

            // Create history record
            $this->recordHistoryChange(
                $teacher,
                'retirement',
                $oldValues,
                [
                    'designation' => $teacher->current_designation,
                    'cadre' => $teacher->current_cadre,
                    'bps' => $teacher->current_bps,
                    'school_id' => $teacher->current_school_id,
                    'employment_status' => 'retired'
                ],
                $retirementDate,
                $retiredBy,
                $orderNumber,
                $orderDate,
                'Retirement from service'
            );

            // Audit log
            $this->audit->logEntityOperation(
                $retiredBy,
                'RETIRE',
                'Teacher',
                $teacher->id,
                ['employment_status' => 'active'],
                ['employment_status' => 'retired', 'retirement_date' => $retirementDate]
            );

            DB::commit();
            Log::info("Teacher retired: {$teacher->id} (AGPR: {$teacher->agpr_number})");

            return true;
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Teacher retirement failed: {$e->getMessage()}");
            return false;
        }
    }

    /**
     * Link teacher to user account
     */
    public function linkUserAccount(Teacher $teacher, int $userId, User $linkedBy): bool
    {
        DB::beginTransaction();
        try {
            $teacher->update([
                'user_id' => $userId,
                'updated_by' => $linkedBy->id
            ]);

            // Audit log
            $this->audit->logEntityOperation(
                $linkedBy,
                'LINK_USER',
                'Teacher',
                $teacher->id,
                ['user_id' => null],
                ['user_id' => $userId]
            );

            DB::commit();
            Log::info("Teacher {$teacher->id} linked to user {$userId}");

            return true;
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Teacher-User link failed: {$e->getMessage()}");
            return false;
        }
    }

    /**
     * Soft delete teacher
     * 
     * ENFORCES:
     * - Soft delete only (no hard delete)
     * - History records preserved
     */
    public function deleteTeacher(Teacher $teacher, User $deletedBy): bool
    {
        DB::beginTransaction();
        try {
            $teacher->delete();

            // Audit log
            $this->audit->logEntityOperation(
                $deletedBy,
                'DELETE',
                'Teacher',
                $teacher->id,
                $teacher->only(['agpr_number', 'full_name', 'employment_status']),
                ['deleted_at' => now(), 'note' => 'Soft delete - data preserved']
            );

            DB::commit();
            Log::warning("Teacher soft deleted: {$teacher->id} (AGPR: {$teacher->agpr_number}) by {$deletedBy->id}");

            return true;
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Teacher deletion failed: {$e->getMessage()}");
            return false;
        }
    }

    /**
     * Record change in teacher_history
     * 
     * PRIVATE METHOD - Internal use only
     */
    private function recordHistoryChange(
        Teacher $teacher,
        string $changeType,
        ?array $oldValues,
        array $newValues,
        \DateTime $effectiveDate,
        User $changedBy,
        ?string $orderNumber,
        ?\DateTime $orderDate,
        ?string $justification
    ): void {
        DB::table('teacher_history')->insert([
            'teacher_id' => $teacher->id,
            'change_type' => $changeType,
            
            'old_designation' => $oldValues['designation'] ?? null,
            'old_cadre' => $oldValues['cadre'] ?? null,
            'old_bps' => $oldValues['bps'] ?? null,
            'old_school_id' => $oldValues['school_id'] ?? null,
            'old_employment_status' => $oldValues['employment_status'] ?? null,
            
            'new_designation' => $newValues['designation'],
            'new_cadre' => $newValues['cadre'],
            'new_bps' => $newValues['bps'],
            'new_school_id' => $newValues['school_id'],
            'new_employment_status' => $newValues['employment_status'],
            
            'effective_date' => $effectiveDate,
            'order_number' => $orderNumber,
            'order_date' => $orderDate,
            'justification' => $justification,
            
            'changed_by' => $changedBy->id,
            'recorded_at' => now(),
            'created_at' => now(),
            'updated_at' => now()
        ]);
    }
}