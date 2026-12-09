<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\PrivacyPolicy;
use App\Models\User;

/**
 * The privacy policy belongs to administrators. Only a draft is edited,
 * published or deleted: a published version never changes.
 */
class PrivacyPolicyPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role === Role::Admin;
    }

    public function create(User $user): bool
    {
        return $user->role === Role::Admin;
    }

    public function update(User $user, PrivacyPolicy $privacyPolicy): bool
    {
        return $user->role === Role::Admin && ! $privacyPolicy->isPublished();
    }

    public function publish(User $user, PrivacyPolicy $privacyPolicy): bool
    {
        return $this->update($user, $privacyPolicy);
    }

    public function delete(User $user, PrivacyPolicy $privacyPolicy): bool
    {
        return $this->update($user, $privacyPolicy);
    }
}
