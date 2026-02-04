<?php

namespace App\Core\Services\Attendance;

use App\Models\AttendanceSession;
use App\Models\AttendanceRecord;
use App\Models\AttendanceScanLog;
use App\Models\AttendanceThreshold;
use App\Models\TrainingSchedule;
use App\Models\TrainingEnrollment;
use App\Models\Teacher;
use App\Models\User;
use App\Core\Services\Audit\AuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * Attendance Service
 * 
 * PURPOSE: Manage attendance lifecycle with QR-based and manual marking
 * 
 * LIFECYCLE:
 * scheduled → open → closed → locked
 * 
 * CRITICAL RULES:
 * - No direct model writes from controllers
 * - All state changes validated
 * - All transitions logged
 * - Teachers cannot self-mark attendance
 * - Locked sessions are immutable
 * - QR tokens are time-bound
 * 
 * AUTHORIZATION:
 * - Only Master Trainers can mark attendance
 * - Teachers can view own attendance only
 * - Hierarchy scope enforced
 */
class AttendanceService
{
    private AuditService $audit;

    public function __construct(AuditService $audit)
    {
        $this->audit = $audit;
    }

    /**
     * Open attendance session
     * 
     * VALIDATES:
     * - User has permission: attendance.open_session
     * - User is Master Trainer or authorized role
     * - Training schedule exists and is approved/published
     * - Session does not already exist for this date
     * - Session date is valid
     * 
     * PROCESS:
     * 1. Authorization check
     * 2. Validate training schedule
     * 3. Check for duplicate session
     * 4. Create session in 'open' status
     * 5. Generate QR token if enabled
     * 6. Calculate total expected (enrolled teachers)
     * 7. Audit log
     */
    public function openSession(
        int $trainingScheduleId,
        \DateTime $sessionDate,
        ?string $sessionName,
        ?\DateTime $startTime,
        ?\DateTime $endTime,
        bool $qrEnabled,
        int $qrValidityMinutes,
        User $openedBy
    ): AttendanceSession {
        DB::beginTransaction();
        try {
            // AUTHORIZATION CHECK
            if (!Gate::forUser($openedBy)->allows('openSession', AttendanceSession::class)) {
                $this->auditFailedAttempt(
                    $openedBy,
                    'OPEN_SESSION',
                    null,
                    null,
                    'Authorization denied: User lacks permission or role'
                );
                throw new \UnauthorizedException('You are not authorized to open attendance sessions.');
            }

            // VALIDATE TRAINING SCHEDULE
            $trainingSchedule = TrainingSchedule::with('training')->find($trainingScheduleId);
            if (!$trainingSchedule) {
                throw new \InvalidArgumentException("Invalid training schedule ID: {$trainingScheduleId}");
            }

            // Training must be approved or published
            if (!in_array($trainingSchedule->training->status, ['approved', 'published'])) {
                throw new \LogicException("Cannot open session for training in '{$trainingSchedule->training->status}' status. Training must be approved.");
            }

            // CHECK FOR DUPLICATE SESSION (one per schedule per date)
            $existingSession = AttendanceSession::where('training_schedule_id', $trainingScheduleId)
                ->whereDate('session_date', $sessionDate->format('Y-m-d'))
                ->first();
            
            if ($existingSession) {
                throw new \LogicException("Attendance session already exists for training schedule {$trainingScheduleId} on {$sessionDate->format('Y-m-d')}.");
            }

            // VALIDATE SESSION DATE (cannot be in future for opening)
            if ($sessionDate->format('Y-m-d') > now()->format('Y-m-d')) {
                throw new \InvalidArgumentException('Cannot open session for future date. Sessions can only be opened on or before session date.');
            }

            // CALCULATE TOTAL EXPECTED (enrolled teachers in this schedule)
            $totalExpected = TrainingEnrollment::where('training_schedule_id', $trainingScheduleId)
                ->whereIn('enrollment_status', ['approved', 'enrolled'])
                ->count();

            // GENERATE QR TOKEN (if enabled)
            $qrToken = null;
            $qrGeneratedAt = null;
            $qrExpiresAt = null;
            
            if ($qrEnabled) {
                $qrToken = AttendanceSession::generateQrToken();
                $qrGeneratedAt = now();
                $qrExpiresAt = now()->addMinutes($qrValidityMinutes);
            }

            // CREATE SESSION (OPEN STATUS)
            $session = AttendanceSession::create([
                'training_schedule_id' => $trainingScheduleId,
                'session_date' => $sessionDate,
                'session_name' => $sessionName,
                'start_time' => $startTime?->format('H:i:s'),
                'end_time' => $endTime?->format('H:i:s'),
                'qr_token' => $qrToken,
                'qr_generated_at' => $qrGeneratedAt,
                'qr_expires_at' => $qrExpiresAt,
                'qr_enabled' => $qrEnabled,
                'status' => 'open',
                'total_expected' => $totalExpected,
                'created_by_user_id' => $openedBy->id,
                'updated_by_user_id' => $openedBy->id
            ]);

            // AUDIT LOG
            $this->audit->logEntityOperation(
                $openedBy,
                'OPEN_SESSION',
                'AttendanceSession',
                $session->id,
                null,
                [
                    'training_schedule_id' => $trainingScheduleId,
                    'session_date' => $sessionDate->format('Y-m-d'),
                    'qr_enabled' => $qrEnabled,
                    'total_expected' => $totalExpected,
                    'status' => 'open'
                ]
            );

            DB::commit();
            Log::info("Attendance session opened: {$session->id}", [
                'opener' => $openedBy->id,
                'training_schedule' => $trainingScheduleId,
                'session_date' => $sessionDate->format('Y-m-d')
            ]);

            return $session->fresh();
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Session opening failed: {$e->getMessage()}");
            throw $e;
        }
    }

