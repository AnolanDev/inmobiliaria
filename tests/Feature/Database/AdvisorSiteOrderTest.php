<?php

use App\Models\Advisor;
use App\Models\SiteSetting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;

/*
 * E5d in the database: at most three featured advisors (a slot from 1 to 3,
 * unique), the data step of the migration run on its own (the tests work
 * on a schema that is already migrated), and the company's social networks,
 * which the database accepts only as https addresses. All of it also
 * against writes that skip the application.
 */

function advisorsOrderMigration(): Migration
{
    /** @var Migration|null $loaded */
    static $loaded = null;

    return $loaded ??= require database_path('migrations/2026_12_13_030000_add_site_order_and_featured_to_advisors.php');
}

it('keeps at most three featured advisors: one per slot, from 1 to 3', function () {
    Advisor::query()->update(['featured_slot' => null]);
    $first = Advisor::factory()->create(['featured_slot' => 1]);
    $other = Advisor::factory()->create();

    expect(fn () => $other->forceFill(['featured_slot' => 4])->save())->toThrow(QueryException::class, 'advisors_featured_slot_valid')
        ->and(fn () => $other->forceFill(['featured_slot' => 0])->save())->toThrow(QueryException::class, 'advisors_featured_slot_valid')
        ->and(fn () => $other->forceFill(['featured_slot' => 1])->save())->toThrow(UniqueConstraintViolationException::class)
        ->and($first->fresh()?->featured_slot)->toBe(1)
        ->and($other->fresh()?->featured_slot)->toBeNull();
});

it('numbers the advisors as the site ordered them before: the typed number, then the name, then the id', function () {
    Advisor::query()->update(['sort_order' => 9_000]);
    $later = Advisor::factory()->create(['name' => 'Ana Inventada', 'sort_order' => 5, 'updated_at' => now()->subMonth()]);
    $byName = Advisor::factory()->create(['name' => 'Beto Inventado', 'sort_order' => 0]);
    $firstOfTwins = Advisor::factory()->create(['name' => 'Ana Inventada', 'sort_order' => 0]);
    $secondOfTwins = Advisor::factory()->create(['name' => 'Ana Inventada', 'sort_order' => 0]);
    $before = $later->fresh()?->updated_at?->toDateTimeString();

    advisorsOrderMigration()->numberAdvisors();

    $order = fn (Advisor $advisor): int => (int) $advisor->fresh()?->sort_order;

    expect([$order($firstOfTwins), $order($secondOfTwins), $order($byName), $order($later)])->toBe([1, 2, 3, 4])
        ->and(Advisor::query()->distinct()->count('sort_order'))->toBe(Advisor::query()->count())
        ->and($later->fresh()?->updated_at?->toDateTimeString())->toBe($before);
});

it('accepts the company\'s networks only as https addresses', function (string $column) {
    expect(fn () => SiteSetting::query()->whereKey(SiteSetting::ID)->update([$column => 'http://www.example.com/inventada']))
        ->toThrow(QueryException::class, 'site_settings_'.$column.'_https');

    SiteSetting::query()->whereKey(SiteSetting::ID)->update([$column => 'https://www.example.com/inventada']);

    expect(SiteSetting::query()->whereKey(SiteSetting::ID)->value($column))->toBe('https://www.example.com/inventada');
})->with(array_values(SiteSetting::SOCIAL_COLUMNS));
