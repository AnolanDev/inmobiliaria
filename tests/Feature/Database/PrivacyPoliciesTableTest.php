<?php

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/*
 * The database keeps the privacy policy rules even for writes that skip the
 * application (phpMyAdmin): a published version never changes nor goes
 * away, there is one draft at a time and a published version has a text
 * and someone who published it.
 */

/**
 * @param  array<string, mixed>  $values
 */
function insertPolicy(array $values = []): int
{
    return DB::table('privacy_policies')->insertGetId([
        'version' => 7001,
        'body' => 'Texto inventado.',
        'created_by' => User::factory()->admin()->create()->id,
        ...$values,
    ]);
}

it('never changes nor deletes a published version', function () {
    $admin = User::factory()->admin()->create();
    $id = insertPolicy(['published_at' => now(), 'published_by' => $admin->id]);

    expect(fn () => DB::table('privacy_policies')->where('id', $id)->update(['body' => 'Otro texto']))
        ->toThrow(QueryException::class, 'privacy_policies: a published version cannot be changed')
        ->and(fn () => DB::table('privacy_policies')->where('id', $id)->update(['published_at' => null, 'published_by' => null]))
        ->toThrow(QueryException::class, 'privacy_policies: a published version cannot be changed')
        ->and(fn () => DB::table('privacy_policies')->where('id', $id)->delete())
        ->toThrow(QueryException::class, 'privacy_policies: a published version cannot be deleted')
        ->and(DB::table('privacy_policies')->where('id', $id)->value('body'))->toBe('Texto inventado.');
});

it('lets a draft be edited, published and deleted', function () {
    $admin = User::factory()->admin()->create();
    $deleted = insertPolicy();
    DB::table('privacy_policies')->where('id', $deleted)->delete();

    $published = insertPolicy(['version' => 7002]);
    DB::table('privacy_policies')->where('id', $published)->update(['body' => 'Texto corregido.']);
    DB::table('privacy_policies')->where('id', $published)->update(['published_at' => now(), 'published_by' => $admin->id]);

    expect(DB::table('privacy_policies')->where('id', $deleted)->exists())->toBeFalse()
        ->and(DB::table('privacy_policies')->where('id', $published)->value('body'))->toBe('Texto corregido.');
});

it('keeps one draft at a time and unique versions', function () {
    insertPolicy();

    expect(fn () => insertPolicy(['version' => 7002]))->toThrow(QueryException::class, 'draft_slot')
        ->and(fn () => insertPolicy(['published_at' => now(), 'published_by' => User::factory()->admin()->create()->id]))
        ->toThrow(QueryException::class, 'version');
});

it('rejects an inconsistent version with the right constraint', function (string $case, string $constraint) {
    $admin = User::factory()->admin()->create();

    $values = match ($case) {
        'published without publisher' => ['published_at' => now()],
        'publisher without date' => ['published_by' => $admin->id],
        'published without text' => ['body' => '   ', 'published_at' => now(), 'published_by' => $admin->id],
        'version zero' => ['version' => 0],
    };

    expect(fn () => insertPolicy($values))->toThrow(QueryException::class, 'CONSTRAINT `'.$constraint.'` failed');
})->with([
    ['published without publisher', 'privacy_policies_published_complete'],
    ['publisher without date', 'privacy_policies_published_complete'],
    ['published without text', 'privacy_policies_published_has_body'],
    ['version zero', 'privacy_policies_version_positive'],
]);
