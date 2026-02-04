<?php

namespace App\Core\Services\Teacher;

use App\Models\Teacher;
use App\Models\User;
use App\Core\Services\Audit\AuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Teacher Service (UPDATED FOR LEDGER ARCHITECTURE)
 * 
 * CRITICAL CHANGES:
 * - Uses TeacherLedgerService for all professional changes
 * - Never directly updates current_* fields
 * - All state changes via ledger inserts
 * 
 * DEPRECATED METHODS:
 * - transferTeacher() → Use TeacherLedgerService::recordSchoolPosting()
 * - promoteTeacher() → Use TeacherLedgerService::recordDesignationChange()
 * - updateStatus() → Use TeacherLedgerService::recordServiceEvent()
 */
class TeacherService
{
    private AuditService $audit;
    private TeacherLedgerService $ledger;

    public function __construct(
        AuditService $audit,
        TeacherLedgerService $ledger
    ) {
        $this->audit = $audit;
        $this->ledger = $ledger;
    }

    /**
     * Create new teacher record
     * 
     * UPDATED: Uses ledger for initial posting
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
            // AGPR uniqueness validation
            if (Teacher::where('agpr_number', $agprNumber)->exists()) {
                throw new \InvalidArgumentException("AGPR number {$agprNumber} already exists.");
            }

            if ($cnic && Teacher::where('cnic', $cnic)->exists()) {
                throw new \InvalidArgumentException("CNIC {$cnic} already exists.");
            }

            $retirementDate = (clone $dateOfBirth)->modify('+60 years');

            // Create teacher (without current_* fields - will be set by ledger)
            $teacher = Teacher::create(array_merge([
                'agpr_number' => $agprNumber,
                'date_of_birth' => $dateOfBirth,
                'initial_cadre' => $initialCadre,
                'date_of_joining' => $dateOfJoining,
                'cnic' => $cnic,
                'full_name' => $fullName,
                'father_name' => $fatherName,
                'gender' => $gender,
                'retirement_date' => $retirementDate,
                'created_by' => $createdBy->id,
                'updated_by' => $createdBy->id
            ], $additionalData));

            // Record initial service event (LEDGER)
            $this->ledger->recordServiceEvent(
                $teacher,
                'joining',
                $dateOfJoining,
                $createdBy,
                $additionalData['order_number'] ?? null,
                $additionalData['order_date'] ?? null,
                'Initial appointment in FDE',
                $additionalData['remarks'] ?? null
            );

            // Record initial designation (LEDGER)
            $this->ledger->recordDesignationChange(
                $teacher,
                $currentDesignation,
                $initialCadre,
                $currentBps,
                $dateOfJoining,
                $createdBy,
                $additionalData['order_number'] ?? null,
                $additionalData['order_date'] ?? null,
                'Initial designation'
            );

            // Record initial school posting (LEDGER)
            if ($currentSchoolId) {
                $this->ledger->recordSchoolPosting(
                    $teacher,
                    $currentSchoolId,
                    'initial_posting',
                    $dateOfJoining,
                    $createdBy,
                    $additionalData['order_number'] ?? null,
                    $additionalData['order_date'] ?? null,
                    'Initial posting'
                );
            }

            // Audit log
            $this->audit->logEntityOperation(
                $createdBy,
                'CREATE',
                'Teacher',
                $teacher->id,
                null,
                ['agpr_number' => $agprNumber, 'full_name' => $fullName]
            );

            DB::commit();
            Log::info("Teacher created via ledger: {$teacher->id} (AGPR: {$agprNumber})");

            return $teacher->fresh();
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Teacher creation failed: {$e->getMessage()}");
            throw $e;
        }
    }

    /**
     * Update teacher (personal data only)
     * 
     * CRITICAL: Professional data changes via ledger methods
     */
    public function updateTeacher(
        Teacher $teacher,
        array $data,
        User $updatedBy
    ): Teacher {
        DB::beginTransaction();
        try {
            $oldValues = $teacher->only(['full_name', 'father_name', 'mother_name', 'contact_number', 'address']);

            // Whitelist: ONLY personal data (NO current_* fields)
            $allowedFields = ['full_name', 'father_name', 'mother_name', 'contact_number', 'emergency_contact', 'address'];
            $updateData = array_intersect_key($data, array_flip($allowedFields));

            // Block immutable and derived fields
            $forbiddenFields = [
                'agpr_number',
                'date_of_birth',
                'initial_cadre',
                'date_of_joining',
                'cnic',
                'current_designation',  // DERIVED - use ledger
                'current_cadre',        // DERIVED - use ledger
                'current_bps',          // DERIVED - use ledger
                'current_school_id',    // DERIVED - use ledger
                'employment_status'     // DERIVED - use ledger
            ];

            foreach ($forbiddenFields as $field) {
                if (isset($data[$field])) {
                    Log::error("FORBIDDEN UPDATE: Attempted to update {$field} directly", [
                        'teacher_id' => $teacher->id,
                        'field' => $field,
                        'user_id' => $updatedBy->id
                    ]);
                    unset($data[$field]);
                }
            }

            $updateData['updated_by'] = $updatedBy->id;
            $teacher->update($updateData);

            $this->audit->logEntityOperation(
                $updatedBy,
                'UPDATE',
                'Teacher',
                $teacher->id,
                $oldValues,
                $teacher->only(array_keys($oldValues))
            );

            DB::commit();
            Log::info("Teacher personal data updated: {$teacher->id}");

            return $teacher->fresh();
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Teacher update failed: {$e->getMessage()}");
            throw $e;
        }
    }

