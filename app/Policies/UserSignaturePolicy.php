<?php

namespace App\Policies;

use App\Models\User;
use App\Models\UserSignature;

class UserSignaturePolicy
{
    public function create(User $user): bool
    {
        return true;
    }

    public function view(User $user, UserSignature $signature): bool
    {
        return $user->id === $signature->user_id && $signature->retired_at === null;
    }

    public function delete(User $user, UserSignature $signature): bool
    {
        return $this->view($user, $signature);
    }
}