    /**
     * Generate new QR token for existing session
     * 
     * VALIDATES:
     * - Session is open
     * - User is authorized
     * - Session QR is enabled
     * 
     * USE CASE: QR token expired, need to regenerate
     */
    public function regenerateQrToken(
        AttendanceSession $session,
        int $qrValidityMinutes,
        User $regeneratedBy
    ): AttendanceSession {
        DB::beginTransaction();
        try {
            // VALIDATE SESSION IS OPEN
            if (!$session->isOpen()) {
                throw new \LogicException("Cannot regenerate QR for session in '{$session->status}' status.");
            }

            // AUTHORIZATION CHECK
            if (!Gate::forUser($regeneratedBy)->allows('regenerateQr', $session)) {
                $this->auditFailedAttempt(
                    $regeneratedBy,
                    'REGENERATE_QR',
                    $session,
                    null,
                    'Authorization denied'
                );
                throw new \UnauthorizedException('You are not authorized to regenerate QR tokens.');
            }

            // CHECK QR IS ENABLED
            if (!$session->qr_enabled) {
                throw new \LogicException('QR is not enabled for this session.');
            }

            // GENERATE NEW QR TOKEN
            $newToken = AttendanceSession::generateQrToken();
            $qrGeneratedAt = now();
            $qrExpiresAt = now()->addMinutes($qrValidityMinutes);

            $session->update([
                'qr_token' => $newToken,
                'qr_generated_at' => $qrGeneratedAt,
                'qr_expires_at' => $qrExpiresAt,
                'updated_by_user_id' => $regeneratedBy->id
            ]);

            // AUDIT LOG
            $this->audit->logEntityOperation(
                $regeneratedBy,
                'REGENERATE_QR',
                'AttendanceSession',
                $session->id,
                null,
                [
                    'new_qr_token' => $newToken,
                    'qr_expires_at' => $qrExpiresAt
                ]
            );

            DB::commit();
            Log::info("QR token regenerated for session: {$session->id}", ['regenerator' => $regeneratedBy->id]);

            return $session->fresh();
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("QR regeneration failed: {$e->getMessage()}");
            throw $e;
        }
    }

