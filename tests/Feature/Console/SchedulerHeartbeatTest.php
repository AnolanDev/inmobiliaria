<?php

use App\Support\SchedulerHeartbeat;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;

/*
 * The heartbeat that proves the hosting's cron runs schedule:run (app:doctor
 * reads it, E8a-2).
 */

function heartbeatEvent(): ?Event
{
    return collect(app(Schedule::class)->events())
        ->first(fn (Event $event): bool => $event->description === 'scheduler-heartbeat');
}

it('beats every minute, first, in the scheduler process (no proc_open)', function () {
    $event = heartbeatEvent();

    expect($event)->toBeInstanceOf(CallbackEvent::class)
        ->and($event?->expression)->toBe('* * * * *')
        ->and(app(Schedule::class)->events()[0])->toBe($event);
});

it('records when the scheduler last ran', function () {
    expect(SchedulerHeartbeat::last())->toBeNull();

    $this->travelTo('2026-12-27 15:04:05');
    heartbeatEvent()?->run(app());

    expect(SchedulerHeartbeat::last()?->toIso8601String())->toBe('2026-12-27T15:04:05+00:00');
});
