<?php

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/*
 * Production runs MariaDB 10.11 with the server clock at -05:00, an empty
 * sql_mode and latin1 as the server character set, while the application
 * stores UTC in utf8mb4. Every database session is therefore forced to UTC
 * and strict mode, and every table is created in utf8mb4_unicode_ci.
 */

it('runs on MariaDB 10.11 configured like production', function () {
    $server = DB::selectOne(
        'SELECT VERSION() AS version, @@system_time_zone AS system_zone,
                @@global.sql_mode AS sql_mode, @@global.character_set_server AS charset'
    );

    // Without these server settings, the UTC, strict mode and utf8mb4 checks
    // below would pass even if the application never set them.
    expect(DB::connection()->getDriverName())->toBe('mariadb')
        ->and($server->version)->toMatch('/^10\.11\.\d+-MariaDB/')
        ->and($server->system_zone)->toBe('-05')
        ->and($server->sql_mode)->toBe('')
        ->and($server->charset)->toBe('latin1');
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

it('enables strict mode on every MariaDB connection', function () {
    // Production runs with an empty server sql_mode, so strictness must come
    // from the connection configuration.
    $strictModes = collect(config('database.connections'))
        ->filter(fn (array $connection): bool => ($connection['driver'] ?? null) === 'mariadb')
        ->map(fn (array $connection): mixed => $connection['strict'] ?? null);

    expect($strictModes)->toHaveKey('mysql')
        ->and($strictModes->unique()->values()->all())->toBe([true]);
});

it('runs the database session in strict SQL mode', function () {
    $sqlMode = explode(',', (string) DB::selectOne('SELECT @@session.sql_mode AS mode')->mode);

    expect($sqlMode)->toContain('STRICT_TRANS_TABLES', 'ONLY_FULL_GROUP_BY');
});

it('stores every table and text column in utf8mb4_unicode_ci', function () {
    // Production's server default is latin1: tables must get utf8mb4 from the
    // connection configuration, not from the server or database default.
    $tables = DB::select(
        "SELECT TABLE_NAME AS name, TABLE_COLLATION AS collation FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'"
    );
    // MariaDB stores a json column as LONGTEXT in utf8mb4_bin with a column
    // check json_valid(`column`): that binary collation is correct for JSON.
    $wrongColumns = DB::select(
        "SELECT CONCAT(c.TABLE_NAME, '.', c.COLUMN_NAME) AS name FROM information_schema.COLUMNS c
         WHERE c.TABLE_SCHEMA = DATABASE() AND c.COLLATION_NAME IS NOT NULL
           AND c.COLLATION_NAME <> 'utf8mb4_unicode_ci'
           AND NOT (c.COLLATION_NAME = 'utf8mb4_bin' AND EXISTS (
               SELECT 1 FROM information_schema.CHECK_CONSTRAINTS k
               WHERE k.CONSTRAINT_SCHEMA = c.TABLE_SCHEMA AND k.TABLE_NAME = c.TABLE_NAME
                 AND k.CHECK_CLAUSE = CONCAT('json_valid(`', c.COLUMN_NAME, '`)')))"
    );
    $session = DB::selectOne('SELECT @@session.character_set_connection AS charset, @@session.collation_connection AS collation');

    expect($tables)->not->toBeEmpty()
        ->and(collect($tables)->reject(fn (object $table): bool => $table->collation === 'utf8mb4_unicode_ci')->pluck('name')->all())->toBe([])
        ->and(collect($wrongColumns)->pluck('name')->all())->toBe([])
        ->and($session->charset)->toBe('utf8mb4')
        ->and($session->collation)->toBe('utf8mb4_unicode_ci');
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
