<?php

use App\Models\Advisor;
use App\Models\Project;
use App\Models\User;

/*
 * Advisor::forPublicSite() is the only way the public site reads advisors:
 * a profile that is not public never comes out, nor does its contact data.
 */

it('returns only public advisors, in display order', function () {
    $second = Advisor::factory()->public()->create(['name' => 'Beatriz Inventada', 'sort_order' => 2]);
    $first = Advisor::factory()->public()->create(['name' => 'Carlos Inventado', 'sort_order' => 1]);
    Advisor::factory()->create(['name' => 'Privado Inventado']);

    expect(Advisor::forPublicSite()->pluck('id')->all())->toBe([$first->id, $second->id]);
});

it('never leaks a private advisor of the project, nor their contact data', function () {
    $project = Project::factory()->create();
    $public = Advisor::factory()->public()->create();
    $private = Advisor::factory()->create([
        'email' => 'privado.inventado@example.com',
        'phone' => '+573005559999',
        'whatsapp' => '+573005558888',
        'social_links' => ['instagram' => 'https://www.instagram.com/privado.inventado/'],
    ]);
    $project->advisors()->attach([$public->id, $private->id]);
    Advisor::factory()->public()->create();

    $result = Advisor::forPublicSite($project)->get();
    $serialized = $result->toJson();

    expect($result->pluck('id')->all())->toBe([$public->id])
        ->and($serialized)->not->toContain('privado.inventado')
        ->and($serialized)->not->toContain('5559999')
        ->and($serialized)->not->toContain('5558888');
});

it('leaves out the panel account and the authorization record', function () {
    Advisor::factory()->public()->create([
        'user_id' => User::factory()->advisor()->create()->id,
        'legacy_id' => 77,
    ]);

    expect(array_keys(Advisor::forPublicSite()->sole()->getAttributes()))->toEqualCanonicalizing(Advisor::PUBLIC_COLUMNS);
});

it('follows the order chosen for the project, not the general one', function () {
    $project = Project::factory()->create();
    $generallyFirst = Advisor::factory()->public()->create(['sort_order' => 1]);
    $generallyLast = Advisor::factory()->public()->create(['sort_order' => 9]);
    $project->advisors()->attach([
        $generallyFirst->id => ['sort_order' => 2],
        $generallyLast->id => ['sort_order' => 1],
    ]);

    $result = Advisor::forPublicSite($project)->get();

    expect($result->pluck('id')->all())->toBe([$generallyLast->id, $generallyFirst->id])
        ->and(array_keys($result->first()->getAttributes()))->toEqualCanonicalizing(Advisor::PUBLIC_COLUMNS);
});
