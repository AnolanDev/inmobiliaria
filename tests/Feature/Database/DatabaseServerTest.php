<?php

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/*
 * Production runs MariaDB 10.11 with the server clock at -05:00, while the
 * application stores UTC. Every database session is therefore forced to
 * UTC, so dates written by PHP and dates set by the database agree.
 */

it('runs on MariaDB 10.11 with the server clock at -05:00 like production', function () {
    $server = DB::selectOne('SELECT VERSION() AS version, @@system_time_zone AS system_zone');

    expect(DB::connection()->getDriverName())->toBe('mariadb')
        ->and($server->version)->toMatch('/^10\.11\.\d+-MariaDB/')
        // Without this, the UTC checks below would pass on a UTC server even
        // if the session time zone were never set.
        ->and($server->system_zone)->toBe('-05');
});

it('forces every MariaDB connection to a UTC session', function () {
    // Read from the configuration: tests must not name the owner connection.
    $timezones = collect(config('database.connections'))
        ->filter(fn (array $connection): bool => ($connection['driver'] ?? null) === 'mariadb')
        ->map(fn (array $connection): mixed => $connection['timezone'] ?? null);

    expect($timezones)->toHaveKey('mysql')
        ->and($timezones->count())->toBeGreaterThanOrEqual(2)
        ->and($timezones->unique()->values()->all())->toBe(['+00:00']);
});

it('leaves no connection on the mysql driver', function () {
    // Covers the owner connection too without naming it: back on the mysql
    // driver, it would also escape the UTC check above.
    $mysqlDriverConnections = collect(config('database.connections'))
        ->filter(fn (array $connection): bool => ($connection['driver'] ?? null) === 'mysql')
        ->keys()
        ->all();

    expect($mysqlDriverConnections)->toBe([]);
});

it('runs the database session in UTC', function () {
    $session = DB::selectOne('SELECT @@session.time_zone AS zone, TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(), NOW()) AS offset_seconds');

    expect($session->zone)->toBe('+00:00')
        ->and((int) $session->offset_seconds)->toBe(0);
});

it('stores a date written by PHP at the same instant', function () {
    $verifiedAt = CarbonImmutable::parse('2026-06-15 12:00:00', 'UTC');

    $user = User::factory()->create(['email_verified_at' => $verifiedAt]);

    $epoch = DB::table('users')->where('id', $user->id)->value(DB::raw('UNIX_TIMESTAMP(email_verified_at)'));
    expect((int) $epoch)->toBe(1781524800);
});

it('reads a date set by the database on the same clock as PHP', function () {
    // Real clocks on purpose: the database clock cannot be frozen, so the
    // check allows a few seconds of drift (a wrong session zone is 5 hours).
    $user = User::factory()->create();

    DB::table('users')->where('id', $user->id)->update(['updated_at' => DB::raw('CURRENT_TIMESTAMP')]);

    expect(abs($user->refresh()->updated_at->diffInSeconds(now())))->toBeLessThanOrEqual(5);
});