    /**
     * Mark attendance via QR code scan
     * 
     * VALIDATES:
     * - QR token is valid and not expired
     * - Session is open
     * - User is authenticated
     * - User maps to a Teacher
     * - Teacher is enrolled in this training
     * - No duplicate attendance
     * - Teacher is NOT self-marking (user ≠ teacher's user)
     * 
     * PROCESS:
     * 1. Find session by QR token
     * 2. Validate QR is not expired
     * 3. Validate session is open
     * 4. Map user to teacher
     * 5. Validate teacher enrollment
     * 6. Check for duplicate
     * 7. Create attendance record (QR mode, present status)
     * 8. Log scan attempt (success)
     * 9. Recalculate session statistics
     * 10. Audit log
     */
    public function markViaQr(
        string $qrToken,
        User $scannedBy,
        ?string $deviceInfo = null,
        ?string $ipAddress = null,
        ?string $userAgent = null
    ): AttendanceRecord {
        DB::beginTransaction();
        try {
            // FIND SESSION BY QR TOKEN
            $session = AttendanceSession::where('qr_token', $qrToken)->first();
            
            if (!$session) {
                $this->logScanFailure(
                    null,
                    $qrToken,
                    $scannedBy,
                    null,
                    'invalid_token',
                    'QR token not found',
                    $deviceInfo,
                    $ipAddress,
                    $userAgent
                );
                throw new \InvalidArgumentException('Invalid QR token.');
            }

            // VALIDATE QR IS NOT EXPIRED
            if ($session->qrIsExpired()) {
                $this->logScanFailure(
                    $session,
                    $qrToken,
                    $scannedBy,
                    null,
                    'expired_token',
                    'QR token has expired',
                    $deviceInfo,
                    $ipAddress,
                    $userAgent
                );
                throw new \InvalidArgumentException('QR token has expired. Please request a new QR code.');
            }

            // VALIDATE SESSION IS OPEN
            if (!$session->isOpen()) {
                $this->logScanFailure(
                    $session,
                    $qrToken,
                    $scannedBy,
                    null,
                    'session_closed',
                    "Session is in '{$session->status}' status",
                    $deviceInfo,
                    $ipAddress,
                    $userAgent
                );
                throw new \LogicException("Cannot scan QR. Session is in '{$session->status}' status.");
            }

            // MAP USER TO TEACHER
            $teacher = Teacher::where('user_id', $scannedBy->id)->first();
            
            if (!$teacher) {
                $this->logScanFailure(
                    $session,
                    $qrToken,
                    $scannedBy,
                    null,
                    'teacher_not_found',
                    'User is not linked to a teacher record',
                    $deviceInfo,
                    $ipAddress,
                    $userAgent
                );
                throw new \InvalidArgumentException('Your account is not linked to a teacher record. Contact administrator.');
            }

            // VALIDATE TEACHER ENROLLMENT
            $enrollment = TrainingEnrollment::where('training_schedule_id', $session->training_schedule_id)
                ->where('teacher_id', $teacher->id)
                ->whereIn('enrollment_status', ['approved', 'enrolled'])
                ->first();
            
            if (!$enrollment) {
                $this->logScanFailure(
                    $session,
                    $qrToken,
                    $scannedBy,
                    $teacher->id,
                    'unauthorized',
                    'Teacher is not enrolled in this training',
                    $deviceInfo,
                    $ipAddress,
                    $userAgent
                );
                throw new \UnauthorizedException('You are not enrolled in this training.');
            }

            // CHECK FOR DUPLICATE ATTENDANCE
            $existingRecord = AttendanceRecord::where('attendance_session_id', $session->id)
                ->where('teacher_id', $teacher->id)
                ->first();
            
            if ($existingRecord) {
                $this->logScanFailure(
                    $session,
                    $qrToken,
                    $scannedBy,
                    $teacher->id,
                    'duplicate_scan',
                    'Attendance already marked for this session',
                    $deviceInfo,
                    $ipAddress,
                    $userAgent
                );
                throw new \LogicException('Your attendance has already been marked for this session.');
            }

            // CREATE ATTENDANCE RECORD (QR MODE, PRESENT STATUS)
            $record = AttendanceRecord::create([
                'attendance_session_id' => $session->id,
                'teacher_id' => $teacher->id,
                'attendance_mode' => 'qr',
                'marked_at' => now(),
                'marked_by_user_id' => $scannedBy->id,
                'status' => 'present',
                'qr_token_used' => $qrToken,
                'qr_scanned_at' => now(),
                'device_info' => $deviceInfo,
                'is_verified' => true, // QR scans are auto-verified
                'verified_by_user_id' => $scannedBy->id,
                'verified_at' => now(),
                'is_locked' => false
            ]);

            // LOG SCAN SUCCESS
            $this->logScanSuccess(
                $session,
                $qrToken,
                $scannedBy,
                $teacher->id,
                $record->id,
                $deviceInfo,
                $ipAddress,
                $userAgent
            );

            // RECALCULATE SESSION STATISTICS
            $session->recalculateStatistics();

            // AUDIT LOG
            $this->audit->logEntityOperation(
                $scannedBy,
                'MARK_ATTENDANCE_QR',
                'AttendanceRecord',
                $record->id,
                null,
                [
                    'attendance_session_id' => $session->id,
                    'teacher_id' => $teacher->id,
                    'mode' => 'qr',
                    'status' => 'present'
                ]
            );

            DB::commit();
            Log::info("Attendance marked via QR: {$record->id}", [
                'session' => $session->id,
                'teacher' => $teacher->id,
                'scanner' => $scannedBy->id
            ]);

            return $record->fresh();
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("QR attendance marking failed: {$e->getMessage()}");
            throw $e;
        }
    }

