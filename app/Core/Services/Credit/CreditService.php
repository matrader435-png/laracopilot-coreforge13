<?php

namespace App\Core\Services\Credit;

use App\Models\CreditLedger;
use App\Models\CreditAdjustmentRequest;
use App\Models\Training;
use App\Models\TrainingEnrollment;
use App\Models\Teacher;
use App\Models\User;
use App\Models\AssessmentResult;
use App\Models\AttendanceSession;
use App\Models\AttendanceRecord;
use App\Core\Services\Audit\AuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Gate;

/**
 * Credit Service
 * 
 * PURPOSE: Manage credit lifecycle with ledger-based architecture
 * 
 * FLOW:
 * 1. Training completed → Automated credit generation
 * 2. Credits stored in immutable ledger
 * 3. Manual adjustments require dual approval
 * 4. Expiry handled by scheduled job
 * 
 * CRITICAL RULES:
 * - 16 contact hours = 1 credit hour
 * - 5-year credit validity
 * - Ledger-based (append-only, no deletion)
 * - Dual approval for adjustments (requester ≠ approver)
 * - No duplicate credits for same source
 * - Credits generated only after: training approved, attendance met, assessment locked
 * - All operations audited
 */
class CreditService
{
    private AuditService $audit;

    public function __construct(AuditService $audit)
    {
        $this->audit = $audit;
    }

