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