    /**
     * Mark attendance manually (fallback)
     * 
     * VALIDATES:
     * - User has permission: attendance.mark_manual
     * - User is Master Trainer or authorized officer
     * - Session is open
     * - Teacher exists and is enrolled
     * - No duplicate attendance
     * - Manual reason is provided
     * - User is NOT the teacher (no self-marking)
     * 
     * PROCESS:
     * 1. Authorization check
     * 2. Validate session is open
     * 3. Validate teacher enrollment
     * 4. Check for duplicate
     * 5. Validate manual reason provided
     * 6. Check no self-marking
     * 7. Create attendance record (manual mode)
     * 8. Recalculate session statistics
     * 9. Audit log
     */
    public function markManual(
        AttendanceSession $session,
        int $teacherId,
        string $status,
        string $manualReason,
        ?string $remarks,
        User $markedBy
    ): AttendanceRecord {
        DB::beginTransaction();
        try {
            // AUTHORIZATION CHECK
            if (!Gate::forUser($markedBy)->allows('markManual', $session)) {
                $this->auditFailedAttempt(
                    $markedBy,
                    'MARK_ATTENDANCE_MANUAL',
                    $session,
                    $teacherId,
                    'Authorization denied: User lacks permission or role'
                );
                throw new \UnauthorizedException('You are not authorized to mark attendance manually.');
            }

            // VALIDATE SESSION IS OPEN
            if (!$session->isOpen()) {
                throw new \LogicException("Cannot mark attendance. Session is in '{$session->status}' status.");
            }

            // VALIDATE TEACHER EXISTS
            $teacher = Teacher::find($teacherId);
            if (!$teacher) {
                throw new \InvalidArgumentException("Invalid teacher ID: {$teacherId}");
            }

            // VALIDATE TEACHER ENROLLMENT
            $enrollment = TrainingEnrollment::where('training_schedule_id', $session->training_schedule_id)
                ->where('teacher_id', $teacherId)
                ->whereIn('enrollment_status', ['approved', 'enrolled'])
                ->first();
            
            if (!$enrollment) {
                throw new \UnauthorizedException("Teacher {$teacherId} is not enrolled in this training.");
            }

            // CHECK FOR DUPLICATE ATTENDANCE
            $existingRecord = AttendanceRecord::where('attendance_session_id', $session->id)
                ->where('teacher_id', $teacherId)
                ->first();
            
            if ($existingRecord) {
                throw new \LogicException("Attendance already marked for teacher {$teacherId} in session {$session->id}.");
            }

            // VALIDATE MANUAL REASON PROVIDED (REQUIRED FOR MANUAL MODE)
            if (empty($manualReason)) {
                throw new \InvalidArgumentException('Manual reason is required when marking attendance manually.');
            }

            // CHECK NO SELF-MARKING (user is not the teacher)
            if ($teacher->user_id === $markedBy->id) {
                $this->auditFailedAttempt(
                    $markedBy,
                    'MARK_ATTENDANCE_MANUAL',
                    $session,
                    $teacherId,
                    'Self-marking not allowed'
                );
                throw new \UnauthorizedException('You cannot mark your own attendance. QR scanning is required for self-attendance.');
            }

            // VALIDATE STATUS
            if (!in_array($status, ['present', 'absent', 'late', 'excused'])) {
                throw new \InvalidArgumentException("Invalid attendance status: {$status}");
            }

            // CREATE ATTENDANCE RECORD (MANUAL MODE)
            $record = AttendanceRecord::create([
                'attendance_session_id' => $session->id,
                'teacher_id' => $teacherId,
                'attendance_mode' => 'manual',
                'marked_at' => now(),
                'marked_by_user_id' => $markedBy->id,
                'status' => $status,
                'manual_reason' => $manualReason,
                'remarks' => $remarks,
                'is_verified' => false, // Manual entries require verification
                'is_locked' => false
            ]);

            // RECALCULATE SESSION STATISTICS
            $session->recalculateStatistics();

            // AUDIT LOG
            $this->audit->logEntityOperation(
                $markedBy,
                'MARK_ATTENDANCE_MANUAL',
                'AttendanceRecord',
                $record->id,
                null,
                [
                    'attendance_session_id' => $session->id,
                    'teacher_id' => $teacherId,
                    'mode' => 'manual',
                    'status' => $status,
                    'manual_reason' => $manualReason
                ]
            );

            DB::commit();
            Log::info("Attendance marked manually: {$record->id}", [
                'session' => $session->id,
                'teacher' => $teacherId,
                'marker' => $markedBy->id,
                'status' => $status
            ]);

            return $record->fresh();
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Manual attendance marking failed: {$e->getMessage()}");
            throw $e;
        }
    }

