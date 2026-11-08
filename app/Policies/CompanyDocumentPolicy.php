<?php

namespace App\Policies;

use App\Models\CompanyDocument;
use App\Models\User;

class CompanyDocumentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['admin', 'super_admin']);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function view(User $user, CompanyDocument $document): bool
    {
        return $this->viewAny($user)
            || $user->id === $document->reviewer_id
            || ($user->id === $document->approver_id && $user->hasAnyRole(['manager', 'admin', 'super_admin']));
    }

    public function update(User $user, CompanyDocument $document): bool
    {
        return $this->viewAny($user);
    }

    public function assign(User $user, CompanyDocument $document): bool
    {
        return $this->viewAny($user);
    }

    public function review(User $user, CompanyDocument $document): bool
    {
        return $this->viewAny($user) || $user->id === $document->reviewer_id;
    }

    public function approve(User $user, CompanyDocument $document): bool
    {
        return $this->viewAny($user)
            || ($user->id === $document->approver_id && $user->hasRole('manager'));
    }

    public function delete(User $user, CompanyDocument $document): bool
    {
        return false;
    }

    public function release(User $user, CompanyDocument $document): bool
    {
        return $this->viewAny($user);
    }
}
