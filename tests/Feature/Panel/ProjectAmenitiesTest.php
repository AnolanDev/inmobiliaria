<?php

use App\Enums\AmenityStatus;
use App\Models\Amenity;
use App\Models\Project;
use App\Models\User;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

function amenitiesSection(User $actor, Project $project): Testable
{
    return Livewire::actingAs($actor)->test('projects.amenities', ['project' => $project]);
}

it('lets administrators and editors choose, order and set the status of amenities', function (string $role) {
    $project = Project::factory()->create();
    $pool = Amenity::factory()->create(['name' => 'Piscina de prueba']);
    $park = Amenity::factory()->create(['name' => 'Parque de prueba']);
    $lake = Amenity::factory()->create(['name' => 'Lago de prueba']);

    amenitiesSection(User::factory()->{$role}()->create(), $project)
        ->call('startEditing')
        ->set('amenityToAdd', (string) $pool->id)->call('addChoice')
        ->set('amenityToAdd', (string) $park->id)->call('addChoice')
        ->set('amenityToAdd', (string) $lake->id)->call('addChoice')
        ->set('choices.1.status', 'under_construction')
        ->set('choices.2.status', 'planned')
        ->call('moveChoice', $lake->id, 0)
        ->call('removeChoice', $pool->id)
        ->call('save')
        ->assertHasNoErrors();

    $amenities = $project->fresh()?->amenities;

    expect($amenities?->pluck('name')->all())->toBe(['Lago de prueba', 'Parque de prueba'])
        ->and($amenities?->map(fn (Amenity $amenity) => $amenity->pivot?->status)->all())
        ->toBe([AmenityStatus::Planned, AmenityStatus::UnderConstruction]);
})->with(['admin', 'editor']);

it('shows every role the amenities with their status, "planned" said as not built yet', function (string $role) {
    $project = Project::factory()->create();
    $project->amenities()->attach([
        Amenity::factory()->create(['name' => 'Piscina de prueba'])->id => ['status' => 'ready', 'sort_order' => 1],
        Amenity::factory()->create(['name' => 'Salón de prueba'])->id => ['status' => 'planned', 'sort_order' => 2],
    ]);

    $this->actingAs(User::factory()->{$role}()->create())
        ->get(route('projects.show', $project))
        ->assertOk()
        ->assertSeeInOrder(['Piscina de prueba', __('Ready'), 'Salón de prueba', __('Planned (not built yet)')]);
})->with(['admin', 'editor', 'advisor']);

it('forbids advisors every action', function (string $action) {
    $project = Project::factory()->create();
    $amenity = Amenity::factory()->create();

    $section = amenitiesSection(User::factory()->advisor()->create(), $project)
        ->assertDontSeeHtml('data-test="choose-amenities-button"')
        ->set('amenityToAdd', (string) $amenity->id)
        ->set('choices', [['amenity_id' => $amenity->id, 'status' => 'ready']]);

    (match ($action) {
        'start editing' => $section->call('startEditing'),
        'add' => $section->call('addChoice'),
        'remove' => $section->call('removeChoice', $amenity->id),
        'move' => $section->call('moveChoice', $amenity->id, 0),
        'save' => $section->call('save'),
    })->assertForbidden();

    expect($project->amenities()->count())->toBe(0);
})->with(['start editing', 'add', 'remove', 'move', 'save']);

it('rechecks the permission on every action, even if the session changes hands', function () {
    $project = Project::factory()->create();
    $amenity = Amenity::factory()->create();

    $section = amenitiesSection(User::factory()->editor()->create(), $project)
        ->call('startEditing')
        ->set('amenityToAdd', (string) $amenity->id)->call('addChoice');

    $this->actingAs(User::factory()->advisor()->create());

    $section->call('save')->assertForbidden();

    expect($project->amenities()->count())->toBe(0);
});

it('rejects an unknown status, a repeated amenity or one that does not exist', function (array $choices) {
    $project = Project::factory()->create();

    amenitiesSection(User::factory()->editor()->create(), $project)
        ->set('choices', $choices)
        ->call('save')
        ->assertHasErrors();

    expect($project->amenities()->count())->toBe(0);
})->with([
    'unknown status' => fn () => [['amenity_id' => Amenity::factory()->create()->id, 'status' => 'rumored']],
    'repeated amenity' => function () {
        $id = Amenity::factory()->create()->id;

        return [['amenity_id' => $id, 'status' => 'ready'], ['amenity_id' => $id, 'status' => 'planned']];
    },
    'amenity that does not exist' => [[['amenity_id' => 999999999, 'status' => 'ready']]],
    'not a list' => fn () => ['first' => ['amenity_id' => Amenity::factory()->create()->id, 'status' => 'ready']],
]);

it('offers only active amenities, and keeps an inactive one the project already has', function () {
    $project = Project::factory()->create();
    $kept = Amenity::factory()->create(['name' => 'Antigua de prueba']);
    $project->amenities()->attach($kept, ['status' => 'ready', 'sort_order' => 1]);
    $kept->forceFill(['is_active' => false])->save();
    $retired = Amenity::factory()->inactive()->create(['name' => 'Retirada de prueba']);

    $section = amenitiesSection(User::factory()->editor()->create(), $project)
        ->call('startEditing')
        ->assertSee('Antigua de prueba')
        ->assertDontSee('Retirada de prueba');

    $section->set('choices', [
        ['amenity_id' => $kept->id, 'status' => 'ready'],
        ['amenity_id' => $retired->id, 'status' => 'ready'],
    ])->call('save')->assertHasErrors(['amenities']);

    expect($section->errors()->first('amenities'))->toBe(__('These amenities are no longer offered: :names.', ['names' => 'Retirada de prueba']));

    $section->set('choices', [['amenity_id' => $kept->id, 'status' => 'under_construction']])->call('save')->assertHasNoErrors();

    expect($project->fresh()?->amenities->sole()->pivot?->status)->toBe(AmenityStatus::UnderConstruction);
});

it('does not touch the amenities of other projects', function () {
    $amenity = Amenity::factory()->create();
    $other = Project::factory()->create();
    $other->amenities()->attach($amenity, ['status' => 'ready', 'sort_order' => 1]);

    amenitiesSection(User::factory()->editor()->create(), Project::factory()->create())
        ->set('choices', [])
        ->call('save')
        ->assertHasNoErrors();

    expect($other->amenities()->count())->toBe(1);
});
