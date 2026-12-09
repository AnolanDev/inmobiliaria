<?php

use App\Actions\Leads\AddLeadNote;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;

/*
 * Retention of visit requests: two years from their last movement.
 */

it('deletes only the requests that have not moved for two years, with their history', function () {
    $old = Lead::factory()->create(['last_activity_at' => now()->subMonths(24)->subDay()]);
    DB::table('lead_events')->insert(['lead_id' => $old->id, 'event' => 'received', 'occurred_at' => now()->subMonths(25)]);
    $recent = Lead::factory()->create(['last_activity_at' => now()->subMonths(24)->addDay()]);

    $this->artisan('leads:purge')->assertSuccessful();

    expect(Lead::query()->pluck('id')->all())->toBe([$recent->id])
        ->and(DB::table('lead_events')->where('lead_id', $old->id)->count())->toBe(0);
});

it('starts the period again with any movement', function () {
    $lead = Lead::factory()->create(['last_activity_at' => now()->subMonths(23)]);

    $this->travel(2)->months();
    app(AddLeadNote::class)->handle(User::factory()->admin()->create(), $lead, 'Volvió a escribir.');
    $this->travel(20)->months();
    $this->artisan('leads:purge')->assertSuccessful();

    expect(Lead::query()->whereKey($lead->id)->exists())->toBeTrue();
});

it('runs daily at 03:00 in Bogotá, and the queue every minute without a permanent worker', function () {
    $events = collect(app(Schedule::class)->events());
    $purge = $events->first(fn (Event $event): bool => str_contains((string) $event->command, 'leads:purge'));
    $queue = $events->first(fn (Event $event): bool => str_contains((string) $event->command, 'queue:work'));

    expect($purge?->expression)->toBe('0 3 * * *')
        ->and($purge?->timezone)->toBe('America/Bogota')
        ->and($purge?->withoutOverlapping)->toBeTrue()
        ->and($queue?->expression)->toBe('* * * * *')
        ->and((string) $queue?->command)->toContain('--stop-when-empty')->toContain('--max-time=50')
        ->and($queue?->withoutOverlapping)->toBeTrue()
        ->and($queue?->expiresAt)->toBe(5);
});