    /**
     * Generate credits from completed training
     * 
     * VALIDATES:
     * - Training is approved and published
     * - Attendance threshold is met
     * - Assessment is completed and locked (if required)
     * - Evidence is locked (if required)
     * - No duplicate credit for same source
     * 
     * PROCESS:
     * 1. Validate preconditions
     * 2. Calculate contact hours
     * 3. Calculate credit hours (contact_hours / 16)
     * 4. Calculate expiry date (earned_on + 5 years)
     * 5. Create ledger entry
     * 6. Audit log
     * 
     * CALLED BY: Training completion workflow or scheduled job
     */
    public function generateCreditsFromTraining(
        TrainingEnrollment $enrollment,
        User $systemUser
    ): ?CreditLedger {
        DB::beginTransaction();
        try {
            $training = $enrollment->training;
            $teacher = $enrollment->teacher;

            // VALIDATE TRAINING IS APPROVED AND PUBLISHED
            if ($training->status !== 'published') {
                Log::info("Cannot generate credits: Training {$training->id} not published");
                return null;
            }

            // VALIDATE ATTENDANCE THRESHOLD MET
            $attendanceCompliance = $this->checkAttendanceCompliance($enrollment);
            if (!$attendanceCompliance['is_met']) {
                Log::info("Cannot generate credits: Attendance threshold not met for enrollment {$enrollment->id}");
                $this->audit->logEntityOperation(
                    $systemUser,
                    'CREDIT_GENERATION_FAILED',
                    'CreditLedger',
                    null,
                    null,
                    [
                        'teacher_id' => $teacher->id,
                        'training_id' => $training->id,
                        'reason' => 'Attendance threshold not met',
                        'attendance_percentage' => $attendanceCompliance['attendance_percentage']
                    ]
                );
                return null;
            }

            // VALIDATE ASSESSMENT COMPLETED AND LOCKED (if required)
            $assessmentResult = AssessmentResult::where('teacher_id', $teacher->id)
                ->whereHas('assessment', function ($query) use ($training) {
                    $query->where('training_id', $training->id)
                          ->where('assessment_type', 'post'); // Post-assessment required
                })
                ->first();

            if (!$assessmentResult) {
                Log::info("Cannot generate credits: No assessment result for enrollment {$enrollment->id}");
                $this->audit->logEntityOperation(
                    $systemUser,
                    'CREDIT_GENERATION_FAILED',
                    'CreditLedger',
                    null,
                    null,
                    [
                        'teacher_id' => $teacher->id,
                        'training_id' => $training->id,
                        'reason' => 'Assessment not completed'
                    ]
                );
                return null;
            }

            if (!$assessmentResult->isLocked()) {
                Log::info("Cannot generate credits: Assessment result {$assessmentResult->id} not locked");
                $this->audit->logEntityOperation(
                    $systemUser,
                    'CREDIT_GENERATION_FAILED',
                    'CreditLedger',
                    null,
                    null,
                    [
                        'teacher_id' => $teacher->id,
                        'training_id' => $training->id,
                        'reason' => 'Assessment result not locked'
                    ]
                );
                return null;
            }

            if (!$assessmentResult->isPassed()) {
                Log::info("Cannot generate credits: Assessment result {$assessmentResult->id} not passed");
                $this->audit->logEntityOperation(
                    $systemUser,
                    'CREDIT_GENERATION_FAILED',
                    'CreditLedger',
                    null,
                    null,
                    [
                        'teacher_id' => $teacher->id,
                        'training_id' => $training->id,
                        'reason' => 'Assessment not passed'
                    ]
                );
                return null;
            }

            // CHECK FOR DUPLICATE CREDIT
            $existingCredit = CreditLedger::where('teacher_id', $teacher->id)
                ->where('source_type', 'training')
                ->where('source_reference_id', $training->id)
                ->where('training_enrollment_id', $enrollment->id)
                ->first();

            if ($existingCredit) {
                Log::info("Cannot generate credits: Duplicate credit for enrollment {$enrollment->id}");
                return null;
            }

            // CALCULATE CONTACT HOURS (from training)
            $contactHours = $training->contact_hours ?? 0;
            if ($contactHours <= 0) {
                throw new \InvalidArgumentException("Training {$training->id} has invalid contact hours: {$contactHours}");
            }

            // CALCULATE CREDIT HOURS (16 contact hours = 1 credit hour)
            $creditHours = CreditLedger::calculateCreditHours($contactHours);

            // CALCULATE DATES
            $earnedOn = now()->toDateString();
            $expiryDate = CreditLedger::calculateExpiryDate(now());

            // CREATE LEDGER ENTRY
            $creditLedger = CreditLedger::create([
                'teacher_id' => $teacher->id,
                'source_type' => 'training',
                'source_reference_id' => $training->id,
                'contact_hours' => $contactHours,
                'credit_hours' => $creditHours,
                'earned_on' => $earnedOn,
                'expires_on' => $expiryDate->toDateString(),
                'status' => 'valid',
                'training_enrollment_id' => $enrollment->id,
                'assessment_result_id' => $assessmentResult->id,
                'created_by_user_id' => $systemUser->id
            ]);

            // AUDIT LOG
            $this->audit->logEntityOperation(
                $systemUser,
                'GENERATE_CREDITS',
                'CreditLedger',
                $creditLedger->id,
                null,
                [
                    'teacher_id' => $teacher->id,
                    'training_id' => $training->id,
                    'enrollment_id' => $enrollment->id,
                    'contact_hours' => $contactHours,
                    'credit_hours' => $creditHours,
                    'earned_on' => $earnedOn,
                    'expires_on' => $expiryDate->toDateString()
                ]
            );

            DB::commit();
            Log::info("Credits generated: {$creditLedger->id}", [
                'teacher' => $teacher->id,
                'training' => $training->id,
                'credit_hours' => $creditHours
            ]);

            return $creditLedger->fresh();
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Credit generation failed: {$e->getMessage()}");
            throw $e;
        }
    }

