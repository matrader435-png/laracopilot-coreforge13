<?php

namespace App\Core\Services\Assessment;

use App\Models\Assessment;
use App\Models\AssessmentResult;
use App\Models\AssessmentEvidence;
use App\Models\Training;
use App\Models\Teacher;
use App\Models\User;
use App\Models\TrainingEnrollment;
use App\Models\AttendanceSession;
use App\Models\AttendanceRecord;
use App\Core\Services\Audit\AuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\UploadedFile;

/**
 * Assessment Service
 * 
 * PURPOSE: Manage assessment lifecycle with evidence versioning and locking
 * 
 * FLOW:
 * 1. Create assessment definition (pre/post)
 * 2. Teacher submits evidence
 * 3. Evaluator scores result
 * 4. Lock result (immutable)
 * 5. Lock evidence (immutable)
 * 
 * CRITICAL RULES:
 * - No assessment without attendance completion (checked)
 * - No result without assessment
 * - No evidence without result
 * - Locked results/evidence are read-only
 * - Evidence is versioned (old versions retained)
 * - No credit calculation (deferred to Credit Ledger Module)
 * - All operations audited
 */
class AssessmentService
{
    private AuditService $audit;

    public function __construct(AuditService $audit)
    {
        $this->audit = $audit;
    }

    /**
     * Create assessment definition
     * 
     * VALIDATES:
     * - User has permission: assessment.create
     * - User is authorized role (SADM, DAQA, MT)
     * - Training exists
     * - No duplicate assessment of same type for training
     * - Passing score <= max score
     * 
     * PROCESS:
     * 1. Authorization check
     * 2. Validate training
     * 3. Check for duplicate
     * 4. Validate scoring logic
     * 5. Create assessment
     * 6. Audit log
     */
    public function createAssessment(
        int $trainingId,
        string $assessmentType,
        string $title,
        ?string $description,
        ?string $instructions,
        float $maxScore,
        float $passingScore,
        ?int $durationMinutes,
        int $attemptsAllowed,
        string $gradingType,
        User $createdBy
    ): Assessment {
        DB::beginTransaction();
        try {
            // AUTHORIZATION CHECK
            if (!Gate::forUser($createdBy)->allows('create', Assessment::class)) {
                $this->auditFailedAttempt(
                    $createdBy,
                    'CREATE_ASSESSMENT',
                    null,
                    null,
                    'Authorization denied'
                );
                throw new \UnauthorizedException('You are not authorized to create assessments.');
            }

            // VALIDATE TRAINING EXISTS
            $training = Training::find($trainingId);
            if (!$training) {
                throw new \InvalidArgumentException("Invalid training ID: {$trainingId}");
            }

            // VALIDATE ASSESSMENT TYPE
            if (!in_array($assessmentType, ['pre', 'post'])) {
                throw new \InvalidArgumentException("Invalid assessment type: {$assessmentType}. Must be 'pre' or 'post'.");
            }

            // CHECK FOR DUPLICATE (one assessment per type per training)
            $existingAssessment = Assessment::where('training_id', $trainingId)
                ->where('assessment_type', $assessmentType)
                ->first();
            
            if ($existingAssessment) {
                throw new \LogicException("A {$assessmentType}-assessment already exists for training {$trainingId}.");
            }

            // VALIDATE SCORING LOGIC
            if ($passingScore > $maxScore) {
                throw new \InvalidArgumentException('Passing score cannot exceed maximum score.');
            }

            if ($passingScore < 0 || $maxScore <= 0) {
                throw new \InvalidArgumentException('Scores must be positive numbers.');
            }

            // VALIDATE GRADING TYPE
            if (!in_array($gradingType, ['manual', 'automatic'])) {
                throw new \InvalidArgumentException("Invalid grading type: {$gradingType}. Must be 'manual' or 'automatic'.");
            }

            // CREATE ASSESSMENT
            $assessment = Assessment::create([
                'training_id' => $trainingId,
                'assessment_type' => $assessmentType,
                'title' => $title,
                'description' => $description,
                'instructions' => $instructions,
                'max_score' => $maxScore,
                'passing_score' => $passingScore,
                'is_active' => true,
                'is_locked' => false,
                'duration_minutes' => $durationMinutes,
                'attempts_allowed' => $attemptsAllowed,
                'grading_type' => $gradingType,
                'created_by_user_id' => $createdBy->id,
                'updated_by_user_id' => $createdBy->id
            ]);

            // AUDIT LOG
            $this->audit->logEntityOperation(
                $createdBy,
                'CREATE_ASSESSMENT',
                'Assessment',
                $assessment->id,
                null,
                [
                    'training_id' => $trainingId,
                    'assessment_type' => $assessmentType,
                    'title' => $title,
                    'max_score' => $maxScore,
                    'passing_score' => $passingScore
                ]
            );

            DB::commit();
            Log::info("Assessment created: {$assessment->id}", [
                'creator' => $createdBy->id,
                'training' => $trainingId,
                'type' => $assessmentType
            ]);

            return $assessment->fresh();
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Assessment creation failed: {$e->getMessage()}");
            throw $e;
        }
    }

