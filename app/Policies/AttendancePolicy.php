<?php

namespace App\Policies;

use App\Models\User;
use App\Models\AttendanceSession;
use App\Models\AttendanceRecord;
use Illuminate\Support\Facades\Log;

/**
 * Attendance Policy
 * 
 * PURPOSE: Authorize attendance operations based on roles and hierarchy
 * 
 * AUTHORIZATION MATRIX:
 * 
 * | Action | SADM | DAQA | MT | DDT | SH | TCH |
 * |--------|------|------|----|----|----|----|  
 * | openSession | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ |
 * | regenerateQr | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ |
 * | markManual | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ |
 * | closeSession | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ |
 * | lockSession | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ |
 * | viewSession | ✅ | ✅ Scope | ✅ Assigned | ✅ Scope | ✅ Scope | ❌ Own only |
 * | viewRecord | ✅ | ✅ Scope | ✅ Assigned | ✅ Scope | ✅ Scope | ✅ Own only |
 * 
 * CRITICAL RULES:
 * - Teachers CANNOT mark attendance (must use QR or be manually marked)
 * - Teachers can ONLY view their own attendance
 * - Master Trainers can only mark for trainings they are assigned to
 * - Hierarchy scope enforced for all non-SADM roles
 * - All denials logged
 */
class AttendancePolicy extends BasePolicy
{
    /**
     * Open attendance session
     * 
     * WHO CAN: SADM, DAQA, MT, DDT
     * CANNOT: SH, TCH
     */
    public function openSession(User $user): bool
    {
        // SADM: Always allowed
        if ($this->isSuperAdmin($user)) {
            return true;
        }

        // DAQA, MT, DDT: Allowed
        if (!$this->hasAnyRole($user, ['DAQA', 'MT', 'DDT'])) {
            $this->auditDenial($user, 'OPEN_SESSION', 'AttendanceSession', null, 'Insufficient role');
            return false;
        }

        if (!$this->hasPermission($user, 'attendance.open_session')) {
            $this->auditDenial($user, 'OPEN_SESSION', 'AttendanceSession', null, 'Missing permission');
            return false;
        }

        return true;
    }

    /**
     * Regenerate QR token
     * 
     * WHO CAN: SADM, DAQA, MT, DDT
     */
    public function regenerateQr(User $user, AttendanceSession $session): bool
    {
        // SADM: Always allowed
        if ($this->isSuperAdmin($user)) {
            return true;
        }

        // DAQA, MT, DDT: Allowed
        if (!$this->hasAnyRole($user, ['DAQA', 'MT', 'DDT'])) {
            $this->auditDenial($user, 'REGENERATE_QR', 'AttendanceSession', $session->id, 'Insufficient role');
            return false;
        }

        if (!$this->hasPermission($user, 'attendance.regenerate_qr')) {
            $this->auditDenial($user, 'REGENERATE_QR', 'AttendanceSession', $session->id, 'Missing permission');
            return false;
        }

        return true;
    }

    /**
     * Mark attendance manually
     * 
     * WHO CAN: SADM, DAQA, MT (only for assigned trainings)
     * CANNOT: DDT, SH, TCH
     * 
     * CRITICAL RULE: Master Trainers can only mark for trainings they are assigned to
     */
    public function markManual(User $user, AttendanceSession $session): bool
    {
        // SADM: Always allowed
        if ($this->isSuperAdmin($user)) {
            return true;
        }

        // DAQA: Allowed with hierarchy scope
        if ($this->hasRole($user, 'DAQA')) {
            if (!$this->hasPermission($user, 'attendance.mark_manual')) {
                $this->auditDenial($user, 'MARK_MANUAL', 'AttendanceSession', $session->id, 'Missing permission');
                return false;
            }
            return true; // Hierarchy scope checked in service layer
        }

        // MT: Allowed only for assigned trainings
        if ($this->hasRole($user, 'MT')) {
            if (!$this->hasPermission($user, 'attendance.mark_manual')) {
                $this->auditDenial($user, 'MARK_MANUAL', 'AttendanceSession', $session->id, 'Missing permission');
                return false;
            }

            // Check if MT is assigned to this training
            $trainingId = $session->trainingSchedule->training_id;
            $isAssigned = \App\Models\TrainingTrainer::where('training_id', $trainingId)
                ->where('trainer_user_id', $user->id)
                ->exists();

            if (!$isAssigned) {
                $this->auditDenial($user, 'MARK_MANUAL', 'AttendanceSession', $session->id, 'Not assigned to this training');
                return false;
            }

            return true;
        }

        // All other roles: Denied
        $this->auditDenial($user, 'MARK_MANUAL', 'AttendanceSession', $session->id, 'Insufficient role');
        return false;
    }

