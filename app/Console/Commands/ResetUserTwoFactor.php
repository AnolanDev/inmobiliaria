<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

use function Laravel\Prompts\confirm;

/**
 * Recovery when a user lost both their authenticator and their recovery
 * codes. Console only, never in the panel: whoever runs it already controls
 * the server. It asks for confirmation (default "no", so it does nothing
 * without an interactive terminal) and leaves a trace in the log.
 */
#[Signature('users:reset-two-factor {email : E-mail address of the user}')]
#[Description('Remove a user\'s two-factor authentication after confirmation (logged)')]
class ResetUserTwoFactor extends Command
{
    public function handle(): int
    {
        $email = (string) $this->argument('email');
        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $this->components->error(__('No user with the e-mail :email.', ['email' => $email]));

            return self::FAILURE;
        }

        $confirmed = confirm(
            label: __('Remove two-factor authentication from :email?', ['email' => $user->email]),
            default: false,
            hint: __('They will log in with their password only until they set it up again.'),
        );

        if (! $confirmed) {
            $this->components->info(__('Nothing was changed.'));

            return self::FAILURE;
        }

        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        Log::warning('Two-factor authentication reset from the console.', [
            'user_id' => $user->id,
            'email' => $user->email,
        ]);

        $this->components->info(__('Two-factor authentication removed from :email.', ['email' => $user->email]));

        return self::SUCCESS;
    }
}
