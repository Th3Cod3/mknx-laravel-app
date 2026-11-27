<?php

namespace App\Models\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole('admin');
    }

    public function impersonate(User $user, User $target): bool
    {
        return $user->hasRole('admin')
            && $user->id !== $target->id
            && !$target->hasAnyRole(['admin', 'developer']);
    }
}
