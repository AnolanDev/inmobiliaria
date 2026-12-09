<?php

namespace Tests;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Abort before touching data if the suite is not pointed at a test database
 * (for example, when .env.testing is missing and .env is used instead).
 */
trait GuardsTestDatabase
{
    protected function ensureTestDatabase(): void
    {
        $database = DB::connection()->getDatabaseName();

        if (DB::getDefaultConnection() !== 'mysql' || preg_match('/_test(_hook)?$/', $database) !== 1) {
            throw new RuntimeException(
                "Tests must run on the 'mysql' connection against a *_test or *_test_hook database; got [".DB::getDefaultConnection()."] {$database}."
            );
        }
    }
}
