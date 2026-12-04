<?php

namespace App\Actions\Users;

use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * The system must always keep at least one active administrator. Call it
 * inside a transaction: the rows are locked so that two administrators
 * removing each other at the same time cannot both succeed.
 */
class EnsureAnotherActiveAdmin
{
    /**
     * @throws ValidationException
     */
    public static function for(User $user): void
    {
        $otherAdmins = User::query()
            ->activeAdmins()
            ->whereKeyNot($user->getKey())
            ->lockForUpdate()
            ->count();

        if ($otherAdmins === 0) {
            throw ValidationException::withMessages([
                'role' => __('There must always be at least one active administrator.'),
            ]);
        }
    }
}
