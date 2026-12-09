<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

/**
 * For tests/Concurrency: no DatabaseTransactions, because two real
 * connections must see each other's committed rows and locks. Each test
 * removes the rows it creates in a finally block (and leftovers of an
 * interrupted run before starting), and never writes to append-only
 * history tables, whose rows cannot be deleted.
 */
abstract class ConcurrencyTestCase extends BaseTestCase
{
    use GuardsTestDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ensureTestDatabase();
    }
}
