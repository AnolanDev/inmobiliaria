<?php

namespace App\Actions\Users;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ChangeUserRole
{
    /**
     * @throws ValidationException
     */
    public function handle(User $user, Role $role): void
    {
        DB::transaction(function () use ($user, $role): void {
            $user->refresh();

            if ($user->role === $role) {
                return;
            }

            if ($user->isAdmin() && $user->isActive()) {
                EnsureAnotherActiveAdmin::for($user);
            }

            $user->forceFill(['role' => $role])->save();
        });
    }
}
