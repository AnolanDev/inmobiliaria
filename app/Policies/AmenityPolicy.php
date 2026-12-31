<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Amenity;
use App\Models\User;

/**
 * The amenities catalog belongs to administrators. Choosing a project's
 * amenities is part of editing the project (ProjectPolicy::update).
 */
class AmenityPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->isAdmin($user);
    }

    public function create(User $user): bool
    {
        return $this->isAdmin($user);
    }

    public function update(User $user, Amenity $amenity): bool
    {
        return $this->isAdmin($user);
    }

    /**
     * Only while no project uses it: the action refuses otherwise and the
     * database restricts it.
     */
    public function delete(User $user, Amenity $amenity): bool
    {
        return $this->isAdmin($user);
    }

    private function isAdmin(User $user): bool
    {
        return $user->role === Role::Admin;
    }
}