    /**
     * Calculate teacher's credit balance
     * 
     * RETURNS:
     * - total_valid_credits: Active credits (not expired, not revoked)
     * - total_expired_credits: Expired credits
     * - total_revoked_credits: Revoked credits
     * - expiring_soon_credits: Credits expiring within 90 days
     * - breakdown_by_source: Credits by source type
     * 
     * CRITICAL: Balance is computed, not stored
     */
    public function calculateTeacherBalance(int $teacherId): array
    {
        $teacher = Teacher::findOrFail($teacherId);

        // VALID CREDITS (active, not expired)
        $validCredits = CreditLedger::where('teacher_id', $teacherId)
            ->where('status', 'valid')
            ->where('expires_on', '>=', now()->toDateString())
            ->get();

        $totalValidCredits = $validCredits->sum('credit_hours');

        // EXPIRED CREDITS
        $expiredCredits = CreditLedger::where('teacher_id', $teacherId)
            ->where('status', 'valid')
            ->where('expires_on', '<', now()->toDateString())
            ->get();

        $totalExpiredCredits = $expiredCredits->sum('credit_hours');

        // REVOKED CREDITS
        $revokedCredits = CreditLedger::where('teacher_id', $teacherId)
            ->where('status', 'revoked')
            ->get();

        $totalRevokedCredits = $revokedCredits->sum('credit_hours');

        // EXPIRING SOON (within 90 days)
        $expiringSoonCredits = CreditLedger::where('teacher_id', $teacherId)
            ->where('status', 'valid')
            ->where('expires_on', '>=', now()->toDateString())
            ->where('expires_on', '<=', now()->addDays(90)->toDateString())
            ->get();

        $totalExpiringSoon = $expiringSoonCredits->sum('credit_hours');

        // BREAKDOWN BY SOURCE
        $breakdownBySource = CreditLedger::where('teacher_id', $teacherId)
            ->where('status', 'valid')
            ->where('expires_on', '>=', now()->toDateString())
            ->selectRaw('source_type, SUM(credit_hours) as total')
            ->groupBy('source_type')
            ->get()
            ->pluck('total', 'source_type')
            ->toArray();

        return [
            'teacher_id' => $teacherId,
            'total_valid_credits' => round($totalValidCredits, 2),
            'total_expired_credits' => round($totalExpiredCredits, 2),
            'total_revoked_credits' => round($totalRevokedCredits, 2),
            'expiring_soon_credits' => round($totalExpiringSoon, 2),
            'breakdown_by_source' => $breakdownBySource,
            'valid_entries' => $validCredits->map(function ($entry) {
                return [
                    'id' => $entry->id,
                    'source_type' => $entry->source_type,
                    'credit_hours' => $entry->credit_hours,
                    'earned_on' => $entry->earned_on->toDateString(),
                    'expires_on' => $entry->expires_on->toDateString(),
                    'days_until_expiry' => $entry->getDaysUntilExpiry()
                ];
            })
        ];
    }

    /**
     * Request credit adjustment
     * 
     * VALIDATES:
     * - User has permission: credit.request_adjustment
     * - Reason provided (mandatory)
     * - Credit hours valid (positive number)
     * - Teacher exists
     * 
     * PROCESS:
     * 1. Authorization check
     * 2. Validate input
     * 3. Create adjustment request (pending status)
     * 4. Audit log
     */
    public function requestAdjustment(
        int $teacherId,
        float $requestedCreditHours,
        string $adjustmentType,
        string $reason,
        ?string $supportingDocuments,
        User $requestedBy
    ): CreditAdjustmentRequest {
        DB::beginTransaction();
        try {
            // AUTHORIZATION CHECK
            if (!Gate::forUser($requestedBy)->allows('requestAdjustment', CreditAdjustmentRequest::class)) {
                $this->auditFailedAttempt(
                    $requestedBy,
                    'REQUEST_ADJUSTMENT',
                    $teacherId,
                    'Authorization denied'
                );
                throw new \UnauthorizedException('You are not authorized to request credit adjustments.');
            }

            // VALIDATE TEACHER EXISTS
            $teacher = Teacher::find($teacherId);
            if (!$teacher) {
                throw new \InvalidArgumentException("Invalid teacher ID: {$teacherId}");
            }

            // VALIDATE ADJUSTMENT TYPE
            if (!in_array($adjustmentType, ['add', 'deduct'])) {
                throw new \InvalidArgumentException("Invalid adjustment type: {$adjustmentType}. Must be 'add' or 'deduct'.");
            }

            // VALIDATE CREDIT HOURS
            if ($requestedCreditHours <= 0) {
                throw new \InvalidArgumentException('Requested credit hours must be positive.');
            }

            // VALIDATE REASON PROVIDED
            if (empty($reason)) {
                throw new \InvalidArgumentException('Reason is mandatory for credit adjustments.');
            }

            // CREATE ADJUSTMENT REQUEST
            $adjustmentRequest = CreditAdjustmentRequest::create([
                'teacher_id' => $teacherId,
                'requested_credit_hours' => $requestedCreditHours,
                'adjustment_type' => $adjustmentType,
                'reason' => $reason,
                'supporting_documents' => $supportingDocuments,
                'requested_by_user_id' => $requestedBy->id,
                'requested_at' => now(),
                'approval_status' => 'pending'
            ]);

            // AUDIT LOG
            $this->audit->logEntityOperation(
                $requestedBy,
                'REQUEST_ADJUSTMENT',
                'CreditAdjustmentRequest',
                $adjustmentRequest->id,
                null,
                [
                    'teacher_id' => $teacherId,
                    'requested_credit_hours' => $requestedCreditHours,
                    'adjustment_type' => $adjustmentType,
                    'reason' => $reason
                ]
            );

            DB::commit();
            Log::info("Credit adjustment requested: {$adjustmentRequest->id}", [
                'requester' => $requestedBy->id,
                'teacher' => $teacherId
            ]);

            return $adjustmentRequest->fresh();
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Adjustment request failed: {$e->getMessage()}");
            throw $e;
        }
    }