    /**
     * Submit evidence for assessment
     * 
     * VALIDATES:
     * - Teacher is enrolled in training
     * - Attendance requirement met (if applicable)
     * - Result exists (or create if first submission)
     * - Evidence not locked
     * - User is teacher or authorized to submit on behalf
     * - File type and size valid (if file evidence)
     * 
     * PROCESS:
     * 1. Validate teacher enrollment
     * 2. Check attendance completion
     * 3. Create or get assessment result
     * 4. Version existing evidence (if replacing)
     * 5. Upload and store evidence
     * 6. Calculate file hash (integrity)
     * 7. Audit log
     */
    public function submitEvidence(
        Assessment $assessment,
        int $teacherId,
        string $evidenceType,
        $evidenceData, // UploadedFile, URL string, or text string
        ?string $title,
        ?string $description,
        User $submittedBy
    ): AssessmentEvidence {
        DB::beginTransaction();
        try {
            // VALIDATE EVIDENCE TYPE
            if (!in_array($evidenceType, ['file', 'url', 'text'])) {
                throw new \InvalidArgumentException("Invalid evidence type: {$evidenceType}. Must be 'file', 'url', or 'text'.");
            }

            // VALIDATE TEACHER EXISTS
            $teacher = Teacher::find($teacherId);
            if (!$teacher) {
                throw new \InvalidArgumentException("Invalid teacher ID: {$teacherId}");
            }

            // AUTHORIZATION CHECK (teacher can only submit own evidence)
            if (!Gate::forUser($submittedBy)->allows('submitEvidence', [$assessment, $teacher])) {
                $this->auditFailedAttempt(
                    $submittedBy,
                    'SUBMIT_EVIDENCE',
                    $assessment,
                    $teacherId,
                    'Authorization denied: Can only submit own evidence'
                );
                throw new \UnauthorizedException('You can only submit evidence for your own assessments.');
            }

            // VALIDATE TEACHER ENROLLMENT
            $enrollment = TrainingEnrollment::where('training_id', $assessment->training_id)
                ->where('teacher_id', $teacherId)
                ->whereIn('enrollment_status', ['approved', 'enrolled'])
                ->first();
            
            if (!$enrollment) {
                throw new \UnauthorizedException("Teacher {$teacherId} is not enrolled in training {$assessment->training_id}.");
            }

            // CHECK ATTENDANCE COMPLETION (if post-assessment)
            if ($assessment->isPostAssessment()) {
                $attendanceCompliance = $this->checkAttendanceCompliance($enrollment);
                if (!$attendanceCompliance['is_met']) {
                    throw new \LogicException("Cannot submit evidence. Attendance requirement not met: {$attendanceCompliance['message']}");
                }
            }

            // GET OR CREATE ASSESSMENT RESULT
            $result = AssessmentResult::where('assessment_id', $assessment->id)
                ->where('teacher_id', $teacherId)
                ->first();
            
            if (!$result) {
                // Create new result (pending status)
                $result = AssessmentResult::create([
                    'assessment_id' => $assessment->id,
                    'teacher_id' => $teacherId,
                    'score' => null,
                    'result_status' => 'pending',
                    'submitted_at' => now(),
                    'attempt_number' => 1,
                    'is_locked' => false
                ]);
            }

            // CHECK RESULT NOT LOCKED
            if ($result->isLocked()) {
                throw new \LogicException('Cannot add evidence. Assessment result is locked.');
            }

            // VERSION EXISTING EVIDENCE (if replacing)
            $previousEvidence = AssessmentEvidence::where('assessment_result_id', $result->id)
                ->where('is_current_version', true)
                ->first();
            
            $version = 1;
            $replacesEvidenceId = null;
            
            if ($previousEvidence) {
                // Mark previous evidence as not current
                $previousEvidence->update(['is_current_version' => false]);
                $version = $previousEvidence->version + 1;
                $replacesEvidenceId = $previousEvidence->id;
            }

            // PROCESS EVIDENCE BASED ON TYPE
            $evidenceRecord = null;
            
            if ($evidenceType === 'file') {
                $evidenceRecord = $this->storeFileEvidence(
                    $result,
                    $evidenceData,
                    $title,
                    $description,
                    $version,
                    $replacesEvidenceId,
                    $submittedBy
                );
            } elseif ($evidenceType === 'url') {
                $evidenceRecord = $this->storeUrlEvidence(
                    $result,
                    $evidenceData,
                    $title,
                    $description,
                    $version,
                    $replacesEvidenceId,
                    $submittedBy
                );
            } elseif ($evidenceType === 'text') {
                $evidenceRecord = $this->storeTextEvidence(
                    $result,
                    $evidenceData,
                    $title,
                    $description,
                    $version,
                    $replacesEvidenceId,
                    $submittedBy
                );
            }

            // UPDATE RESULT SUBMISSION TIMESTAMP
            $result->update(['submitted_at' => now()]);

            // AUDIT LOG
            $this->audit->logEntityOperation(
                $submittedBy,
                'SUBMIT_EVIDENCE',
                'AssessmentEvidence',
                $evidenceRecord->id,
                null,
                [
                    'assessment_id' => $assessment->id,
                    'teacher_id' => $teacherId,
                    'evidence_type' => $evidenceType,
                    'version' => $version
                ]
            );

            DB::commit();
            Log::info("Evidence submitted: {$evidenceRecord->id}", [
                'submitter' => $submittedBy->id,
                'teacher' => $teacherId,
                'assessment' => $assessment->id,
                'version' => $version
            ]);

            return $evidenceRecord->fresh();
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Evidence submission failed: {$e->getMessage()}");
            throw $e;
        }
    }

