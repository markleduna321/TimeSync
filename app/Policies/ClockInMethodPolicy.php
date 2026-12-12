<?php

namespace App\Policies;

use App\Models\User;

/**
 * Called as authorize('view'|'update', [UserClockInMethod::class, $target]),
 * since a user without a saved row still has (default) methods.
 */
class ClockInMethodPolicy
{
    public function view(User $user, User $target): bool
    {
        return $user->id === $target->id || $user->hasAnyRole(['super_admin', 'admin']);
    }

    public function update(User $user, User $target): bool
    {
        return $user->hasAnyRole(['super_admin', 'admin']);
    }
}
