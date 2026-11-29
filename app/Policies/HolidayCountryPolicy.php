<?php

namespace App\Policies;

use App\Models\HolidayCountry;
use App\Models\User;

class HolidayCountryPolicy
{
    public function viewAny(User $user): bool
    {
        return true; // feeds dropdowns for any authenticated user
    }

    public function view(User $user, HolidayCountry $holidayCountry): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(['super_admin', 'admin']);
    }

    public function update(User $user, HolidayCountry $holidayCountry): bool
    {
        return $user->hasAnyRole(['super_admin', 'admin']);
    }

    public function delete(User $user, HolidayCountry $holidayCountry): bool
    {
        return $user->hasAnyRole(['super_admin', 'admin']);
    }
}
