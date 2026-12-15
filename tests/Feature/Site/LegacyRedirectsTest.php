<?php

use App\Models\Project;

/*
 * The previous website's addresses (E7): a project's page (/proyectos/{id})
 * goes to the new one by legacy id while it is published; its blog is not
 * imported, so the list and any article go to the catalog, and its contact
 * address shows the new contact page (E5e). Ids and article addresses here
 * are invented.
 */

/**
 * A legacy id no project has yet.
 */
function freeLegacyId(): int
{
    return (int) Project::query()->max('legacy_id') + fake()->unique()->numberBetween(1_000, 9_000);
}

it('sends the old page of a published project to its page with a 301', function () {
    $legacyId = freeLegacyId();
    $project = catalogProject(['legacy_id' => $legacyId]);

    $this->get('/proyectos/'.$legacyId)->assertStatus(301)->assertRedirect(route('site.project', $project->slug));
    $this->get(route('site.project', $project->slug))->assertOk();
});

it('sends the old page of a project that exists unpublished to the catalog with a 302', function () {
    $legacyId = freeLegacyId();
    Project::factory()->create(['legacy_id' => $legacyId]);

    $this->get('/proyectos/'.$legacyId)->assertStatus(302)->assertRedirect(route('projects.catalog'));
});

it('answers 404 to an old project page no project came from, and to other numeric shapes', function () {
    $legacyId = freeLegacyId();
    catalogProject(['legacy_id' => $legacyId]);

    $this->get('/proyectos/'.($legacyId + 1))->assertNotFound();
    $this->get('/proyectos/0'.$legacyId)->assertNotFound();
    $this->get('/proyectos/'.$legacyId.'/algo')->assertNotFound();
    $this->get('/proyectos/1234567890123456789')->assertNotFound();
});

it('sends the blog list and any article, at any depth, to the catalog with a 301', function (string $address) {
    $this->get($address)->assertStatus(301)->assertRedirect('/proyectos');
})->with([
    'the list' => '/blog',
    'the list with a trailing slash' => '/blog/',
    'an article' => '/blog/un-articulo-inventado',
    'an article in folders' => '/blog/2024/05/un-articulo-inventado',
    'a page of the list' => '/blog?page=2',
]);

it('leaves addresses that only start like the blog alone', function (string $address) {
    $this->get($address)->assertNotFound();
})->with(['/blogger', '/bloque', '/blog-noticias']);

it('shows the new contact page at the old contact address, without a redirect', function () {
    $this->get('/contacto')->assertOk()->assertSee('data-test="breadcrumbs"', false);
});
