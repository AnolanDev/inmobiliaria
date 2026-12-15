<?php

namespace Tests;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    /*
     * Tests run as the application database user, which cannot run DDL.
     * The schema is migrated beforehand with the owner connection (see the
     * "test" script in composer.json; never from here) and every
     * test runs inside a transaction that is rolled back afterwards.
     */
    use DatabaseTransactions;
    use GuardsTestDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ensureTestDatabase();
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