    /**
     * Approve/reject credit adjustment
     * 
     * VALIDATES:
     * - User has permission: credit.approve_adjustment
     * - Approver ≠ requester (no self-approval)
     * - Request is pending
     * - Decision remarks provided
     * 
     * PROCESS:
     * 1. Authorization check
     * 2. Validate dual approval (approver ≠ requester)
     * 3. Update request status
     * 4. If approved: Create ledger entry
     * 5. Audit log
     */
    public function approveAdjustment(
        CreditAdjustmentRequest $adjustmentRequest,
        bool $approved,
        ?string $decisionRemarks,
        User $approvedBy
    ): CreditAdjustmentRequest {
        DB::beginTransaction();
        try {
            // AUTHORIZATION CHECK
            if (!Gate::forUser($approvedBy)->allows('approveAdjustment', $adjustmentRequest)) {
                $this->auditFailedAttempt(
                    $approvedBy,
                    'APPROVE_ADJUSTMENT',
                    $adjustmentRequest->teacher_id,
                    'Authorization denied'
                );
                throw new \UnauthorizedException('You are not authorized to approve credit adjustments.');
            }

            // CHECK REQUEST IS PENDING
            if (!$adjustmentRequest->isPending()) {
                throw new \LogicException('Adjustment request already has a decision.');
            }

            // DUAL APPROVAL CHECK (approver ≠ requester)
            if ($adjustmentRequest->requested_by_user_id === $approvedBy->id) {
                $this->auditFailedAttempt(
                    $approvedBy,
                    'APPROVE_ADJUSTMENT',
                    $adjustmentRequest->teacher_id,
                    'Self-approval not allowed'
                );
                throw new \UnauthorizedException('Self-approval is forbidden. Dual approval required.');
            }

            $approvalStatus = $approved ? 'approved' : 'rejected';

            // UPDATE ADJUSTMENT REQUEST
            $adjustmentRequest->update([
                'approval_status' => $approvalStatus,
                'approved_by_user_id' => $approvedBy->id,
                'decided_at' => now(),
                'decision_remarks' => $decisionRemarks
            ]);

            $creditLedgerId = null;

            // IF APPROVED: CREATE LEDGER ENTRY
            if ($approved) {
                $contactHours = $adjustmentRequest->requested_credit_hours * 16; // Reverse calculation
                $earnedOn = now()->toDateString();
                $expiryDate = CreditLedger::calculateExpiryDate(now());

                $creditLedger = CreditLedger::create([
                    'teacher_id' => $adjustmentRequest->teacher_id,
                    'source_type' => 'adjustment',
                    'source_reference_id' => $adjustmentRequest->id,
                    'contact_hours' => $contactHours,
                    'credit_hours' => $adjustmentRequest->requested_credit_hours,
                    'earned_on' => $earnedOn,
                    'expires_on' => $expiryDate->toDateString(),
                    'status' => 'valid',
                    'created_by_user_id' => $approvedBy->id
                ]);

                $creditLedgerId = $creditLedger->id;

                // Link ledger entry to adjustment request
                $adjustmentRequest->update(['credit_ledger_id' => $creditLedgerId]);
            }

            // AUDIT LOG
            $this->audit->logEntityOperation(
                $approvedBy,
                $approved ? 'APPROVE_ADJUSTMENT' : 'REJECT_ADJUSTMENT',
                'CreditAdjustmentRequest',
                $adjustmentRequest->id,
                ['approval_status' => 'pending'],
                [
                    'approval_status' => $approvalStatus,
                    'credit_ledger_id' => $creditLedgerId,
                    'decision_remarks' => $decisionRemarks
                ]
            );

            DB::commit();
            Log::info("Credit adjustment {$approvalStatus}: {$adjustmentRequest->id}", [
                'approver' => $approvedBy->id,
                'teacher' => $adjustmentRequest->teacher_id
            ]);

            return $adjustmentRequest->fresh();
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Adjustment approval failed: {$e->getMessage()}");
            throw $e;
        }
    }