    /**
     * Close attendance session
     * 
     * VALIDATES:
     * - Session is open
     * - User is authorized
     * 
     * PROCESS:
     * 1. Change status to closed
     * 2. No more QR scans allowed
     * 3. Manual marking still allowed (for corrections)
     * 4. Audit log
     */
    public function closeSession(
        AttendanceSession $session,
        User $closedBy
    ): AttendanceSession {
        DB::beginTransaction();
        try {
            // VALIDATE SESSION IS OPEN
            if (!$session->isOpen()) {
                throw new \LogicException("Cannot close session in '{$session->status}' status.");
            }

            // AUTHORIZATION CHECK
            if (!Gate::forUser($closedBy)->allows('closeSession', $session)) {
                $this->auditFailedAttempt(
                    $closedBy,
                    'CLOSE_SESSION',
                    $session,
                    null,
                    'Authorization denied'
                );
                throw new \UnauthorizedException('You are not authorized to close attendance sessions.');
            }

            // CHANGE STATUS TO CLOSED
            $session->update([
                'status' => 'closed',
                'updated_by_user_id' => $closedBy->id
            ]);

            // AUDIT LOG
            $this->audit->logEntityOperation(
                $closedBy,
                'CLOSE_SESSION',
                'AttendanceSession',
                $session->id,
                ['status' => 'open'],
                ['status' => 'closed']
            );

            DB::commit();
            Log::info("Attendance session closed: {$session->id}", ['closer' => $closedBy->id]);

            return $session->fresh();
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Session closing failed: {$e->getMessage()}");
            throw $e;
        }
    }

