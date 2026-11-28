<?php

namespace Tests;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Laravel\Fortify\Features;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /*
     * Tests run as the application database user, which cannot run DDL.
     * The schema is migrated beforehand with the owner connection (see the
     * "test" script in composer.json; never from here) and every
     * test runs inside a transaction that is rolled back afterwards.
     */
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ensureTestDatabase();
    }

    /**
     * Abort before touching data if the suite is not pointed at a test database
     * (for example, when .env.testing is missing and .env is used instead).
     */
    private function ensureTestDatabase(): void
    {
        $database = DB::connection()->getDatabaseName();

        if (DB::getDefaultConnection() !== 'mysql' || preg_match('/_test(_hook)?$/', $database) !== 1) {
            throw new RuntimeException(
                "Tests must run on the 'mysql' connection against a *_test or *_test_hook database; got [".DB::getDefaultConnection()."] {$database}."
            );
        }
    }

    /**
     * These Fortify features are part of the product: if one is turned off,
     * its tests must fail loudly instead of being skipped silently.
     */
    protected function requireFortifyFeature(string $feature): void
    {
        $this->assertTrue(
            Features::enabled($feature),
            "Fortify feature [{$feature}] must be enabled; its tests fail instead of skipping."
        );
    }
}
