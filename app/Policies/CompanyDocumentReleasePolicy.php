<?php

namespace App\Policies;

use App\Models\CompanyDocumentRelease;
use App\Models\User;

class CompanyDocumentReleasePolicy
{
    public function view(User $user, CompanyDocumentRelease $release): bool
    {
        return $this->track($user, $release) || $release->recipients()->where('user_id', $user->id)->exists();
    }

    public function sign(User $user, CompanyDocumentRelease $release): bool
    {
        return $release->recipients()->where('user_id', $user->id)->exists();
    }

    public function track(User $user, CompanyDocumentRelease $release): bool
    {
        return $user->hasAnyRole(['admin', 'super_admin']);
    }
}
