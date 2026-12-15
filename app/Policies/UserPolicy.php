<?php

namespace App\Policies;

use App\Models\User;

/**
 * Only administrators manage users. Nobody changes their own role or
 * deactivates themselves: an administrator could lock themselves out.
 */
class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->isAdmin();
    }

    public function invite(User $actor): bool
    {
        return $actor->isAdmin();
    }

    public function changeRole(User $actor, User $target): bool
    {
        return $actor->isAdmin() && ! $actor->is($target);
    }

    public function deactivate(User $actor, User $target): bool
    {
        return $actor->isAdmin() && ! $actor->is($target) && $target->isActive();
    }

    public function reactivate(User $actor, User $target): bool
    {
        return $actor->isAdmin() && ! $target->isActive();
    }

    public function resendInvitation(User $actor, User $target): bool
    {
        return $actor->isAdmin() && $target->isActive() && $target->hasPendingInvitation();
    }
}