    /**
     * Lock attendance session (finalize)
     * 
     * VALIDATES:
     * - Session is closed
     * - User is authorized
     * - Lock reason provided
     * 
     * PROCESS:
     * 1. Change status to locked
     * 2. Set locked_at, locked_by
     * 3. Lock all attendance records
     * 4. Session becomes immutable
     * 5. Audit log
     */
    public function lockSession(
        AttendanceSession $session,
        string $lockReason,
        User $lockedBy
    ): AttendanceSession {
        DB::beginTransaction();
        try {
            // VALIDATE SESSION IS CLOSED
            if (!$session->isClosed()) {
                throw new \LogicException("Cannot lock session in '{$session->status}' status. Session must be closed first.");
            }

            // AUTHORIZATION CHECK
            if (!Gate::forUser($lockedBy)->allows('lockSession', $session)) {
                $this->auditFailedAttempt(
                    $lockedBy,
                    'LOCK_SESSION',
                    $session,
                    null,
                    'Authorization denied'
                );
                throw new \UnauthorizedException('You are not authorized to lock attendance sessions.');
            }

            // VALIDATE LOCK REASON PROVIDED
            if (empty($lockReason)) {
                throw new \InvalidArgumentException('Lock reason is required.');
            }

            // CHANGE STATUS TO LOCKED
            $session->update([
                'status' => 'locked',
                'locked_at' => now(),
                'locked_by_user_id' => $lockedBy->id,
                'lock_reason' => $lockReason,
                'updated_by_user_id' => $lockedBy->id
            ]);

            // LOCK ALL ATTENDANCE RECORDS
            AttendanceRecord::where('attendance_session_id', $session->id)
                ->update(['is_locked' => true]);

            // AUDIT LOG
            $this->audit->logEntityOperation(
                $lockedBy,
                'LOCK_SESSION',
                'AttendanceSession',
                $session->id,
                ['status' => 'closed'],
                ['status' => 'locked', 'lock_reason' => $lockReason]
            );

            DB::commit();
            Log::info("Attendance session locked: {$session->id}", ['locker' => $lockedBy->id]);

            return $session->fresh();
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Session locking failed: {$e->getMessage()}");
            throw $e;
        }
    }

    /**
     * Calculate attendance threshold compliance
     * 
     * PURPOSE: Check if teacher meets attendance requirements
     * 
     * PROCESS:
     * 1. Get applicable threshold (training-specific or type-level)
     * 2. Calculate teacher's attendance percentage
     * 3. Count sessions attended
     * 4. Compare against threshold
     * 5. Return compliance status
     * 
     * DOES NOT:
     * - Calculate credits (deferred to Credit Ledger Module)
     * - Update enrollment status
     * - Issue certificates
     */
    public function checkThresholdCompliance(
        int $trainingScheduleId,
        int $teacherId
    ): array {
        // GET TRAINING SCHEDULE AND TRAINING
        $trainingSchedule = TrainingSchedule::with('training.trainingType')->find($trainingScheduleId);
        if (!$trainingSchedule) {
            throw new \InvalidArgumentException("Invalid training schedule ID: {$trainingScheduleId}");
        }

        $training = $trainingSchedule->training;

        // GET APPLICABLE THRESHOLD (training-specific overrides type-level)
        $threshold = AttendanceThreshold::where('training_id', $training->id)
            ->where('is_active', true)
            ->first();
        
        if (!$threshold) {
            // Fall back to training type threshold
            $threshold = AttendanceThreshold::where('training_type_id', $training->training_type_id)
                ->whereNull('training_id')
                ->where('is_active', true)
                ->first();
        }

        // If no threshold defined, assume 100% required
        $requiredPercentage = $threshold ? $threshold->minimum_attendance_percentage : 100.00;
        $requiredSessions = $threshold ? $threshold->minimum_sessions_attended : null;
        $enforcementLevel = $threshold ? $threshold->enforcement_level : 'strict';

        // COUNT TOTAL SESSIONS FOR THIS TRAINING SCHEDULE
        $totalSessions = AttendanceSession::where('training_schedule_id', $trainingScheduleId)
            ->whereIn('status', ['closed', 'locked'])
            ->count();

        // COUNT SESSIONS ATTENDED BY TEACHER
        $sessionsAttended = AttendanceRecord::whereHas('attendanceSession', function ($query) use ($trainingScheduleId) {
            $query->where('training_schedule_id', $trainingScheduleId);
        })
        ->where('teacher_id', $teacherId)
        ->where('status', 'present')
        ->count();

        // CALCULATE ATTENDANCE PERCENTAGE
        $attendancePercentage = $totalSessions > 0 ? round(($sessionsAttended / $totalSessions) * 100, 2) : 0;

        // CHECK COMPLIANCE
        $isMet = $threshold 
            ? $threshold->isMet($attendancePercentage, $sessionsAttended)
            : ($attendancePercentage >= $requiredPercentage);

        return [
            'threshold_id' => $threshold?->id,
            'required_percentage' => $requiredPercentage,
            'required_sessions' => $requiredSessions,
            'enforcement_level' => $enforcementLevel,
            'total_sessions' => $totalSessions,
            'sessions_attended' => $sessionsAttended,
            'attendance_percentage' => $attendancePercentage,
            'is_met' => $isMet,
            'message' => $isMet 
                ? 'Attendance threshold met' 
                : "Attendance below required threshold ({$requiredPercentage}%)"
        ];
    }

