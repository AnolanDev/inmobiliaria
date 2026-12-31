<?php

use App\Actions\Users\SendUserInvitation;
use App\Concerns\PasswordValidationRules;
use App\Models\User;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
 * The invited user sets their password from the e-mail link. Accepting it
 * also proves the address, so the e-mail is marked as verified.
 */
new #[Layout('layouts::auth'), Title('Set your password')] class extends Component {
    use PasswordValidationRules;

    #[Locked]
    public string $token = '';

    #[Locked]
    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function mount(string $token): void
    {
        $this->token = $token;
        $this->email = request()->string('email')->toString();
    }

    public function acceptInvitation(): void
    {
        $this->validate(['password' => $this->passwordRules()]);

        $user = User::query()->where('email', $this->email)->first();

        $status = $user !== null && $user->isActive()
            ? Password::broker(SendUserInvitation::BROKER)->reset(
                [
                    'email' => $this->email,
                    'password' => $this->password,
                    'password_confirmation' => $this->password_confirmation,
                    'token' => $this->token,
                ],
                function (CanResetPassword $user, #[\SensitiveParameter] string $password): void {
                    /** @var User $user */
                    $user->forceFill([
                        'password' => $password,
                        'email_verified_at' => $user->email_verified_at ?? now(),
                        'remember_token' => Str::random(60),
                    ])->save();
                },
            )
            : Password::INVALID_USER;

        $this->reset('password', 'password_confirmation');

        if ($status !== Password::PASSWORD_RESET) {
            $this->addError('email', __('This invitation link is invalid or has expired. Ask an administrator to send a new one.'));

            return;
        }

        session()->flash('status', __('Your password has been saved. You can now log in.'));

        $this->redirectRoute('login');
    }
}; ?>

<div class="flex flex-col gap-6">
    <x-auth-header :title="__('Set your password')" :description="__('Choose the password you will use to log in to the panel')" />

    <form wire:submit="acceptInvitation" class="flex flex-col gap-6">
        <flux:input :value="$email" :label="__('Email')" type="email" readonly autocomplete="username" />
        <flux:error name="email" />

        <flux:input
            wire:model="password"
            :label="__('Password')"
            type="password"
            required
            autocomplete="new-password"
            passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
            viewable
        />

        <flux:input
            wire:model="password_confirmation"
            :label="__('Confirm password')"
            type="password"
            required
            autocomplete="new-password"
            passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
            viewable
        />

        <flux:button type="submit" variant="primary" class="w-full" data-test="accept-invitation-button">
            {{ __('Save password') }}
        </flux:button>
    </form>
</div>
