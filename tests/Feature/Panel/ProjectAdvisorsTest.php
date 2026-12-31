<?php

use App\Models\Advisor;
use App\Models\Project;
use App\Models\User;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

function projectAdvisors(User $actor, Project $project): Testable
{
    return Livewire::actingAs($actor)->test('projects.advisors', ['project' => $project]);
}

it('assigns the chosen advisors to the project', function (string $role) {
    $project = Project::factory()->create();
    [$kept, $added, $removed] = Advisor::factory()->count(3)->create();
    $project->advisors()->attach([$kept->id, $removed->id]);

    $component = projectAdvisors(User::factory()->{$role}()->create(), $project);

    expect($component->get('advisorIds'))->toEqualCanonicalizing([(string) $kept->id, (string) $removed->id]);

    $component->set('advisorIds', [(string) $kept->id, (string) $added->id])
        ->call('save')
        ->assertHasNoErrors();

    expect($project->advisors()->pluck('advisors.id')->sort()->values()->all())
        ->toBe(collect([$kept->id, $added->id])->sort()->values()->all());
})->with(['admin', 'editor']);

it('rejects advisors that do not exist', function () {
    $project = Project::factory()->create();

    projectAdvisors(User::factory()->editor()->create(), $project)
        ->set('advisorIds', ['999999'])
        ->call('save')
        ->assertHasErrors('advisor_ids.0');

    expect($project->advisors()->count())->toBe(0);
});

it('lets advisors see who attends the project without changing it', function () {
    $project = Project::factory()->create();
    $advisor = Advisor::factory()->create(['name' => 'Lucía Inventada']);
    $project->advisors()->attach($advisor);

    projectAdvisors(User::factory()->advisor()->create(), $project)
        ->assertSee('Lucía Inventada')
        ->assertDontSee(__('Choose advisors'))
        ->set('advisorIds', [])
        ->call('save')
        ->assertForbidden();

    expect($project->advisors()->count())->toBe(1);
});

it('saves the advisors in the order they were arranged', function () {
    $project = Project::factory()->create();
    [$first, $second, $third] = Advisor::factory()->count(3)->create();
    $project->advisors()->attach([
        $first->id => ['sort_order' => 1],
        $second->id => ['sort_order' => 2],
    ]);

    projectAdvisors(User::factory()->editor()->create(), $project)
        ->set('advisorToAdd', (string) $third->id)
        ->call('addAdvisor')
        ->call('moveAdvisor', (string) $third->id, 0)
        ->call('removeAdvisor', (string) $first->id)
        ->assertSet('advisorIds', [(string) $third->id, (string) $second->id])
        ->call('save')
        ->assertHasNoErrors();

    expect($project->advisors()->pluck('advisors.id')->all())->toBe([$third->id, $second->id])
        ->and($project->advisors()->pluck('advisor_project.sort_order')->all())->toBe([1, 2]);
});

it('reorders advisors already assigned to the project', function () {
    $project = Project::factory()->create();
    [$first, $second] = Advisor::factory()->count(2)->create();
    $project->advisors()->attach([
        $first->id => ['sort_order' => 1],
        $second->id => ['sort_order' => 2],
    ]);

    projectAdvisors(User::factory()->admin()->create(), $project)
        ->call('moveAdvisor', (string) $first->id, 1)
        ->call('save')
        ->assertHasNoErrors();

    expect($project->advisors()->pluck('advisor_project.sort_order', 'advisors.id')->all())
        ->toBe([$second->id => 1, $first->id => 2]);
});

it('discards unsaved changes when the choice is opened again', function () {
    $project = Project::factory()->create();
    $advisor = Advisor::factory()->create();
    $project->advisors()->attach($advisor->id, ['sort_order' => 1]);

    projectAdvisors(User::factory()->admin()->create(), $project)
        ->call('removeAdvisor', (string) $advisor->id)
        ->assertSet('advisorIds', [])
        ->call('startEditing')
        ->assertSet('advisorIds', [(string) $advisor->id]);
});

it('does not let advisors arrange the choice', function (string $action, bool $takesAdvisor, array $extra) {
    $project = Project::factory()->create();
    $advisor = Advisor::factory()->create();
    $project->advisors()->attach($advisor->id, ['sort_order' => 1]);
    $arguments = $takesAdvisor ? [(string) $advisor->id, ...$extra] : $extra;

    projectAdvisors(User::factory()->advisor()->create(), $project)
        ->call($action, ...$arguments)
        ->assertForbidden();
})->with([
    'open the choice' => ['startEditing', false, []],
    'add' => ['addAdvisor', false, []],
    'remove' => ['removeAdvisor', true, []],
    'move' => ['moveAdvisor', true, [0]],
]);
