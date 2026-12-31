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
     * Internal business rules: how many days a reservation holds a unit and
     * the reference value per m² of the units. Only administrators see and
     * change them, and they never reach the public site.
     */
    public function manageInternalRules(User $user): bool
    {
        return $user->role === Role::Admin;
    }

    /**
     * The manual order of the projects on the public site and the featured
     * ones of the home page cover ("Orden en el sitio").
     */
    public function arrange(User $user): bool
    {
        return $user->role === Role::Admin;
    }

    /**
     * The legal details (deed type, subdivision license, what the price
     * includes): public on the site, changed only by administrators.
     */
    public function manageLegalInfo(User $user): bool
    {
        return $user->role === Role::Admin;
    }

    private function manages(User $user): bool
    {
        return in_array($user->role, [Role::Admin, Role::Editor], true);
    }
}
