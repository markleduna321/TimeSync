<?php

namespace App\Policies;

use App\Models\User;

/**
 * Every signed-in user may open Idle Reports; IdleReportService limits the
 * rows to what their role allows (themselves, their teams, or everyone).
 */
class IdleLogPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }
}
