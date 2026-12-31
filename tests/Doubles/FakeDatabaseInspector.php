<?php

namespace Tests\Doubles;

use App\Support\Doctor\DatabaseInspector;
use Illuminate\Database\QueryException;
use PDOException;

/**
 * A healthy production database, to break one thing at a time in the tests
 * of app:doctor. The real inspector is tested against the test database.
 */
class FakeDatabaseInspector extends DatabaseInspector
{
    public ?string $connectionError = null;

    public string $timeZone = '+00:00';

    public string $sqlMode = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION,ONLY_FULL_GROUP_BY';

    public string $charset = 'utf8mb4';

    public string $collation = 'utf8mb4_unicode_ci';

    public string $databaseCollation = 'utf8mb4_unicode_ci';

    public int $pending = 0;

    /** @var list<string>|null null: all the expected ones */
    public ?array $triggers = null;

    /** @var list<string> */
    public array $extraPrivileges = [];

    public int $failedJobs = 0;

    public int $staleJobs = 0;

    public bool $ownerPasswordConfigured = false;

    /** Queries fail with a message that names the user and the database, as MariaDB's do. */
    public bool $queriesFail = false;

    public function __construct()
    {
        parent::__construct(app('migrator'));
    }

    public function connectionError(): ?string
    {
        return $this->connectionError;
    }

    public function sessionTimeZone(): string
    {
        $this->failIfAsked();

        return $this->timeZone;
    }

    public function sessionSqlMode(): string
    {
        return $this->sqlMode;
    }

    public function connectionCharset(): string
    {
        return $this->charset;
    }

    public function connectionCollation(): string
    {
        return $this->collation;
    }

    public function databaseCollation(): string
    {
        return $this->databaseCollation;
    }

    public function pendingMigrations(): int
    {
        return $this->pending;
    }

    public function triggers(): array
    {
        return $this->triggers ?? self::expectedTriggers();
    }

    public function extraPrivileges(): array
    {
        return $this->extraPrivileges;
    }

    public function ownerPasswordConfigured(): bool
    {
        return $this->ownerPasswordConfigured;
    }

    public function failedJobs(): int
    {
        $this->failIfAsked();

        return $this->failedJobs;
    }

    private function failIfAsked(): void
    {
        if ($this->queriesFail) {
            throw new QueryException('mysql', 'select 1', [], new PDOException("SQLSTATE[42000]: Access denied for user 'invented_user'@'localhost' to database 'invented_account_db'"));
        }
    }

    public function staleJobs(int $minutes): int
    {
        return $this->staleJobs;
    }
}
