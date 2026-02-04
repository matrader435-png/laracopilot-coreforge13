<?php

namespace App\Policies;

use App\Models\User;
use App\Models\TrainingProgram;

/**
 * Training Program Policy
 * 
 * Authorization for training program management
 */
class TrainingProgramPolicy extends BasePolicy
{
    public function viewAny(User $user): bool
    {
        return $this->authorizeAction($user, 'training.view');
    }

    public function view(User $user, TrainingProgram $program): bool
    {
        if (!$this->authorizeAction($user, 'training.view', $program)) {
            return false;
        }

        if (!$this->canAccessResourceHierarchy($user, $program)) {
            $this->audit->logDenied($user, 'training.view', 'Training program outside hierarchy', 'TrainingProgram', $program->id);
            return false;
        }

        return true;
    }

    public function create(User $user): bool
    {
        // Only DDT and SADM can create programs
        return $this->authorizeAction($user, 'training.create');
    }

    public function update(User $user, TrainingProgram $program): bool
    {
        if (!$this->authorizeAction($user, 'training.update', $program)) {
            return false;
        }

        if (!$this->canAccessResourceHierarchy($user, $program)) {
            $this->audit->logDenied($user, 'training.update', 'Training program outside hierarchy', 'TrainingProgram', $program->id);
            return false;
        }

        return true;
    }

    public function delete(User $user, TrainingProgram $program): bool
    {
        return $this->authorizeAction($user, 'training.delete', $program);
    }

    public function enroll(User $user): bool
    {
        return $this->authorizeAction($user, 'training.enroll');
    }

    public function markAttendance(User $user): bool
    {
        return $this->authorizeAction($user, 'training.mark_attendance');
    }
}