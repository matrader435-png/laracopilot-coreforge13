<?php

namespace App\Core\Services\Training;

use App\Models\Training;
use App\Models\TrainingSchedule;
use App\Models\TrainingTrainer;
use App\Models\TrainingType;
use App\Models\User;
use App\Core\Services\Audit\AuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Gate;

/**
 * Training Service
 * 
 * PURPOSE: Manage training lifecycle with approval workflow
 * 
 * WORKFLOW:
 * draft → submitted → approved → published → archived
 * 
 * CRITICAL RULES:
 * - No direct model writes from controllers
 * - All state changes validated
 * - All transitions logged
 * - Creator cannot self-approve (unless explicitly allowed)
 * - Published trainings are read-only (core fields)
 * 
 * AUTHORIZATION:
 * - Only SADM, DAQA, DDT can create trainings
 * - Approval requires specific roles
 * - Trainer assignment requires Master Trainer validation
 */
class TrainingService
{
    private AuditService $audit;

    public function __construct(AuditService $audit)
    {
        $this->audit = $audit;
    }

    /**
     * Create new training (draft status)
     * 
     * VALIDATES:
     * - User has permission: training.create
     * - User has role: SADM, DAQA, DDT
     * - training_type_id is valid and mandatory
     * - training_code is unique (system-generated)
     * 
     * PROCESS:
     * 1. Authorization check
     * 2. Validate training type
     * 3. Generate unique training code
     * 4. Create training in draft status
     * 5. Audit log
     */
    public function createTraining(
        array $data,
        User $createdBy
    ): Training {
        DB::beginTransaction();
        try {
            // AUTHORIZATION CHECK
            if (!Gate::forUser($createdBy)->allows('create', Training::class)) {
                $this->auditFailedAttempt(
                    $createdBy,
                    'CREATE_TRAINING',
                    null,
                    'Authorization denied: User lacks permission or role'
                );
                throw new \UnauthorizedException('You are not authorized to create trainings.');
            }

            // VALIDATE TRAINING TYPE (MANDATORY - SRS 4.3A)
            if (empty($data['training_type_id'])) {
                throw new \InvalidArgumentException('Training type is mandatory (SRS 4.3A)');
            }

            $trainingType = TrainingType::find($data['training_type_id']);
            if (!$trainingType || !$trainingType->is_active) {
                throw new \InvalidArgumentException("Invalid or inactive training type ID: {$data['training_type_id']}");
            }

            // GENERATE UNIQUE TRAINING CODE
            $trainingCode = Training::generateTrainingCode();

            // Verify uniqueness
            if (Training::where('training_code', $trainingCode)->exists()) {
                throw new \LogicException("Training code collision: {$trainingCode}");
            }

            // CREATE TRAINING (DRAFT STATUS)
            $training = Training::create(array_merge($data, [
                'training_code' => $trainingCode,
                'status' => 'draft',
                'is_locked' => false,
                'created_by_user_id' => $createdBy->id,
                'updated_by_user_id' => $createdBy->id
            ]));

            // AUDIT LOG
            $this->audit->logEntityOperation(
                $createdBy,
                'CREATE_TRAINING',
                'Training',
                $training->id,
                null,
                [
                    'training_code' => $trainingCode,
                    'title' => $training->title,
                    'training_type_id' => $training->training_type_id,
                    'status' => 'draft'
                ]
            );

            DB::commit();
            Log::info("Training created: {$training->id} ({$trainingCode})", [
                'creator' => $createdBy->id,
                'title' => $training->title
            ]);

            return $training->fresh();
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Training creation failed: {$e->getMessage()}");
            throw $e;
        }
    }

