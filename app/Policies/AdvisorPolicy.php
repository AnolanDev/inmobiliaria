<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Advisor;
use App\Models\User;

/**
 * Every panel role sees advisor profiles; administrators and editors create
 * and edit them. Deleting a profile, which removes personal data for good,
 * is for administrators only.
 */
class AdvisorPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $this->manages($user);
    }

    public function update(User $user, Advisor $advisor): bool
    {
        return $this->manages($user);
    }

    public function delete(User $user, Advisor $advisor): bool
    {
        return $user->role === Role::Admin;
    }

    /**
     * The manual order of the advisors page and its featured advisors
     * ("Orden en el sitio").
     */
    public function arrange(User $user): bool
    {
        return $user->role === Role::Admin;
    }

    private function manages(User $user): bool
    {
        return in_array($user->role, [Role::Admin, Role::Editor], true);
    }
}