    /**
     * Evaluate assessment result
     * 
     * VALIDATES:
     * - User has permission: assessment.evaluate
     * - User is authorized role (SADM, DAQA, MT)
     * - Result exists
     * - Result not locked
     * - Score is valid
     * - Evaluator is not the teacher (no self-evaluation)
     * 
     * PROCESS:
     * 1. Authorization check
     * 2. Validate score
     * 3. Check no self-evaluation
     * 4. Update result with score and status
     * 5. Audit log
     */
    public function evaluateAssessment(
        AssessmentResult $result,
        float $score,
        ?string $remarks,
        User $evaluatedBy
    ): AssessmentResult {
        DB::beginTransaction();
        try {
            // AUTHORIZATION CHECK
            if (!Gate::forUser($evaluatedBy)->allows('evaluate', $result)) {
                $this->auditFailedAttempt(
                    $evaluatedBy,
                    'EVALUATE_ASSESSMENT',
                    $result->assessment,
                    $result->teacher_id,
                    'Authorization denied'
                );
                throw new \UnauthorizedException('You are not authorized to evaluate this assessment.');
            }

            // CHECK RESULT NOT LOCKED
            if ($result->isLocked()) {
                throw new \LogicException('Cannot evaluate locked assessment result.');
            }

            // VALIDATE SCORE
            if ($score < 0 || $score > $result->assessment->max_score) {
                throw new \InvalidArgumentException("Score must be between 0 and {$result->assessment->max_score}.");
            }

            // CHECK NO SELF-EVALUATION
            $teacher = $result->teacher;
            if ($teacher->user_id === $evaluatedBy->id) {
                $this->auditFailedAttempt(
                    $evaluatedBy,
                    'EVALUATE_ASSESSMENT',
                    $result->assessment,
                    $result->teacher_id,
                    'Self-evaluation not allowed'
                );
                throw new \UnauthorizedException('Teachers cannot evaluate their own assessments.');
            }

            // DETERMINE RESULT STATUS (pass/fail)
            $resultStatus = $result->assessment->hasPassingScore($score) ? 'pass' : 'fail';

            // UPDATE RESULT
            $result->update([
                'score' => $score,
                'result_status' => $resultStatus,
                'evaluated_by_user_id' => $evaluatedBy->id,
                'evaluated_at' => now(),
                'evaluator_remarks' => $remarks
            ]);

            // AUDIT LOG
            $this->audit->logEntityOperation(
                $evaluatedBy,
                'EVALUATE_ASSESSMENT',
                'AssessmentResult',
                $result->id,
                ['result_status' => 'pending', 'score' => null],
                ['result_status' => $resultStatus, 'score' => $score]
            );

            DB::commit();
            Log::info("Assessment evaluated: {$result->id}", [
                'evaluator' => $evaluatedBy->id,
                'teacher' => $result->teacher_id,
                'score' => $score,
                'status' => $resultStatus
            ]);

            return $result->fresh();
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Assessment evaluation failed: {$e->getMessage()}");
            throw $e;
        }
    }

