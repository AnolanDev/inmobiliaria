<?php

use App\Actions\Users\ChangeUserRole;
use App\Actions\Users\DeactivateUser;
use App\Enums\Role;
use App\Models\User;
use App\Notifications\UserInvitation;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

function usersPage(User $actor): Testable
{
    return Livewire::actingAs($actor)->test('pages::panel.users');
}

describe('access', function () {
    it('sends guests to the login page', function () {
        $this->get(route('users.index'))->assertRedirect(route('login'));
    });

    it('is forbidden to editors and advisors', function (string $state) {
        $this->actingAs(User::factory()->{$state}()->create())
            ->get(route('users.index'))
            ->assertForbidden();
    })->with(['editor', 'advisor']);

    it('opens for administrators and lists users', function () {
        $listed = User::factory()->create(['name' => 'Persona Inventada']);

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('users.index'))
            ->assertOk()
            ->assertSee('Persona Inventada')
            ->assertSee($listed->email);
    });

    it('rejects the component itself for non-administrators', function () {
        usersPage(User::factory()->editor()->create())->assertForbidden();
    });

    it('shows the users link only to administrators', function (string $state, bool $visible) {
        $response = $this->actingAs(User::factory()->{$state}()->create())->get(route('dashboard'));

        $visible
            ? $response->assertSee('data-test="nav-users"', escape: false)
            : $response->assertDontSee('data-test="nav-users"', escape: false);
    })->with([
        'admin' => ['admin', true],
        'editor' => ['editor', false],
        'advisor' => ['advisor', false],
    ]);
});

describe('invitations', function () {
    it('creates the user without a password and queues the invitation', function () {
        Notification::fake();

        usersPage(User::factory()->admin()->create())
            ->set('name', 'Asesora Inventada')
            ->set('email', 'Asesora@Example.com')
            ->set('role', 'advisor')
            ->call('invite')
            ->assertHasNoErrors();

        $invited = User::query()->where('email', 'asesora@example.com')->sole();

        expect($invited->role)->toBe(Role::Advisor)
            ->and($invited->password)->toBeNull()
            ->and($invited->hasPendingInvitation())->toBeTrue();

        Notification::assertSentTo($invited, UserInvitation::class);
        expect(new UserInvitation('token'))->toBeInstanceOf(ShouldQueue::class);
    });

    it('validates the invitation fields', function (array $input, string $field) {
        Notification::fake();
        User::factory()->create(['email' => 'tomado@example.com']);

        usersPage(User::factory()->admin()->create())
            ->set($input)
            ->call('invite')
            ->assertHasErrors($field);

        Notification::assertNothingSent();
    })->with([
        'taken e-mail' => [['name' => 'Otra', 'email' => 'tomado@example.com', 'role' => 'editor'], 'email'],
        'unknown role' => [['name' => 'Otra', 'email' => 'otra@example.com', 'role' => 'superuser'], 'role'],
        'missing name' => [['name' => '', 'email' => 'otra@example.com', 'role' => 'editor'], 'name'],
    ]);

    it('re-sends a pending invitation', function () {
        Notification::fake();
        $invited = User::factory()->invited()->create();

        usersPage(User::factory()->admin()->create())->call('resendInvitation', $invited->id);

        Notification::assertSentTo($invited, UserInvitation::class);
    });

    it('does not re-send to a user who already set a password', function () {
        Notification::fake();
        $active = User::factory()->create();

        usersPage(User::factory()->admin()->create())
            ->call('resendInvitation', $active->id)
            ->assertForbidden();

        Notification::assertNothingSent();
    });
});

describe('roles', function () {
    it('changes the role of another user', function () {
        $advisor = User::factory()->advisor()->create();

        usersPage(User::factory()->admin()->create())
            ->call('editRole', $advisor->id)
            ->set('newRole', 'editor')
            ->call('saveRole')
            ->assertHasNoErrors();

        expect($advisor->refresh()->role)->toBe(Role::Editor);
    });

    it('does not let an administrator change their own role', function () {
        $admin = User::factory()->admin()->create();

        usersPage($admin)->call('editRole', $admin->id)->assertForbidden();

        expect($admin->refresh()->role)->toBe(Role::Admin);
    });

    it('never removes the last active administrator', function () {
        // Through the panel an administrator never edits themselves, so this
        // guards the race where two administrators demote each other.
        User::query()->where('role', Role::Admin)->update(['role' => Role::Editor]);
        $onlyAdmin = User::factory()->admin()->create();

        expect(fn () => app(ChangeUserRole::class)->handle($onlyAdmin, Role::Editor))
            ->toThrow(ValidationException::class, __('There must always be at least one active administrator.'));
        expect(fn () => app(DeactivateUser::class)->handle($onlyAdmin))
            ->toThrow(ValidationException::class);

        expect($onlyAdmin->refresh())
            ->role->toBe(Role::Admin)
            ->deactivated_at->toBeNull();
    });
});

describe('deactivation', function () {
    it('deactivates a user and closes their sessions', function () {
        $advisor = User::factory()->create();
        $rememberToken = $advisor->remember_token;
        DB::table('sessions')->insert([
            'id' => 'sesion-de-prueba',
            'user_id' => $advisor->id,
            'payload' => '',
            'last_activity' => now()->getTimestamp(),
        ]);

        usersPage(User::factory()->admin()->create())->call('deactivate', $advisor->id);

        expect($advisor->refresh()->isActive())->toBeFalse()
            ->and($advisor->remember_token)->not->toBe($rememberToken)
            ->and(DB::table('sessions')->where('user_id', $advisor->id)->exists())->toBeFalse();
    });

    it('does not let an administrator deactivate themselves', function () {
        $admin = User::factory()->admin()->create();

        usersPage($admin)->call('deactivate', $admin->id)->assertForbidden();

        expect($admin->refresh()->isActive())->toBeTrue();
    });

    it('reactivates a deactivated user', function () {
        $deactivated = User::factory()->deactivated()->create();

        usersPage(User::factory()->admin()->create())->call('reactivate', $deactivated->id);

        expect($deactivated->refresh()->isActive())->toBeTrue();
    });
});