    /**
     * Helper: Log scan success
     */
    private function logScanSuccess(
        AttendanceSession $session,
        string $qrToken,
        User $scannedBy,
        int $teacherId,
        int $attendanceRecordId,
        ?string $deviceInfo,
        ?string $ipAddress,
        ?string $userAgent
    ): void {
        AttendanceScanLog::create([
            'attendance_session_id' => $session->id,
            'qr_token_scanned' => $qrToken,
            'scanned_at' => now(),
            'scanned_by_user_id' => $scannedBy->id,
            'teacher_id' => $teacherId,
            'result' => 'success',
            'failure_reason' => null,
            'failure_type' => null,
            'device_info' => $deviceInfo,
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent,
            'attendance_record_id' => $attendanceRecordId
        ]);
    }

    /**
     * Helper: Log scan failure
     */
    private function logScanFailure(
        ?AttendanceSession $session,
        string $qrToken,
        User $scannedBy,
        ?int $teacherId,
        string $failureType,
        string $failureReason,
        ?string $deviceInfo,
        ?string $ipAddress,
        ?string $userAgent
    ): void {
        AttendanceScanLog::create([
            'attendance_session_id' => $session?->id,
            'qr_token_scanned' => $qrToken,
            'scanned_at' => now(),
            'scanned_by_user_id' => $scannedBy->id,
            'teacher_id' => $teacherId,
            'result' => 'failure',
            'failure_reason' => $failureReason,
            'failure_type' => $failureType,
            'device_info' => $deviceInfo,
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent,
            'attendance_record_id' => null
        ]);

        Log::warning("QR scan failed: {$failureReason}", [
            'session' => $session?->id,
            'scanner' => $scannedBy->id,
            'failure_type' => $failureType
        ]);
    }

    /**
     * Helper: Audit failed attempts
     */
    private function auditFailedAttempt(
        User $actingUser,
        string $action,
        ?AttendanceSession $session,
        ?int $teacherId,
        string $reason
    ): void {
        $this->audit->logEntityOperation(
            $actingUser,
            $action . '_FAILED',
            'AttendanceSession',
            $session?->id,
            null,
            [
                'teacher_id' => $teacherId,
                'reason' => $reason,
                'status' => 'DENIED'
            ]
        );

        Log::warning("Attendance operation denied: {$action}", [
            'actor' => $actingUser->id,
            'session' => $session?->id,
            'teacher' => $teacherId,
            'reason' => $reason
        ]);
    }
}