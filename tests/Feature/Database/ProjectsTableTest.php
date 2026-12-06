<?php

use App\Models\Municipality;
use App\Models\Project;
use App\Models\ProjectMedia;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/*
 * The CHECK constraints protect the projects table even from writes that
 * skip the application (imports, phpMyAdmin).
 */

/**
 * @param  array<string, mixed>  $overrides
 */
function insertProjectRow(array $overrides = []): void
{
    DB::table('projects')->insert(array_merge([
        'name' => 'Parcelación de Prueba',
        'slug' => 'parcelacion-de-prueba-'.fake()->unique()->numberBetween(1, 99999),
        'municipality_id' => Municipality::factory()->create()->id,
        'zone' => 'rural',
        'reservation_amount' => 2_000_000,
        'down_payment_percent' => 20,
        'down_payment_installments' => 6,
        'balance_installments' => 24,
        'reservation_days' => 8,
        'published_at' => now(),
    ], $overrides));
}

it('accepts a complete published project and an empty draft', function () {
    insertProjectRow();
    insertProjectRow([
        'municipality_id' => null,
        'zone' => null,
        'reservation_amount' => null,
        'down_payment_percent' => null,
        'down_payment_installments' => null,
        'balance_installments' => null,
        'published_at' => null,
    ]);

    expect(DB::table('projects')->count())->toBe(2);
});

it('rejects invalid rows', function (array $overrides) {
    expect(fn () => insertProjectRow($overrides))->toThrow(QueryException::class);
})->with([
    'slug with only digits' => [['slug' => '12345']],
    'unknown zone' => [['zone' => 'beach']],
    'no down payment' => [['down_payment_percent' => 0]],
    'down payment over 100 %' => [['down_payment_percent' => 101]],
    'no down payment installments' => [['down_payment_installments' => 0]],
    'no balance installments' => [['balance_installments' => 0]],
    'no reservation validity' => [['reservation_days' => 0]],
    'published without municipality' => [['municipality_id' => null]],
    'published without zone' => [['zone' => null]],
    'published without reservation amount' => [['reservation_amount' => null]],
    'published without down payment percent' => [['down_payment_percent' => null]],
    'published without down payment installments' => [['down_payment_installments' => null]],
    'published without balance installments' => [['balance_installments' => null]],
    'unknown video source' => [['video_source' => 'tiktok']],
    'video link without id' => [['video_source' => 'link', 'video_provider' => 'youtube']],
    'video link of an unknown provider' => [['video_source' => 'link', 'video_provider' => 'tiktok', 'video_external_id' => 'x8abc']],
    'uploaded video without file' => [['video_source' => 'upload']],
    'latitude without longitude' => [['latitude' => 6.25]],
    'longitude without latitude' => [['longitude' => -75.56]],
    'latitude out of range' => [['latitude' => 90.5, 'longitude' => -75.56]],
    'longitude out of range' => [['latitude' => 6.25, 'longitude' => 180.5]],
]);

it('accepts a video link, an uploaded video and a point on the map', function () {
    insertProjectRow(['video_source' => 'link', 'video_provider' => 'vimeo', 'video_external_id' => '123456789/abcdef12']);
    insertProjectRow(['video_source' => 'upload', 'video_path' => 'projects/1/video/recorrido.mp4', 'latitude' => -4.2, 'longitude' => -69.94]);

    expect(DB::table('projects')->count())->toBe(2);
});

it('allows a single cover photo per project', function () {
    $project = Project::factory()->create();
    ProjectMedia::factory()->for($project)->cover()->create();
    ProjectMedia::factory()->for($project)->create();

    expect(fn () => ProjectMedia::factory()->for($project)->cover()->create())->toThrow(QueryException::class)
        ->and(ProjectMedia::factory()->cover()->create()->is_cover)->toBeTrue();
});

it('rejects a repeated slug', function () {
    insertProjectRow(['slug' => 'mismo-slug']);

    expect(fn () => insertProjectRow(['slug' => 'mismo-slug']))->toThrow(QueryException::class);
});
