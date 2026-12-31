<?php

namespace App\Support\Doctor;

use Illuminate\Database\Connection;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\DB;
use PDOException;
use Throwable;

/**
 * What app:doctor asks the database, through the application's own
 * connection and user (never the owner). Privileges are read from
 * information_schema, never with SHOW GRANTS: its output carries the
 * password hash. Tests can stand in another inspector.
 */
class DatabaseInspector
{
    /**
     * The append-only histories protected by triggers (App\Support\AppendOnlyTable).
     */
    public const APPEND_ONLY_TABLES = [
        'lead_events',
        'reservation_events',
        'reservation_extensions',
        'reservation_term_changes',
        'unit_corrections',
        'unit_events',
        'unit_price_changes',
    ];

    /**
     * The only privileges the application user may have on its database.
     */
    public const ALLOWED_PRIVILEGES = ['SELECT', 'INSERT', 'UPDATE', 'DELETE'];

    /**
     * @param  string|null  $connection  null: the default connection (tests use another one)
     */
    public function __construct(private Migrator $migrator, private ?string $connection = null) {}

    /**
     * Null when the connection works; otherwise only its SQLSTATE code,
     * never the message (it names the user and the host).
     */
    public function connectionError(): ?string
    {
        try {
            $this->db()->getPdo();

            return null;
        } catch (PDOException $exception) {
            return (string) $exception->getCode();
        } catch (Throwable) {
            return '?';
        }
    }

    public function sessionTimeZone(): string
    {
        return $this->scalar('SELECT @@session.time_zone');
    }

    public function sessionSqlMode(): string
    {
        return $this->scalar('SELECT @@session.sql_mode');
    }

    public function connectionCharset(): string
    {
        return $this->scalar('SELECT @@character_set_connection');
    }

    public function connectionCollation(): string
    {
        return $this->scalar('SELECT @@collation_connection');
    }

    /**
     * The default collation of the database: production databases are born
     * in latin1 until the owner runs ALTER DATABASE.
     */
    public function databaseCollation(): string
    {
        return $this->scalar('SELECT DEFAULT_COLLATION_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = DATABASE()');
    }

    /**
     * Migrations not yet run; all of them while the database is empty.
     */
    public function pendingMigrations(): int
    {
        $files = array_keys($this->migrator->getMigrationFiles([database_path('migrations')]));
        $ran = $this->migrator->repositoryExists() ? $this->migrator->getRepository()->getRan() : [];

        return count(array_diff($files, $ran));
    }

    /**
     * @return list<string>
     */
    public static function expectedTriggers(): array
    {
        $triggers = ['privacy_policies_published_no_delete', 'privacy_policies_published_no_update'];

        foreach (self::APPEND_ONLY_TABLES as $table) {
            $triggers[] = $table.'_no_delete';
            $triggers[] = $table.'_no_update';
        }

        sort($triggers);

        return $triggers;
    }

    /**
     * @return list<string>
     */
    public function triggers(): array
    {
        return array_values($this->db()->table('information_schema.TRIGGERS')
            ->whereRaw('TRIGGER_SCHEMA = DATABASE()')
            ->orderBy('TRIGGER_NAME')
            ->pluck('TRIGGER_NAME')
            ->map(fn (mixed $name): string => is_scalar($name) ? (string) $name : '')
            ->all());
    }

    /**
     * Privileges of the application user beyond SELECT, INSERT, UPDATE and
     * DELETE: global ones, on its database (a grant's schema is a LIKE
     * pattern) or on one of its tables. information_schema shows only the
     * current user's own privileges.
     *
     * @return list<string>
     */
    public function extraPrivileges(): array
    {
        $privileges = $this->db()->table('information_schema.USER_PRIVILEGES')->where('PRIVILEGE_TYPE', '<>', 'USAGE')->pluck('PRIVILEGE_TYPE')
            ->merge($this->db()->table('information_schema.SCHEMA_PRIVILEGES')->whereRaw('DATABASE() LIKE TABLE_SCHEMA')->pluck('PRIVILEGE_TYPE'))
            ->merge($this->db()->table('information_schema.TABLE_PRIVILEGES')->whereRaw('TABLE_SCHEMA = DATABASE()')->pluck('PRIVILEGE_TYPE'))
            ->map(fn (mixed $privilege): string => is_scalar($privilege) ? strtoupper((string) $privilege) : '')
            ->all();

        $extra = array_values(array_unique(array_diff($privileges, self::ALLOWED_PRIVILEGES)));
        sort($extra);

        return $extra;
    }

    public function failedJobs(): int
    {
        return $this->db()->table('failed_jobs')->count();
    }

    /**
     * Queued jobs that have been waiting longer than the given minutes.
     */
    public function staleJobs(int $minutes): int
    {
        return $this->db()->table('jobs')->where('available_at', '<', now()->subMinutes($minutes)->getTimestamp())->count();
    }

    /**
     * Whether the owner's password is in the configuration (DB_OWNER_PASSWORD,
     * or a DB_OWNER_URL that may carry it, in .env): the deployment asks for it while migrating, and a cached
     * configuration would keep it. Read only, never used to connect.
     */
    public function ownerPasswordConfigured(): bool
    {
        return filled(config('database.connections.mysql_owner.password'))
            || filled(config('database.connections.mysql_owner.url'));
    }

    private function db(): Connection
    {
        return DB::connection($this->connection);
    }

    private function scalar(string $query): string
    {
        $value = $this->db()->scalar($query);

        return is_scalar($value) ? (string) $value : '';
    }
}