    /**
     * Lock assessment result (finalize)
     * 
     * VALIDATES:
     * - User has permission: assessment.lock
     * - Result is evaluated
     * - Result not already locked
     * - Lock reason provided
     * 
     * PROCESS:
     * 1. Authorization check
     * 2. Validate result is evaluated
     * 3. Lock result (immutable)
     * 4. Lock all associated evidence (immutable)
     * 5. Audit log
     */
    public function lockResult(
        AssessmentResult $result,
        string $lockReason,
        User $lockedBy
    ): AssessmentResult {
        DB::beginTransaction();
        try {
            // AUTHORIZATION CHECK
            if (!Gate::forUser($lockedBy)->allows('lock', $result)) {
                $this->auditFailedAttempt(
                    $lockedBy,
                    'LOCK_RESULT',
                    $result->assessment,
                    $result->teacher_id,
                    'Authorization denied'
                );
                throw new \UnauthorizedException('You are not authorized to lock assessment results.');
            }

            // CHECK RESULT IS EVALUATED
            if (!$result->isEvaluated()) {
                throw new \LogicException('Cannot lock result. Result must be evaluated first.');
            }

            // CHECK RESULT NOT ALREADY LOCKED
            if ($result->isLocked()) {
                throw new \LogicException('Result is already locked.');
            }

            // VALIDATE LOCK REASON PROVIDED
            if (empty($lockReason)) {
                throw new \InvalidArgumentException('Lock reason is required.');
            }

            // LOCK RESULT
            $result->update([
                'is_locked' => true,
                'locked_at' => now(),
                'locked_by_user_id' => $lockedBy->id,
                'lock_reason' => $lockReason
            ]);

            // LOCK ALL ASSOCIATED EVIDENCE
            AssessmentEvidence::where('assessment_result_id', $result->id)
                ->update([
                    'is_locked' => true,
                    'locked_at' => now(),
                    'locked_by_user_id' => $lockedBy->id
                ]);

            // AUDIT LOG
            $this->audit->logEntityOperation(
                $lockedBy,
                'LOCK_RESULT',
                'AssessmentResult',
                $result->id,
                ['is_locked' => false],
                ['is_locked' => true, 'lock_reason' => $lockReason]
            );

            DB::commit();
            Log::info("Assessment result locked: {$result->id}", ['locker' => $lockedBy->id]);

            return $result->fresh();
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Result locking failed: {$e->getMessage()}");
            throw $e;
        }
    }

    /**
     * Helper: Store file evidence
     */
    private function storeFileEvidence(
        AssessmentResult $result,
        UploadedFile $file,
        ?string $title,
        ?string $description,
        int $version,
        ?int $replacesEvidenceId,
        User $uploadedBy
    ): AssessmentEvidence {
        // VALIDATE FILE TYPE (configurable whitelist)
        $allowedMimeTypes = [
            'application/pdf',
            'application/msword',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/vnd.ms-excel',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'image/jpeg',
            'image/png',
            'image/gif'
        ];
        
        if (!in_array($file->getMimeType(), $allowedMimeTypes)) {
            throw new \InvalidArgumentException("File type '{$file->getMimeType()}' not allowed. Allowed types: PDF, Word, Excel, Images.");
        }

        // VALIDATE FILE SIZE (10MB max)
        $maxSizeBytes = 10 * 1024 * 1024; // 10MB
        if ($file->getSize() > $maxSizeBytes) {
            throw new \InvalidArgumentException('File size exceeds maximum allowed (10MB).');
        }

        // SECURE FILE STORAGE PATH
        $storagePath = 'assessment-evidence/' . $result->assessment_id . '/' . $result->teacher_id;
        $filename = time() . '_' . $file->getClientOriginalName();
        $filePath = $file->storeAs($storagePath, $filename, 'private');

        // CALCULATE FILE HASH (integrity)
        $fileContent = Storage::disk('private')->get($filePath);
        $fileHash = hash('sha256', $fileContent);

        // CREATE EVIDENCE RECORD
        return AssessmentEvidence::create([
            'assessment_result_id' => $result->id,
            'evidence_type' => 'file',
            'file_path' => $filePath,
            'original_filename' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType(),
            'file_size' => $file->getSize(),
            'file_hash' => $fileHash,
            'title' => $title,
            'description' => $description,
            'version' => $version,
            'replaces_evidence_id' => $replacesEvidenceId,
            'is_current_version' => true,
            'is_locked' => false,
            'uploaded_by_user_id' => $uploadedBy->id,
            'uploaded_at' => now()
        ]);
    }