    /**
     * Transfer teacher (DEPRECATED - use TeacherLedgerService)
     * 
     * @deprecated Use TeacherLedgerService::recordSchoolPosting()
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
        Log::warning('transferTeacher() is deprecated. Use TeacherLedgerService::recordSchoolPosting()');
        
        $this->ledger->recordSchoolPosting(
            $teacher,
            $newSchoolId,
            'transfer',
            $effectiveDate,
            $transferredBy,
            $orderNumber,
            $orderDate,
            $justification
        );

        return true;
    }

    /**
     * Promote teacher (DEPRECATED - use TeacherLedgerService)
     * 
     * @deprecated Use TeacherLedgerService::recordDesignationChange()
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
        Log::warning('promoteTeacher() is deprecated. Use TeacherLedgerService::recordDesignationChange()');
        
        $this->ledger->recordDesignationChange(
            $teacher,
            $newDesignation,
            $newCadre,
            $newBps,
            $effectiveDate,
            $promotedBy,
            $orderNumber,
            $orderDate,
            $justification
        );

        return true;
    }

    /**
     * Retire teacher
     */
    public function retireTeacher(
        Teacher $teacher,
        \DateTime $retirementDate,
        User $retiredBy,
        ?string $orderNumber = null,
        ?\DateTime $orderDate = null
    ): bool {
        $this->ledger->recordServiceEvent(
            $teacher,
            'retirement',
            $retirementDate,
            $retiredBy,
            $orderNumber,
            $orderDate,
            'Retirement from service'
        );

        return true;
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

            $this->audit->logEntityOperation(
                $linkedBy,
                'LINK_USER',
                'Teacher',
                $teacher->id,
                ['user_id' => null],
                ['user_id' => $userId]
            );

            DB::commit();
            return true;
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("User link failed: {$e->getMessage()}");
            return false;
        }
    }

    /**
     * Soft delete teacher
     */
    public function deleteTeacher(Teacher $teacher, User $deletedBy): bool
    {
        DB::beginTransaction();
        try {
            $teacher->delete();

            $this->audit->logEntityOperation(
                $deletedBy,
                'DELETE',
                'Teacher',
                $teacher->id,
                $teacher->only(['agpr_number', 'full_name']),
                ['deleted_at' => now()]
            );

            DB::commit();
            Log::warning("Teacher soft deleted: {$teacher->id}");
            return true;
        } catch (\Exception $e) {
            DB::rollBack();
            return false;
        }
    }
}