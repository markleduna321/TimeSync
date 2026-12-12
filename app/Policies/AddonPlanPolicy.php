<?php

namespace App\Policies;

use App\Models\AddonPlan;
use App\Models\User;

class AddonPlanPolicy
{
    /** Admins tick clock-in methods, so they need to see whether add-ons are on and seats are free. */
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['super_admin', 'admin']);
    }

    public function update(User $user, AddonPlan $addonPlan): bool
    {
        return $user->hasRole('super_admin');
    }
}