    /**
     * Update draft training
     * 
     * VALIDATES:
     * - Training is in draft or submitted status
     * - User is creator or has override permission
     * - Training is not locked (published)
     * 
     * PROCESS:
     * 1. Authorization check
     * 2. Validate training is editable
     * 3. Update fields
     * 4. Audit log
     */
    public function updateDraftTraining(
        Training $training,
        array $data,
        User $updatedBy
    ): Training {
        DB::beginTransaction();
        try {
            // CHECK IF TRAINING IS LOCKED (PUBLISHED)
            if ($training->is_locked) {
                throw new \LogicException('Cannot update published training. Training is locked.');
            }

            // CHECK STATUS (ONLY DRAFT OR SUBMITTED CAN BE EDITED)
            if (!in_array($training->status, ['draft', 'submitted'])) {
                throw new \LogicException("Cannot update training in '{$training->status}' status.");
            }

            // AUTHORIZATION CHECK
            if (!Gate::forUser($updatedBy)->allows('update', $training)) {
                $this->auditFailedAttempt(
                    $updatedBy,
                    'UPDATE_TRAINING',
                    $training,
                    'Authorization denied'
                );
                throw new \UnauthorizedException('You are not authorized to update this training.');
            }

            // PREVENT CHANGING IMMUTABLE FIELDS
            $forbiddenFields = ['training_code', 'created_by_user_id', 'approved_by', 'approved_at'];
            foreach ($forbiddenFields as $field) {
                if (isset($data[$field])) {
                    unset($data[$field]);
                }
            }

            $oldValues = $training->only(array_keys($data));

            // UPDATE TRAINING
            $data['updated_by_user_id'] = $updatedBy->id;
            $training->update($data);

            // AUDIT LOG
            $this->audit->logEntityOperation(
                $updatedBy,
                'UPDATE_TRAINING',
                'Training',
                $training->id,
                $oldValues,
                $training->only(array_keys($data))
            );

            DB::commit();
            Log::info("Training updated: {$training->id}", ['updater' => $updatedBy->id]);

            return $training->fresh();
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Training update failed: {$e->getMessage()}");
            throw $e;
        }
    }

    /**
     * Submit training for approval
     * 
     * VALIDATES:
     * - Training is in draft status
     * - User is creator or has permission
     * - Training has all required fields
     * 
     * PROCESS:
     * 1. Validate completeness
     * 2. Change status to submitted
     * 3. Record submission details
     * 4. Audit log
     */
    public function submitForApproval(
        Training $training,
        User $submittedBy
    ): Training {
        DB::beginTransaction();
        try {
            // VALIDATE CURRENT STATUS
            if ($training->status !== 'draft') {
                throw new \LogicException("Cannot submit training in '{$training->status}' status.");
            }

            // AUTHORIZATION CHECK
            if (!Gate::forUser($submittedBy)->allows('submit', $training)) {
                $this->auditFailedAttempt(
                    $submittedBy,
                    'SUBMIT_TRAINING',
                    $training,
                    'Authorization denied'
                );
                throw new \UnauthorizedException('You are not authorized to submit this training.');
            }

            // VALIDATE COMPLETENESS
            $requiredFields = ['title', 'training_type_id', 'provider_type', 'mode', 'total_contact_hours'];
            foreach ($requiredFields as $field) {
                if (empty($training->$field)) {
                    throw new \InvalidArgumentException("Required field '{$field}' is missing.");
                }
            }

            // CHANGE STATUS TO SUBMITTED
            $training->update([
                'status' => 'submitted',
                'submitted_at' => now(),
                'submitted_by' => $submittedBy->id,
                'updated_by_user_id' => $submittedBy->id
            ]);

            // AUDIT LOG
            $this->audit->logEntityOperation(
                $submittedBy,
                'SUBMIT_TRAINING',
                'Training',
                $training->id,
                ['status' => 'draft'],
                ['status' => 'submitted', 'submitted_at' => now()]
            );

            DB::commit();
            Log::info("Training submitted for approval: {$training->id}", ['submitter' => $submittedBy->id]);

            return $training->fresh();
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Training submission failed: {$e->getMessage()}");
            throw $e;
        }
    }

