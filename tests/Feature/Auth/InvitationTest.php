<?php

use App\Actions\Users\SendUserInvitation;
use App\Models\User;
use App\Notifications\UserInvitation;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

const INVITED_PASSWORD = 'Clave-Inventada-2026';

/**
 * Sends a real invitation and returns the token from the e-mail.
 */
function inviteAndCatchToken(User $user): string
{
    Notification::fake();
    app(SendUserInvitation::class)->handle($user);

    $token = null;
    Notification::assertSentTo($user, UserInvitation::class, function (UserInvitation $notification) use (&$token): bool {
        $token = $notification->token;

        return true;
    });

    return (string) $token;
}

function acceptInvitation(User $user, string $token, string $password = INVITED_PASSWORD): Testable
{
    return Livewire::withQueryParams(['email' => $user->email])
        ->test('pages::auth.accept-invitation', ['token' => $token])
        ->set('password', $password)
        ->set('password_confirmation', $password)
        ->call('acceptInvitation');
}

it('e-mails a link to the invitation page', function () {
    $user = User::factory()->invited()->create();
    $token = inviteAndCatchToken($user);

    $mail = (new UserInvitation($token))->toMail($user);

    expect($mail->actionUrl)->toBe(route('invitation.accept', ['token' => $token, 'email' => $user->email]))
        ->and(implode(' ', $mail->introLines))->toContain($user->role->label());

    $this->get($mail->actionUrl)->assertOk()->assertSee($user->email);
});

it('sets the password and verifies the address', function () {
    $user = User::factory()->invited()->create();

    acceptInvitation($user, inviteAndCatchToken($user))
        ->assertHasNoErrors()
        ->assertRedirect(route('login'));

    $user->refresh();
    expect(Hash::check(INVITED_PASSWORD, (string) $user->password))->toBeTrue()
        ->and($user->email_verified_at)->not->toBeNull()
        ->and($user->hasPendingInvitation())->toBeFalse();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => INVITED_PASSWORD]);
    $this->assertAuthenticatedAs($user);
});

it('expires after 72 hours', function () {
    $user = User::factory()->invited()->create();
    $token = inviteAndCatchToken($user);

    $this->travel(73)->hours();

    acceptInvitation($user, $token)->assertHasErrors('email');
    expect($user->refresh()->hasPendingInvitation())->toBeTrue();
});

it('still works after the 60 minutes of a password reset link', function () {
    $user = User::factory()->invited()->create();
    $token = inviteAndCatchToken($user);

    $this->travel(71)->hours();

    acceptInvitation($user, $token)->assertHasNoErrors();
    expect($user->refresh()->hasPendingInvitation())->toBeFalse();
});

it('rejects a wrong token and a deactivated user', function () {
    $user = User::factory()->invited()->create();
    $token = inviteAndCatchToken($user);

    acceptInvitation($user, 'token-inventado')->assertHasErrors('email');

    $user->forceFill(['deactivated_at' => now()])->save();
    acceptInvitation($user, $token)->assertHasErrors('email');

    expect($user->refresh()->hasPendingInvitation())->toBeTrue();
});

it('applies the password rules', function () {
    $user = User::factory()->invited()->create();

    acceptInvitation($user, inviteAndCatchToken($user), 'corta')->assertHasErrors('password');
});
