<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class UserPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $authUser): bool
    {
        return $authUser->hasAnyRole(['super_admin', 'admin', 'manager']);
    }

    public function view(User $authUser, User $user): bool
    {
        return $authUser->id === $user->id
            || $authUser->hasAnyRole(['super_admin', 'admin', 'manager']);
    }

    public function create(User $authUser): bool
    {
        return $authUser->hasAnyRole(['super_admin', 'admin']);
    }

    public function update(User $authUser, User $user): bool
    {
        // Admins can update anyone; users can update themselves (no role changes).
        return $authUser->hasAnyRole(['super_admin', 'admin'])
            || $authUser->id === $user->id;
    }

    public function delete(User $authUser, User $user): bool
    {
        // Cannot delete yourself.
        return $authUser->hasAnyRole(['super_admin', 'admin'])
            && $authUser->id !== $user->id;
    }

    /**
     * Holiday-calendar settings change what payroll pays, so unlike `update`
     * a user may not manage their own.
     */
    public function manageHolidaySettings(User $authUser, User $user): bool
    {
        return $authUser->hasAnyRole(['super_admin', 'admin']);
    }

    /**
     * Pay settings, government contributions, deductions and leave assignments
     * change what payroll pays. Admins only — never the user themselves, never
     * managers (excluded from Gate::before). Only super admins manage super admins.
     */
    public function managePayroll(User $authUser, User $user): bool
    {
        if ($authUser->hasRole('super_admin')) {
            return true;
        }

        return $authUser->hasRole('admin') && ! $user->hasRole('super_admin');
    }

    /**
     * Managers+ can view any user's timesheet.
     * Team leads can only view timesheets of their own team members.
     * Employees can only view their own.
     */
    public function viewTimesheet(User $authUser, User $target): bool
    {
        if ($authUser->id === $target->id) {
            return true;
        }

        if ($authUser->hasAnyRole(['super_admin', 'admin', 'manager'])) {
            return true;
        }

        if ($authUser->hasRole('team_lead')) {
            return $authUser->ledTeams()
                ->whereHas('members', fn ($q) => $q->where('users.id', $target->id))
                ->exists();
        }

        return false;
    }
}

