<?php

use App\Models\User;

describe('deactivated users', function () {
    it('cannot log in, and are told so only after a correct password', function () {
        $user = User::factory()->deactivated()->create();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors(['email' => __('This account has been deactivated.')]);
        $this->assertGuest();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'otra-clave'])
            ->assertSessionHasErrors(['email' => __('auth.failed')]);
        $this->assertGuest();
    });

    it('are logged out on their next request', function () {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('dashboard'))->assertOk();

        $user->forceFill(['deactivated_at' => now()])->save();

        $this->get(route('dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email' => __('This account has been deactivated.')]);
        $this->assertGuest();
    });
});

it('does not let an invited user log in before setting a password', function () {
    $invited = User::factory()->invited()->create();

    $this->post(route('login.store'), ['email' => $invited->email, 'password' => ''])
        ->assertSessionHasErrors('password');
    $this->post(route('login.store'), ['email' => $invited->email, 'password' => 'password'])
        ->assertSessionHasErrors(['email' => __('auth.failed')]);

    $this->assertGuest();
});

describe('two-factor authentication for administrators', function () {
    it('sends an administrator without it to the security settings', function () {
        $this->actingAs(User::factory()->admin()->withoutTwoFactor()->create())
            ->get(route('dashboard'))
            ->assertRedirect(route('security.edit'));
    });

    it('lets an administrator with it into the panel', function () {
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('dashboard'))
            ->assertOk();
    });

    it('is not required for editors and advisors', function (string $state) {
        $this->actingAs(User::factory()->{$state}()->withoutTwoFactor()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee(__('Your role: :role', ['role' => User::factory()->{$state}()->make()->role->label()]));
    })->with(['editor', 'advisor']);

    it('explains the requirement on the security settings page', function (bool $isAdmin) {
        $user = $isAdmin
            ? User::factory()->admin()->withoutTwoFactor()->create()
            : User::factory()->editor()->create();

        $response = $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('security.edit'))
            ->assertOk();

        $isAdmin
            ? $response->assertSee(__('Two-factor authentication is required'))
            : $response->assertDontSee(__('Two-factor authentication is required'));
    })->with(['administrator' => true, 'editor' => false]);
});
