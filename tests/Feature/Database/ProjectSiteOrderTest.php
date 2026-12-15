<?php

use App\Models\Project;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;

/*
 * The manual order and the featured mark of the projects (E5c-2b): the
 * database keeps at most five featured projects (a slot from 1 to 5,
 * unique), even against writes that skip the application. And the data
 * step of the two migrations, run on its own: the tests work on a schema
 * that is already migrated, and the application's user cannot alter
 * tables.
 */

function siteOrderMigration(string $name): Migration
{
    /** @var array<string, Migration> $loaded */
    static $loaded = [];

    return $loaded[$name] ??= require database_path("migrations/{$name}.php");
}

it('keeps at most five featured projects: one per slot, from 1 to 5', function () {
    Project::query()->update(['featured_slot' => null]);
    $first = Project::factory()->create(['featured_slot' => 1]);
    $other = Project::factory()->create();

    expect(fn () => $other->forceFill(['featured_slot' => 6])->save())->toThrow(QueryException::class, 'projects_featured_slot_valid')
        ->and(fn () => $other->forceFill(['featured_slot' => 0])->save())->toThrow(QueryException::class, 'projects_featured_slot_valid')
        ->and(fn () => $other->forceFill(['featured_slot' => 1])->save())->toThrow(UniqueConstraintViolationException::class)
        ->and($first->fresh()?->featured_slot)->toBe(1)
        ->and($other->fresh()?->featured_slot)->toBeNull();
});

it('numbers the projects as the site showed them before: published from the most recent, then drafts as created', function () {
    $older = Project::factory()->published()->create(['published_at' => now()->subDays(10)]);
    $firstDraft = Project::factory()->create();
    $newer = Project::factory()->published()->create(['published_at' => now()->subDay()]);
    $secondDraft = Project::factory()->create();

    siteOrderMigration('2026_12_13_010000_add_site_order_to_projects')->numberProjects();

    $order = fn (Project $project): int => (int) $project->fresh()?->sort_order;

    expect($order($newer))->toBeLessThan($order($older))
        ->and($order($older))->toBeLessThan($order($firstDraft))
        ->and($order($firstDraft))->toBeLessThan($order($secondDraft))
        ->and(Project::query()->distinct()->count('sort_order'))->toBe(Project::query()->count());
});

it('moves the featured project of the site settings to the first slot, draft or not', function (bool $published) {
    Project::query()->update(['featured_slot' => null]);
    $project = $published ? Project::factory()->published()->create() : Project::factory()->create();

    siteOrderMigration('2026_12_13_020000_move_featured_project_to_projects')->markFeatured($project->id);

    expect($project->fresh()?->featured_slot)->toBe(1);
})->with(['published' => true, 'draft' => false]);

it('marks nothing when the site settings had no featured project', function () {
    Project::query()->update(['featured_slot' => null]);
    Project::factory()->create();

    siteOrderMigration('2026_12_13_020000_move_featured_project_to_projects')->markFeatured(null);

    expect(Project::query()->whereNotNull('featured_slot')->exists())->toBeFalse();
});