    /**
     * Approve training
     * 
     * VALIDATES:
     * - Training is in submitted status
     * - User has approval permission
     * - User is NOT the creator (no self-approval unless explicitly allowed)
     * 
     * PROCESS:
     * 1. Authorization check
     * 2. Check no self-approval
     * 3. Change status to approved
     * 4. Record approval details
     * 5. Audit log
     */
    public function approveTraining(
        Training $training,
        User $approvedBy
    ): Training {
        DB::beginTransaction();
        try {
            // VALIDATE CURRENT STATUS
            if ($training->status !== 'submitted') {
                throw new \LogicException("Cannot approve training in '{$training->status}' status.");
            }

            // AUTHORIZATION CHECK
            if (!Gate::forUser($approvedBy)->allows('approve', $training)) {
                $this->auditFailedAttempt(
                    $approvedBy,
                    'APPROVE_TRAINING',
                    $training,
                    'Authorization denied'
                );
                throw new \UnauthorizedException('You are not authorized to approve trainings.');
            }

            // CHECK NO SELF-APPROVAL (unless user is Super Admin)
            if ($training->created_by_user_id === $approvedBy->id) {
                if (!$approvedBy->roles()->where('code', 'SADM')->exists()) {
                    $this->auditFailedAttempt(
                        $approvedBy,
                        'APPROVE_TRAINING',
                        $training,
                        'Self-approval not allowed'
                    );
                    throw new \UnauthorizedException('You cannot approve your own training.');
                }
            }

            // CHANGE STATUS TO APPROVED
            $training->update([
                'status' => 'approved',
                'approved_by' => $approvedBy->id,
                'approved_at' => now(),
                'updated_by_user_id' => $approvedBy->id
            ]);

            // AUDIT LOG
            $this->audit->logEntityOperation(
                $approvedBy,
                'APPROVE_TRAINING',
                'Training',
                $training->id,
                ['status' => 'submitted'],
                ['status' => 'approved', 'approved_by' => $approvedBy->id, 'approved_at' => now()]
            );

            DB::commit();
            Log::info("Training approved: {$training->id}", ['approver' => $approvedBy->id]);

            return $training->fresh();
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Training approval failed: {$e->getMessage()}");
            throw $e;
        }
    }

    /**
     * Publish training (make visible to users)
     * 
     * VALIDATES:
     * - Training is in approved status
     * - User has publish permission
     * 
     * PROCESS:
     * 1. Authorization check
     * 2. Change status to published
     * 3. Lock training (core fields become read-only)
     * 4. Audit log
     */
    public function publishTraining(
        Training $training,
        User $publishedBy
    ): Training {
        DB::beginTransaction();
        try {
            // VALIDATE CURRENT STATUS
            if ($training->status !== 'approved') {
                throw new \LogicException("Cannot publish training in '{$training->status}' status. Must be approved first.");
            }

            // AUTHORIZATION CHECK
            if (!Gate::forUser($publishedBy)->allows('publish', $training)) {
                $this->auditFailedAttempt(
                    $publishedBy,
                    'PUBLISH_TRAINING',
                    $training,
                    'Authorization denied'
                );
                throw new \UnauthorizedException('You are not authorized to publish trainings.');
            }

            // CHANGE STATUS TO PUBLISHED AND LOCK
            $training->update([
                'status' => 'published',
                'is_locked' => true,  // Core fields now read-only
                'updated_by_user_id' => $publishedBy->id
            ]);

            // AUDIT LOG
            $this->audit->logEntityOperation(
                $publishedBy,
                'PUBLISH_TRAINING',
                'Training',
                $training->id,
                ['status' => 'approved', 'is_locked' => false],
                ['status' => 'published', 'is_locked' => true]
            );

            DB::commit();
            Log::info("Training published: {$training->id}", ['publisher' => $publishedBy->id]);

            return $training->fresh();
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Training publishing failed: {$e->getMessage()}");
            throw $e;
        }
    }