    /**
     * Helper: Store URL evidence
     */
    private function storeUrlEvidence(
        AssessmentResult $result,
        string $url,
        ?string $title,
        ?string $description,
        int $version,
        ?int $replacesEvidenceId,
        User $uploadedBy
    ): AssessmentEvidence {
        // VALIDATE URL FORMAT
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            throw new \InvalidArgumentException('Invalid URL format.');
        }

        return AssessmentEvidence::create([
            'assessment_result_id' => $result->id,
            'evidence_type' => 'url',
            'evidence_url' => $url,
            'title' => $title,
            'description' => $description,
            'version' => $version,
            'replaces_evidence_id' => $replacesEvidenceId,
            'is_current_version' => true,
            'is_locked' => false,
            'uploaded_by_user_id' => $uploadedBy->id,
            'uploaded_at' => now()
        ]);
    }

    /**
     * Helper: Store text evidence
     */
    private function storeTextEvidence(
        AssessmentResult $result,
        string $text,
        ?string $title,
        ?string $description,
        int $version,
        ?int $replacesEvidenceId,
        User $uploadedBy
    ): AssessmentEvidence {
        return AssessmentEvidence::create([
            'assessment_result_id' => $result->id,
            'evidence_type' => 'text',
            'evidence_text' => $text,
            'title' => $title,
            'description' => $description,
            'version' => $version,
            'replaces_evidence_id' => $replacesEvidenceId,
            'is_current_version' => true,
            'is_locked' => false,
            'uploaded_by_user_id' => $uploadedBy->id,
            'uploaded_at' => now()
        ]);
    }

    /**
     * Helper: Check attendance compliance
     */
    private function checkAttendanceCompliance(TrainingEnrollment $enrollment): array
    {
        // Get training schedule (assuming enrollment has training_schedule_id)
        if (empty($enrollment->training_schedule_id)) {
            return [
                'is_met' => false,
                'message' => 'No training schedule assigned to enrollment'
            ];
        }

        $trainingScheduleId = $enrollment->training_schedule_id;
        $teacherId = $enrollment->teacher_id;

        // Count total closed/locked sessions
        $totalSessions = AttendanceSession::where('training_schedule_id', $trainingScheduleId)
            ->whereIn('status', ['closed', 'locked'])
            ->count();

        // Count sessions attended (present status)
        $sessionsAttended = AttendanceRecord::whereHas('attendanceSession', function ($query) use ($trainingScheduleId) {
            $query->where('training_schedule_id', $trainingScheduleId);
        })
        ->where('teacher_id', $teacherId)
        ->where('status', 'present')
        ->count();

        // Calculate attendance percentage
        $attendancePercentage = $totalSessions > 0 ? round(($sessionsAttended / $totalSessions) * 100, 2) : 0;

        // Check against threshold (default 75% if none defined)
        $requiredPercentage = 75.00; // Default, can be made configurable

        $isMet = $attendancePercentage >= $requiredPercentage;

        return [
            'is_met' => $isMet,
            'attendance_percentage' => $attendancePercentage,
            'required_percentage' => $requiredPercentage,
            'total_sessions' => $totalSessions,
            'sessions_attended' => $sessionsAttended,
            'message' => $isMet 
                ? 'Attendance requirement met' 
                : "Attendance below required threshold ({$attendancePercentage}% vs {$requiredPercentage}% required)"
        ];
    }

    /**
     * Helper: Audit failed attempts
     */
    private function auditFailedAttempt(
        User $actingUser,
        string $action,
        ?Assessment $assessment,
        ?int $teacherId,
        string $reason
    ): void {
        $this->audit->logEntityOperation(
            $actingUser,
            $action . '_FAILED',
            'Assessment',
            $assessment?->id,
            null,
            [
                'teacher_id' => $teacherId,
                'reason' => $reason,
                'status' => 'DENIED'
            ]
        );

        Log::warning("Assessment operation denied: {$action}", [
            'actor' => $actingUser->id,
            'assessment' => $assessment?->id,
            'teacher' => $teacherId,
            'reason' => $reason
        ]);
    }
}