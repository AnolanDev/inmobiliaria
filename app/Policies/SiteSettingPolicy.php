<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;

/**
 * The site settings (trade name, logo, icon, cover, general contact and
 * trust figures) belong to administrators.
 */
class SiteSettingPolicy
{
    public function update(User $user): bool
    {
        return $user->role === Role::Admin;
    }
}
