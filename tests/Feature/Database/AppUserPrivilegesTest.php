<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Symfony\Component\Finder\SplFileInfo;

/*
 * Guards for the database split: the suite must run as the application user,
 * which may only read and write rows. Any extra privilege fails here.
 */

it('runs as a user limited to SELECT, INSERT, UPDATE and DELETE', function () {
    $database = DB::connection()->getDatabaseName();

    // MariaDB adds the password hash to the USAGE line ("IDENTIFIED BY
    // PASSWORD '*...'" or "IDENTIFIED VIA plugin USING '...'"). Strip it
    // before comparing, so a failure message never prints it.
    $grants = collect(DB::select('SHOW GRANTS'))
        ->map(fn (object $row): string => (string) array_values((array) $row)[0])
        ->map(fn (string $grant): string => (string) preg_replace('/ IDENTIFIED (?:BY PASSWORD|VIA) .*?(?= WITH |$)/', '', $grant));

    // Plus read-only access to the invented copy of the previous website's
    // database that the import tests read (E7-2), and nothing more there.
    $unexpected = $grants->reject(fn (string $grant): bool => str_starts_with($grant, 'GRANT USAGE ON *.* TO ')
        || preg_match('/^GRANT SELECT, INSERT, UPDATE, DELETE ON `[A-Za-z0-9_]+`\.\* TO /', $grant) === 1
        || str_starts_with($grant, 'GRANT SELECT ON `inmobiliaria_legacy_test`.* TO '));

    expect($unexpected->all())->toBe([])
        ->and($grants->contains(fn (string $grant): bool => str_contains($grant, "SELECT, INSERT, UPDATE, DELETE ON `{$database}`.*")))->toBeTrue()
        ->and($grants->implode("\n"))->not->toContain('WITH GRANT OPTION');
});

it('cannot change the schema', function () {
    // A fresh connection keeps the DDL attempt outside the test transaction.
    config(['database.connections.privilege_probe' => config('database.connections.mysql')]);

    try {
        expect(fn () => DB::connection('privilege_probe')->statement('CREATE TABLE privilege_probe (id INT)'))
            ->toThrow(Exception::class, 'CREATE command denied');
    } finally {
        DB::purge('privilege_probe');
    }
});

it('never refreshes or migrates the database from tests', function () {
    // The app user cannot run DDL, so these traits would fail (or worse,
    // succeed with an owner connection and wipe a database).
    $forbidden = '/Testing\\\\(RefreshDatabase|LazilyRefreshDatabase|DatabaseMigrations|DatabaseTruncation)\b/';

    $offenders = collect(File::allFiles(base_path('tests')))
        ->reject(fn (SplFileInfo $file): bool => $file->getRealPath() === __FILE__)
        ->filter(fn (SplFileInfo $file): bool => preg_match($forbidden, $file->getContents()) === 1)
        ->map(fn (SplFileInfo $file): string => $file->getRelativePathname())
        ->values();

    expect($offenders->all())->toBe([]);
});

it('never uses the owner connection from tests', function () {
    // The owner credentials exist locally only to migrate before the suite;
    // the suite itself must run exclusively as the application user.
    $offenders = collect(File::allFiles(base_path('tests')))
        ->reject(fn (SplFileInfo $file): bool => $file->getRealPath() === __FILE__)
        ->filter(fn (SplFileInfo $file): bool => str_contains($file->getContents(), 'mysql_owner'))
        ->map(fn (SplFileInfo $file): string => $file->getRelativePathname())
        ->values();

    expect($offenders->all())->toBe([])
        ->and(DB::getDefaultConnection())->toBe('mysql');
});
