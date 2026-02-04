<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Promotion;

/**
 * Promotion Policy
 * 
 * Authorization for promotion management (DPB-controlled)
 */
class PromotionPolicy extends BasePolicy
{
    public function viewAny(User $user): bool
    {
        if ($user->hasRole('TCH')) {
            // Teachers can view their own promotions
            return true;
        }

        return $this->authorizeAction($user, 'promotions.view');
    }

    public function view(User $user, Promotion $promotion): bool
    {
        // Teachers can view their own promotion status
        if ($user->hasRole('TCH')) {
            $canView = $this->isOwnResource($user, $promotion);
            
            if (!$canView) {
                $this->audit->logDenied($user, 'promotions.view_own', 'Attempted to view other teacher promotion', 'Promotion', $promotion->id);
            }
            
            return $canView;
        }

        if (!$this->authorizeAction($user, 'promotions.view', $promotion)) {
            return false;
        }

        if (!$this->canAccessResourceHierarchy($user, $promotion)) {
            $this->audit->logDenied($user, 'promotions.view', 'Promotion outside hierarchy', 'Promotion', $promotion->id);
            return false;
        }

        return true;
    }

    public function create(User $user): bool
    {
        // ADDM can create promotion applications
        return $this->authorizeAction($user, 'promotions.create');
    }

    public function verify(User $user, Promotion $promotion): bool
    {
        // Only DPB can verify promotions
        if (!$user->hasRole('DPB')) {
            $this->audit->logDenied($user, 'promotions.verify', 'Only DPB can verify promotions', 'Promotion', $promotion->id);
            return false;
        }

        return $this->authorizeAction($user, 'promotions.verify', $promotion);
    }

    public function approve(User $user, Promotion $promotion): bool
    {
        // Only DPB can approve promotions
        if (!$user->hasRole('DPB')) {
            $this->audit->logDenied($user, 'promotions.approve', 'Only DPB can approve promotions', 'Promotion', $promotion->id);
            return false;
        }

        return $this->authorizeAction($user, 'promotions.approve', $promotion);
    }

    public function reject(User $user, Promotion $promotion): bool
    {
        // Only DPB can reject promotions
        if (!$user->hasRole('DPB')) {
            $this->audit->logDenied($user, 'promotions.reject', 'Only DPB can reject promotions', 'Promotion', $promotion->id);
            return false;
        }

        return $this->authorizeAction($user, 'promotions.reject', $promotion);
    }
}