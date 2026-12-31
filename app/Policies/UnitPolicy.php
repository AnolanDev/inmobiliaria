<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Unit;
use App\Models\User;

/**
 * Every panel role sees units (advisors need them to sell). Only
 * administrators create them, change their code, type, area, value per m²
 * or status, and load them from a CSV; editors may change the description.
 * Units are never deleted: one created by mistake is blocked with a note.
 */
class UnitPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Unit $unit): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $this->isAdmin($user);
    }

    public function import(User $user): bool
    {
        return $this->isAdmin($user);
    }

    /**
     * Opening the edit form: the description is the only field editors see.
     */
    public function update(User $user, Unit $unit): bool
    {
        return in_array($user->role, [Role::Admin, Role::Editor], true);
    }

    /**
     * Code, type, area and value per m² (and so the price). The action also
     * refuses it for a sold unit.
     */
    public function changeDetails(User $user, Unit $unit): bool
    {
        return $this->isAdmin($user);
    }

    /**
     * Block, unblock and direct sale.
     */
    public function changeStatus(User $user, Unit $unit): bool
    {
        return $this->isAdmin($user);
    }

    private function isAdmin(User $user): bool
    {
        return $user->role === Role::Admin;
    }
}