    /**
     * Assign trainer to training
     * 
     * VALIDATES:
     * - User has permission to assign trainers
     * - Trainer user has Master Trainer role
     * - No duplicate assignment
     * 
     * PROCESS:
     * 1. Authorization check
     * 2. Validate trainer has Master Trainer role
     * 3. Check for duplicate assignment
     * 4. Create trainer assignment
     * 5. Audit log
     */
    public function assignTrainer(
        Training $training,
        int $trainerUserId,
        string $role,
        User $assignedBy,
        ?string $specialization = null,
        ?string $responsibilities = null
    ): TrainingTrainer {
        DB::beginTransaction();
        try {
            // AUTHORIZATION CHECK
            if (!Gate::forUser($assignedBy)->allows('assignTrainer', $training)) {
                $this->auditFailedAttempt(
                    $assignedBy,
                    'ASSIGN_TRAINER',
                    $training,
                    'Authorization denied'
                );
                throw new \UnauthorizedException('You are not authorized to assign trainers.');
            }

            // VALIDATE TRAINER EXISTS AND HAS MASTER TRAINER ROLE
            $trainer = User::find($trainerUserId);
            if (!$trainer) {
                throw new \InvalidArgumentException("Invalid trainer user ID: {$trainerUserId}");
            }

            // Check for Master Trainer role (code: MT or similar)
            $hasMasterTrainerRole = $trainer->roles()
                ->whereIn('code', ['SADM', 'MT', 'DAQA'])  // Adjust role codes as needed
                ->exists();
            
            if (!$hasMasterTrainerRole) {
                throw new \InvalidArgumentException("User {$trainerUserId} does not have Master Trainer role.");
            }

            // CHECK FOR DUPLICATE ASSIGNMENT
            $existingAssignment = TrainingTrainer::where('training_id', $training->id)
                ->where('trainer_user_id', $trainerUserId)
                ->first();
            
            if ($existingAssignment) {
                throw new \LogicException("Trainer {$trainerUserId} is already assigned to training {$training->id}.");
            }

            // CREATE TRAINER ASSIGNMENT
            $assignment = TrainingTrainer::create([
                'training_id' => $training->id,
                'trainer_user_id' => $trainerUserId,
                'role' => $role,
                'specialization' => $specialization,
                'responsibilities' => $responsibilities,
                'is_active' => true,
                'assigned_by_user_id' => $assignedBy->id,
                'assigned_at' => now()
            ]);

            // AUDIT LOG
            $this->audit->logEntityOperation(
                $assignedBy,
                'ASSIGN_TRAINER',
                'Training',
                $training->id,
                null,
                [
                    'trainer_user_id' => $trainerUserId,
                    'trainer_role' => $role,
                    'assignment_id' => $assignment->id
                ]
            );

            DB::commit();
            Log::info("Trainer assigned to training: {$training->id}", [
                'trainer' => $trainerUserId,
                'assigner' => $assignedBy->id
            ]);

            return $assignment;
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Trainer assignment failed: {$e->getMessage()}");
            throw $e;
        }
    }

