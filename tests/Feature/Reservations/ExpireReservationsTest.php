<?php

use App\Enums\ReservationEventType;
use App\Enums\ReservationStatus;
use App\Models\Reservation;
use App\Models\ReservationEvent;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;

/*
 * reservations:expire marks as expired the active reservations whose
 * deadline passed, each with its system event; nothing else changes.
 */

it('expires only the active reservations past their deadline, with a system event', function () {
    $overdue = Reservation::factory()->pastDeadline()->create();
    $current = Reservation::factory()->create();
    $released = Reservation::factory()->pastDeadline()->released()->create();

    $this->artisan('reservations:expire')
        ->expectsOutputToContain('Separaciones vencidas: 1.')
        ->assertSuccessful();

    $event = ReservationEvent::query()->where('reservation_id', $overdue->id)->sole();

    expect($overdue->fresh()?->status)->toBe(ReservationStatus::Expired)
        ->and($event)
        ->event->toBe(ReservationEventType::Expired)
        ->user_id->toBeNull()
        ->note->toBe('Vencida: pasó su fecha límite.')
        ->unit_id->toBe($overdue->unit_id)
        ->and($current->fresh()?->status)->toBe(ReservationStatus::Active)
        ->and($released->fresh()?->status)->toBe(ReservationStatus::Released)
        ->and(ReservationEvent::query()->whereIn('reservation_id', [$current->id, $released->id])->count())->toBe(0);
});

it('changes nothing more when it runs again', function () {
    $overdue = Reservation::factory()->pastDeadline()->create();

    $this->artisan('reservations:expire')->assertSuccessful();
    $this->artisan('reservations:expire')->expectsOutputToContain('Separaciones vencidas: 0.')->assertSuccessful();

    expect(ReservationEvent::query()->where('reservation_id', $overdue->id)->count())->toBe(1);
});

it('expires a reservation the moment its deadline passes, not before', function () {
    $reservation = Reservation::factory()->create();

    $this->travelTo($reservation->expires_at->copy()->subSecond());
    $this->artisan('reservations:expire')->assertSuccessful();
    expect($reservation->fresh()?->status)->toBe(ReservationStatus::Active);

    $this->travelTo($reservation->expires_at);
    $this->artisan('reservations:expire')->assertSuccessful();
    expect($reservation->fresh()?->status)->toBe(ReservationStatus::Expired);
});

it('runs daily at 00:05 in Bogotá and every hour, without overlapping', function () {
    $events = collect(app(Schedule::class)->events())
        ->filter(fn (Event $event): bool => str_contains((string) $event->command, 'reservations:expire'))
        ->values();

    expect($events)->toHaveCount(2);

    $daily = $events->first(fn (Event $event): bool => $event->expression === '5 0 * * *');
    $hourly = $events->first(fn (Event $event): bool => $event->expression === '0 * * * *');

    expect($daily)->not->toBeNull()
        ->and($daily?->timezone)->toBe('America/Bogota')
        ->and($daily?->withoutOverlapping)->toBeTrue()
        ->and($hourly)->not->toBeNull()
        ->and($hourly?->withoutOverlapping)->toBeTrue();

    // 00:05 in Bogotá is 05:05 UTC: due then, not at 00:05 UTC.
    $this->travelTo('2026-06-15 05:05:00');
    expect($daily?->isDue(app()))->toBeTrue();

    $this->travelTo('2026-06-15 00:05:00');
    expect($daily?->isDue(app()))->toBeFalse();
});
