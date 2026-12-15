<?php

use App\Enums\Role;
use App\Models\User;
use App\Notifications\UserInvitation;
use Illuminate\Support\Facades\Notification;

it('invites a user without asking anything', function () {
    Notification::fake();

    $this->artisan('users:invite', ['email' => 'editora@example.com', '--role' => 'editor', '--name' => 'Editora Inventada'])
        ->expectsOutputToContain('Invitación enviada a editora@example.com')
        ->assertSuccessful();

    $user = User::query()->where('email', 'editora@example.com')->sole();

    expect($user->role)->toBe(Role::Editor)
        ->and($user->hasPendingInvitation())->toBeTrue();
    Notification::assertSentTo($user, UserInvitation::class);
});

it('fails with the valid roles when the role is missing or unknown', function (?string $role) {
    Notification::fake();

    $this->artisan('users:invite', array_filter(['email' => 'otra@example.com', '--role' => $role, '--name' => 'Otra']))
        ->expectsOutputToContain('admin, editor, advisor')
        ->assertFailed();

    expect(User::query()->where('email', 'otra@example.com')->exists())->toBeFalse();
    Notification::assertNothingSent();
})->with([null, 'superuser']);
