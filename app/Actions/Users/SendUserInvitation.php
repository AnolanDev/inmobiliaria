<?php

namespace App\Actions\Users;

use App\Models\User;
use App\Notifications\UserInvitation;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

/**
 * Sends (or re-sends) the invitation link. It uses its own password broker,
 * "invitations", so the link lasts 72 hours while password reset links keep
 * their 60 minutes.
 */
class SendUserInvitation
{
    public const BROKER = 'invitations';

    /**
     * @throws ValidationException
     */
    public function handle(User $user): void
    {
        if (! $user->isActive() || ! $user->hasPendingInvitation()) {
            throw ValidationException::withMessages([
                'email' => __('Only active users with a pending invitation can receive one.'),
            ]);
        }

        $status = Password::broker(self::BROKER)->sendResetLink(
            ['email' => $user->email],
            function (CanResetPassword $user, #[\SensitiveParameter] string $token): void {
                /** @var User $user */
                $user->notify(new UserInvitation($token));
            },
        );

        if ($status !== Password::RESET_LINK_SENT) {
            throw ValidationException::withMessages(['email' => __($status)]);
        }
    }
}
