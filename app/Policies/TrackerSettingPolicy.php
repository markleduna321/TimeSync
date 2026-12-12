<?php

namespace App\Policies;

use App\Models\TrackerSetting;
use App\Models\User;

/** Desktop tracker (AsuraTrack) settings are managed by admins only. */
class TrackerSettingPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['super_admin', 'admin']);
    }

    public function update(User $user): bool
    {
        return $user->hasAnyRole(['super_admin', 'admin']);
    }

    public function delete(User $user, TrackerSetting $trackerSetting): bool
    {
        return $user->hasAnyRole(['super_admin', 'admin']);
    }
}
