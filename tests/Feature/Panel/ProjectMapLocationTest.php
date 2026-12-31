<?php

use App\Models\Municipality;
use App\Models\Project;
use App\Models\User;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

function mapSection(User $actor, Project $project): Testable
{
    return Livewire::actingAs($actor)->test('projects.map-location', ['project' => $project]);
}

it('saves the point, rounded to 7 decimals', function () {
    $project = Project::factory()->create();

    mapSection(User::factory()->editor()->create(), $project)
        ->set('latitude', '6.25184123456')
        ->set('longitude', '-75.56359123456')
        ->call('save')
        ->assertHasNoErrors();

    $project->refresh();

    expect($project->latitude)->toBe(6.2518412)
        ->and($project->longitude)->toBe(-75.5635912);
});

it('requires both coordinates, within range', function (string $latitude, string $longitude, string $field) {
    $project = Project::factory()->create();

    mapSection(User::factory()->editor()->create(), $project)
        ->set('latitude', $latitude)
        ->set('longitude', $longitude)
        ->call('save')
        ->assertHasErrors($field);

    expect($project->fresh()?->hasMapLocation())->toBeFalse();
})->with([
    'latitude only' => ['6.25', '', 'longitude'],
    'longitude only' => ['', '-75.56', 'latitude'],
    'latitude out of range' => ['91', '-75.56', 'latitude'],
    'longitude out of range' => ['6.25', '-181', 'longitude'],
    'not a number' => ['seis', '-75.56', 'latitude'],
]);

it('removes the point', function () {
    $project = Project::factory()->create(['latitude' => 6.25, 'longitude' => -75.56]);

    mapSection(User::factory()->editor()->create(), $project)->call('clear');

    expect($project->fresh()?->hasMapLocation())->toBeFalse();
});

it('opens on the project, else its municipality, else the whole country', function () {
    $municipality = Municipality::factory()->create(['latitude' => '5.0700000', 'longitude' => '-75.5200000']);
    $editor = User::factory()->editor()->create();

    $marked = Project::factory()->for($municipality)->create(['latitude' => 5.06, 'longitude' => -75.51]);
    $unmarked = Project::factory()->for($municipality)->create();
    $nowhere = Project::factory()->for(Municipality::factory()->create(['latitude' => null, 'longitude' => null]))->create();

    expect(mapSection($editor, $marked)->instance()->initialView()['center'])->toBe([5.06, -75.51])
        ->and(mapSection($editor, $unmarked)->instance()->initialView())->toBe(['center' => [5.07, -75.52], 'zoom' => 13])
        ->and(mapSection($editor, $nowhere)->instance()->initialView())->toBe(['center' => [4.5709, -74.2973], 'zoom' => 6]);
});

it('forbids advisors every change', function (string $action) {
    $project = Project::factory()->create(['latitude' => 6.25, 'longitude' => -75.56]);

    mapSection(User::factory()->advisor()->create(), $project)
        ->set('latitude', '1')
        ->set('longitude', '1')
        ->call($action)
        ->assertForbidden();

    expect($project->fresh()?->latitude)->toBe(6.25);
})->with(['save', 'clear']);

it('shows the map to advisors without the form', function () {
    mapSection(User::factory()->advisor()->create(), Project::factory()->create())
        ->assertOk()
        ->assertSee('data-test="project-map"', escape: false)
        ->assertDontSee(__('Save location'));
});
