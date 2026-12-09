<?php

namespace App\Policies;

use App\Models\SeatPlan;
use App\Models\User;

class SeatPlanPolicy
{
    /** Admins add users, so they need to see how many seats are left. */
    public function view(User $user, SeatPlan $seatPlan): bool
    {
        return $user->hasAnyRole(['super_admin', 'admin']);
    }

    public function update(User $user, SeatPlan $seatPlan): bool
    {
        return $user->hasRole('super_admin');
    }
}