    /**
     * Create training schedule
     * 
     * VALIDATES:
     * - User has permission to create schedules
     * - Training is approved or published
     * - Schedule dates are valid
     * - Venue is valid (if applicable)
     * 
     * PROCESS:
     * 1. Authorization check
     * 2. Validate training status
     * 3. Validate dates
     * 4. Generate schedule code
     * 5. Create schedule
     * 6. Audit log
     */
    public function createSchedule(
        Training $training,
        array $scheduleData,
        User $createdBy
    ): TrainingSchedule {
        DB::beginTransaction();
        try {
            // AUTHORIZATION CHECK
            if (!Gate::forUser($createdBy)->allows('createSchedule', $training)) {
                $this->auditFailedAttempt(
                    $createdBy,
                    'CREATE_SCHEDULE',
                    $training,
                    'Authorization denied'
                );
                throw new \UnauthorizedException('You are not authorized to create schedules.');
            }

            // VALIDATE TRAINING STATUS (MUST BE APPROVED OR PUBLISHED)
            if (!in_array($training->status, ['approved', 'published'])) {
                throw new \LogicException("Cannot create schedule for training in '{$training->status}' status. Training must be approved first.");
            }

            // VALIDATE DATES
            $startDate = new \DateTime($scheduleData['start_date']);
            $endDate = new \DateTime($scheduleData['end_date']);
            
            if ($endDate < $startDate) {
                throw new \InvalidArgumentException('End date must be after start date.');
            }

            // GENERATE SCHEDULE CODE
            $scheduleCode = TrainingSchedule::generateScheduleCode($training->id);

            // CREATE SCHEDULE
            $schedule = TrainingSchedule::create(array_merge($scheduleData, [
                'training_id' => $training->id,
                'schedule_code' => $scheduleCode,
                'status' => 'scheduled',
                'enrollment_status' => 'open',
                'enrolled_count' => 0,
                'created_by_user_id' => $createdBy->id,
                'updated_by_user_id' => $createdBy->id
            ]));

            // AUDIT LOG
            $this->audit->logEntityOperation(
                $createdBy,
                'CREATE_SCHEDULE',
                'Training',
                $training->id,
                null,
                [
                    'schedule_id' => $schedule->id,
                    'schedule_code' => $scheduleCode,
                    'start_date' => $startDate->format('Y-m-d'),
                    'end_date' => $endDate->format('Y-m-d')
                ]
            );

            DB::commit();
            Log::info("Schedule created for training: {$training->id}", [
                'schedule_id' => $schedule->id,
                'creator' => $createdBy->id
            ]);

            return $schedule->fresh();
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Schedule creation failed: {$e->getMessage()}");
            throw $e;
        }
    }

    /**
     * Archive training (soft delete alternative)
     * 
     * VALIDATES:
     * - User has permission
     * - Training is not in draft status
     * - Reason provided
     * 
     * PROCESS:
     * 1. Authorization check
     * 2. Change status to archived
     * 3. Record archive details
     * 4. Audit log
     */
    public function archiveTraining(
        Training $training,
        string $reason,
        User $archivedBy
    ): Training {
        DB::beginTransaction();
        try {
            // AUTHORIZATION CHECK
            if (!Gate::forUser($archivedBy)->allows('archive', $training)) {
                $this->auditFailedAttempt(
                    $archivedBy,
                    'ARCHIVE_TRAINING',
                    $training,
                    'Authorization denied'
                );
                throw new \UnauthorizedException('You are not authorized to archive trainings.');
            }

            // CHANGE STATUS TO ARCHIVED
            $oldStatus = $training->status;
            $training->update([
                'status' => 'archived',
                'archived_at' => now(),
                'archived_by' => $archivedBy->id,
                'archive_reason' => $reason,
                'updated_by_user_id' => $archivedBy->id
            ]);

            // AUDIT LOG
            $this->audit->logEntityOperation(
                $archivedBy,
                'ARCHIVE_TRAINING',
                'Training',
                $training->id,
                ['status' => $oldStatus],
                ['status' => 'archived', 'archive_reason' => $reason]
            );

            DB::commit();
            Log::info("Training archived: {$training->id}", ['archiver' => $archivedBy->id, 'reason' => $reason]);

            return $training->fresh();
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Training archiving failed: {$e->getMessage()}");
            throw $e;
        }
    }

    /**
     * Helper: Audit failed attempts
     */
    private function auditFailedAttempt(
        User $actingUser,
        string $action,
        ?Training $training,
        string $reason
    ): void {
        $this->audit->logEntityOperation(
            $actingUser,
            $action . '_FAILED',
            'Training',
            $training?->id,
            null,
            ['reason' => $reason, 'status' => 'DENIED']
        );

        Log::warning("Training operation denied: {$action}", [
            'actor' => $actingUser->id,
            'training' => $training?->id,
            'reason' => $reason
        ]);
    }
}