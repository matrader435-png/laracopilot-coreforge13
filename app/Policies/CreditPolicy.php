<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Credit;

/**
 * Credit Policy
 * 
 * Authorization for credit management (highly sensitive)
 */
class CreditPolicy extends BasePolicy
{
    public function viewAny(User $user): bool
    {
        if ($user->hasRole('TCH')) {
            // Teachers can only view their own credits
            return true;
        }

        return $this->authorizeAction($user, 'credits.view');
    }

    public function view(User $user, Credit $credit): bool
    {
        // Teachers can view their own credits
        if ($user->hasRole('TCH')) {
            $canView = $this->isOwnResource($user, $credit);
            
            if (!$canView) {
                $this->audit->logDenied($user, 'credits.view_own', 'Attempted to view other teacher credits', 'Credit', $credit->id);
            }
            
            return $canView;
        }

        if (!$this->authorizeAction($user, 'credits.view', $credit)) {
            return false;
        }

        if (!$this->canAccessResourceHierarchy($user, $credit)) {
            $this->audit->logDenied($user, 'credits.view', 'Credit outside hierarchy', 'Credit', $credit->id);
            return false;
        }

        return true;
    }

    public function award(User $user): bool
    {
        // Only DDT and SADM can award credits (pending DPB approval)
        return $this->authorizeAction($user, 'credits.award');
    }

    public function approve(User $user, Credit $credit): bool
    {
        // Only DPB can approve credits (final authority)
        if (!$user->hasRole('DPB')) {
            $this->audit->logDenied($user, 'credits.approve', 'Only DPB can approve credits', 'Credit', $credit->id);
            return false;
        }

        return $this->authorizeAction($user, 'credits.approve', $credit);
    }

    public function revoke(User $user, Credit $credit): bool
    {
        // Only Super Admin can revoke credits (emergency only)
        return $this->authorizeAction($user, 'credits.revoke', $credit);
    }

    public function audit(User $user): bool
    {
        return $this->authorizeAction($user, 'credits.audit');
    }
}