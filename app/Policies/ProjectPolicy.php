<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Project;
use App\Models\User;

/**
 * Every panel role sees projects (advisors need them to sell); administrators
 * and content editors manage them. Projects are never deleted: they are
 * unpublished instead (units and reservations will point to them).
 */
class ProjectPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Project $project): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $this->manages($user);
    }

    public function update(User $user, Project $project): bool
    {
        return $this->manages($user);
    }

    public function publish(User $user, Project $project): bool
    {
        return $this->manages($user);
    }

    /**
     * Reservation rules (how many days a reservation holds a unit) are an
     * internal business rule: only administrators see and change them.
     */
    public function manageReservationRules(User $user): bool
    {
        return $user->role === Role::Admin;
    }

    private function manages(User $user): bool
    {
        return in_array($user->role, [Role::Admin, Role::Editor], true);
    }
}
