<?php

namespace App\Actions\Users;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Deactivated users keep their history but cannot log in. Their open
 * sessions are deleted and their "remember me" token is rotated, so they
 * are logged out everywhere right away (EnsureUserIsActive also checks every
 * request, for any session this does not reach).
 */
class DeactivateUser
{
    /**
     * @throws ValidationException
     */
    public function handle(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $user->refresh();

            if (! $user->isActive()) {
                return;
            }

            if ($user->isAdmin()) {
                EnsureAnotherActiveAdmin::for($user);
            }

            $user->forceFill([
                'deactivated_at' => now(),
                'remember_token' => Str::random(60),
            ])->save();

            DB::table('sessions')->where('user_id', $user->getKey())->delete();
        });
    }
}