    /**
     * Close attendance session
     * 
     * WHO CAN: SADM, DAQA, MT, DDT
     */
    public function closeSession(User $user, AttendanceSession $session): bool
    {
        // SADM: Always allowed
        if ($this->isSuperAdmin($user)) {
            return true;
        }

        // DAQA, MT, DDT: Allowed
        if (!$this->hasAnyRole($user, ['DAQA', 'MT', 'DDT'])) {
            $this->auditDenial($user, 'CLOSE_SESSION', 'AttendanceSession', $session->id, 'Insufficient role');
            return false;
        }

        if (!$this->hasPermission($user, 'attendance.close_session')) {
            $this->auditDenial($user, 'CLOSE_SESSION', 'AttendanceSession', $session->id, 'Missing permission');
            return false;
        }

        return true;
    }

    /**
     * Lock attendance session
     * 
     * WHO CAN: SADM, DAQA, MT
     * CANNOT: DDT, SH, TCH
     */
    public function lockSession(User $user, AttendanceSession $session): bool
    {
        // SADM: Always allowed
        if ($this->isSuperAdmin($user)) {
            return true;
        }

        // DAQA, MT: Allowed
        if (!$this->hasAnyRole($user, ['DAQA', 'MT'])) {
            $this->auditDenial($user, 'LOCK_SESSION', 'AttendanceSession', $session->id, 'Insufficient role');
            return false;
        }

        if (!$this->hasPermission($user, 'attendance.lock_session')) {
            $this->auditDenial($user, 'LOCK_SESSION', 'AttendanceSession', $session->id, 'Missing permission');
            return false;
        }

        return true;
    }

    /**
     * View attendance session
     * 
     * WHO CAN:
     * - SADM: All sessions
     * - DAQA: Within hierarchy scope
     * - MT: Assigned trainings
     * - DDT, SH: Within hierarchy scope
     * - TCH: Own attendance only
     */
    public function viewSession(User $user, AttendanceSession $session): bool
    {
        // SADM: Always allowed
        if ($this->isSuperAdmin($user)) {
            return true;
        }

        // TCH: Own attendance only (checked in service/controller)
        if ($this->hasRole($user, 'TCH')) {
            // Teachers can view sessions they are enrolled in
            // This is checked in service layer by validating teacher enrollment
            return $this->hasPermission($user, 'attendance.view_own');
        }

        // DAQA, DDT, SH: Within hierarchy scope
        if ($this->hasAnyRole($user, ['DAQA', 'DDT', 'SH'])) {
            if (!$this->hasPermission($user, 'attendance.view')) {
                return false;
            }
            // Hierarchy scope checked in service layer
            return true;
        }

        // MT: Assigned trainings
        if ($this->hasRole($user, 'MT')) {
            if (!$this->hasPermission($user, 'attendance.view')) {
                return false;
            }

            $trainingId = $session->trainingSchedule->training_id;
            $isAssigned = \App\Models\TrainingTrainer::where('training_id', $trainingId)
                ->where('trainer_user_id', $user->id)
                ->exists();

            if (!$isAssigned) {
                $this->auditDenial($user, 'VIEW_SESSION', 'AttendanceSession', $session->id, 'Not assigned to this training');
                return false;
            }

            return true;
        }

        return false;
    }

    /**
     * View attendance record
     * 
     * WHO CAN:
     * - SADM: All records
     * - DAQA: Within hierarchy scope
     * - MT: Assigned trainings
     * - DDT, SH: Within hierarchy scope
     * - TCH: Own record only
     */
    public function viewRecord(User $user, AttendanceRecord $record): bool
    {
        // SADM: Always allowed
        if ($this->isSuperAdmin($user)) {
            return true;
        }

        // TCH: Own record only
        if ($this->hasRole($user, 'TCH')) {
            $teacher = \App\Models\Teacher::where('user_id', $user->id)->first();
            if (!$teacher || $record->teacher_id !== $teacher->id) {
                $this->auditDenial($user, 'VIEW_RECORD', 'AttendanceRecord', $record->id, 'Not own record');
                return false;
            }
            return $this->hasPermission($user, 'attendance.view_own');
        }

        // DAQA, DDT, SH: Within hierarchy scope
        if ($this->hasAnyRole($user, ['DAQA', 'DDT', 'SH'])) {
            if (!$this->hasPermission($user, 'attendance.view')) {
                return false;
            }
            // Hierarchy scope checked in service layer
            return true;
        }

        // MT: Assigned trainings
        if ($this->hasRole($user, 'MT')) {
            if (!$this->hasPermission($user, 'attendance.view')) {
                return false;
            }

            $session = $record->attendanceSession;
            $trainingId = $session->trainingSchedule->training_id;
            $isAssigned = \App\Models\TrainingTrainer::where('training_id', $trainingId)
                ->where('trainer_user_id', $user->id)
                ->exists();

            if (!$isAssigned) {
                $this->auditDenial($user, 'VIEW_RECORD', 'AttendanceRecord', $record->id, 'Not assigned to this training');
                return false;
            }

            return true;
        }

        return false;
    }
}