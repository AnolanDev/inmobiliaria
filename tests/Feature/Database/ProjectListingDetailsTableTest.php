<?php

use App\Models\Project;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/*
 * The CHECK constraints of a project's listing details (legal data,
 * brochure, masterplan) and of its services, travel times and price
 * inclusions, also against writes that skip the application.
 */

it('accepts complete listing details', function () {
    $project = Project::factory()->create();

    DB::table('projects')->where('id', $project->id)->update([
        'deed_type' => 'other',
        'deed_type_other' => 'Escritura de englobe',
        'brochure_path' => 'brochures/1/folleto.pdf',
        'brochure_kilobytes' => 300,
        'masterplan_path' => 'projects/1/masterplan/plano-web.webp',
        'masterplan_thumb_path' => 'projects/1/masterplan/plano-thumb.webp',
        'masterplan_width' => 2560,
        'masterplan_height' => 1440,
    ]);

    expect($project->fresh()?->deed_type_other)->toBe('Escritura de englobe');
});

it('rejects incomplete or invalid listing details', function (array $values) {
    $project = Project::factory()->create();

    expect(fn () => DB::table('projects')->where('id', $project->id)->update($values))->toThrow(QueryException::class);
})->with([
    'unknown deed type' => [['deed_type' => 'verbal']],
    'other deed without text' => [['deed_type' => 'other']],
    'deed text without other' => [['deed_type' => 'individual', 'deed_type_other' => 'Texto suelto']],
    'deed text without deed type' => [['deed_type_other' => 'Texto suelto']],
    'brochure without size' => [['brochure_path' => 'brochures/1/folleto.pdf']],
    'brochure size without file' => [['brochure_kilobytes' => 300]],
    'masterplan without thumbnail' => [['masterplan_path' => 'p.webp', 'masterplan_width' => 10, 'masterplan_height' => 10]],
    'masterplan without size' => [['masterplan_path' => 'p.webp', 'masterplan_thumb_path' => 't.webp']],
]);

it('accepts each service once per project, only from the list', function () {
    $project = Project::factory()->create();
    $insert = fn (string $service) => DB::table('project_services')->insert(['project_id' => $project->id, 'service' => $service]);

    $insert('water');

    expect(fn () => $insert('water'))->toThrow(QueryException::class)
        ->and(fn () => $insert('helipad'))->toThrow(QueryException::class);
});

it('keeps travel times and price inclusions within 8 positions, one per position', function (string $table, array $row) {
    $project = Project::factory()->create();
    $insert = fn (int $position) => DB::table($table)->insert(['project_id' => $project->id, 'sort_order' => $position, ...$row]);

    $insert(1);
    $insert(8);

    expect(fn () => $insert(1))->toThrow(QueryException::class)
        ->and(fn () => $insert(0))->toThrow(QueryException::class)
        ->and(fn () => $insert(9))->toThrow(QueryException::class);
})->with([
    'travel times' => ['project_travel_times', ['place' => 'Pueblo Inventado', 'minutes' => 30]],
    'price inclusions' => ['project_price_inclusions', ['label' => 'Gastos de escritura']],
]);

it('rejects a travel time outside 1 minute to 24 hours', function (int $minutes) {
    $project = Project::factory()->create();

    expect(fn () => DB::table('project_travel_times')->insert([
        'project_id' => $project->id, 'place' => 'Pueblo Inventado', 'minutes' => $minutes, 'sort_order' => 1,
    ]))->toThrow(QueryException::class);
})->with([0, 1441]);
