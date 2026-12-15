<?php

use App\Models\Reservation;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/*
 * Advisors and administrators work with reservations; editors do not. A
 * reservation's detail and its client's personal data (Ley 1581) only the
 * owner advisor and administrators see; the owner also releases it.
 */

it('lets advisors and administrators reserve and list reservations, not editors', function (string $role, bool $allowed) {
    $user = User::factory()->{$role}()->create();

    expect(Gate::forUser($user)->allows('create', Reservation::class))->toBe($allowed)
        ->and(Gate::forUser($user)->allows('viewAny', Reservation::class))->toBe($allowed);
})->with([
    ['admin', true],
    ['advisor', true],
    ['editor', false],
]);

it('opens a reservation, shows its client\'s data and releases it only for the owner advisor and administrators', function (string $viewer, bool $allowed) {
    $reservation = Reservation::factory()->create();
    $user = match ($viewer) {
        'owner advisor' => $reservation->user,
        'owner who is now an editor' => tap($reservation->user, fn (User $owner) => $owner->forceFill(['role' => 'editor'])->save()),
        'another advisor' => User::factory()->advisor()->create(),
        'admin' => User::factory()->admin()->create(),
        'editor' => User::factory()->editor()->create(),
    };

    expect(Gate::forUser($user)->allows('view', $reservation))->toBe($allowed)
        ->and(Gate::forUser($user)->allows('viewClientData', $reservation))->toBe($allowed)
        ->and(Gate::forUser($user)->allows('release', $reservation))->toBe($allowed);
})->with([
    ['owner advisor', true],
    ['owner who is now an editor', false],
    ['another advisor', false],
    ['admin', true],
    ['editor', false],
]);

it('lets only administrators reserve for another advisor, extend, convert and change the terms', function (string $role, bool $allowed) {
    $reservation = Reservation::factory()->create();
    $user = $role === 'owner advisor' ? $reservation->user : User::factory()->{$role}()->create();

    expect(Gate::forUser($user)->allows('reserveForAnother', Reservation::class))->toBe($allowed)
        ->and(Gate::forUser($user)->allows('extend', $reservation))->toBe($allowed)
        ->and(Gate::forUser($user)->allows('convert', $reservation))->toBe($allowed)
        ->and(Gate::forUser($user)->allows('changeTerms', $reservation))->toBe($allowed);
})->with([
    ['admin', true],
    ['owner advisor', false],
    ['advisor', false],
    ['editor', false],
]);