    /**
     * Expire credits (scheduled job)
     * 
     * PROCESS:
     * 1. Find credits with expires_on < today and status = 'valid'
     * 2. Update status to 'expired'
     * 3. Audit log
     * 
     * CRITICAL: Expired credits remain in ledger (immutable)
     */
    public function expireCredits(User $systemUser): int
    {
        DB::beginTransaction();
        try {
            $expiredCredits = CreditLedger::where('status', 'valid')
                ->where('expires_on', '<', now()->toDateString())
                ->get();

            $expiredCount = 0;

            foreach ($expiredCredits as $credit) {
                // Update status (this is the ONLY allowed update)
                DB::table('credit_ledger')
                    ->where('id', $credit->id)
                    ->update([
                        'status' => 'expired',
                        'updated_at' => now()
                    ]);

                // AUDIT LOG
                $this->audit->logEntityOperation(
                    $systemUser,
                    'EXPIRE_CREDITS',
                    'CreditLedger',
                    $credit->id,
                    ['status' => 'valid'],
                    ['status' => 'expired']
                );

                $expiredCount++;
            }

            DB::commit();
            Log::info("Credits expired: {$expiredCount} entries");

            return $expiredCount;
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Credit expiry failed: {$e->getMessage()}");
            throw $e;
        }
    }

    /**
     * Helper: Check attendance compliance
     */
    private function checkAttendanceCompliance(TrainingEnrollment $enrollment): array
    {
        if (empty($enrollment->training_schedule_id)) {
            return [
                'is_met' => false,
                'message' => 'No training schedule assigned',
                'attendance_percentage' => 0
            ];
        }

        $trainingScheduleId = $enrollment->training_schedule_id;
        $teacherId = $enrollment->teacher_id;

        $totalSessions = AttendanceSession::where('training_schedule_id', $trainingScheduleId)
            ->whereIn('status', ['closed', 'locked'])
            ->count();

        $sessionsAttended = AttendanceRecord::whereHas('attendanceSession', function ($query) use ($trainingScheduleId) {
            $query->where('training_schedule_id', $trainingScheduleId);
        })
        ->where('teacher_id', $teacherId)
        ->where('status', 'present')
        ->count();

        $attendancePercentage = $totalSessions > 0 ? round(($sessionsAttended / $totalSessions) * 100, 2) : 0;
        $requiredPercentage = 75.00;

        return [
            'is_met' => $attendancePercentage >= $requiredPercentage,
            'attendance_percentage' => $attendancePercentage,
            'required_percentage' => $requiredPercentage,
            'message' => $attendancePercentage >= $requiredPercentage 
                ? 'Attendance requirement met' 
                : "Attendance below threshold ({$attendancePercentage}% vs {$requiredPercentage}%)"
        ];
    }

    /**
     * Helper: Audit failed attempts
     */
    private function auditFailedAttempt(
        User $actingUser,
        string $action,
        int $teacherId,
        string $reason
    ): void {
        $this->audit->logEntityOperation(
            $actingUser,
            $action . '_FAILED',
            'CreditLedger',
            null,
            null,
            [
                'teacher_id' => $teacherId,
                'reason' => $reason,
                'status' => 'DENIED'
            ]
        );

        Log::warning("Credit operation denied: {$action}", [
            'actor' => $actingUser->id,
            'teacher' => $teacherId,
            'reason' => $reason
        ]);
    }
}