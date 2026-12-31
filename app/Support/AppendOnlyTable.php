<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * For migrations: makes a history table append-only with two triggers that
 * reject every UPDATE and DELETE. Permissions cannot do it: a REVOKE at
 * table level does not take away a privilege granted on the database.
 *
 * Triggers fire on row changes made by any user (also phpMyAdmin), but not
 * on cascading foreign key actions: history tables use restrict.
 */
final class AppendOnlyTable
{
    /**
     * @param  literal-string  $table  written in the migration, never taken from input
     */
    public static function protect(string $table): void
    {
        self::ensureValidName($table);

        DB::unprepared("CREATE TRIGGER `{$table}_no_update` BEFORE UPDATE ON `{$table}` FOR EACH ROW
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$table} is append-only: rows cannot be changed'");
        DB::unprepared("CREATE TRIGGER `{$table}_no_delete` BEFORE DELETE ON `{$table}` FOR EACH ROW
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$table} is append-only: rows cannot be deleted'");
    }

    /**
     * @param  literal-string  $table
     */
    public static function unprotect(string $table): void
    {
        self::ensureValidName($table);

        DB::unprepared("DROP TRIGGER IF EXISTS `{$table}_no_update`");
        DB::unprepared("DROP TRIGGER IF EXISTS `{$table}_no_delete`");
    }

    private static function ensureValidName(string $table): void
    {
        if (preg_match('/^[a-z_]{1,40}$/', $table) !== 1) {
            throw new InvalidArgumentException("Invalid table name: {$table}");
        }
    }
}
