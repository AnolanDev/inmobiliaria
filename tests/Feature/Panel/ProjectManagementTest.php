<?php

use App\Models\Amenity;
use App\Models\Country;
use App\Models\Department;
use App\Models\Municipality;
use App\Models\Project;
use App\Models\User;
use App\Support\Format;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

function projectForm(User $actor, ?Project $project = null): Testable
{
    return Livewire::actingAs($actor)->test('pages::panel.projects.form', $project === null ? [] : ['project' => $project]);
}

function projectPage(User $actor, Project $project): Testable
{
    return Livewire::actingAs($actor)->test('pages::panel.projects.show', ['project' => $project]);
}

/**
 * Fills the form with a complete, invented project located in $municipality.
 *
 * @param  array<string, string>  $overrides
 */
function fillProjectForm(Testable $form, Municipality $municipality, array $overrides = []): Testable
{
    $form->set('country_id', (string) $municipality->department->country_id)
        ->set('department_id', (string) $municipality->department_id);

    $values = array_merge([
        'name' => 'Parcelación Los Guayacanes',
        'municipality_id' => (string) $municipality->id,
        'zone' => 'rural',
        'description' => 'Lotes campestres con **vista al valle**.',
        'reservation_amount' => '5.000.000',
        'down_payment_percent' => '30',
        'down_payment_installments' => '6',
        'balance_installments' => '36',
    ], $overrides);

    foreach ($values as $property => $value) {
        $form->set($property, $value);
    }

    return $form;
}

/**
 * The project's amenities as saved: name and status, in the project's order.
 *
 * @return list<array{0: string, 1: string}>
 */
function projectFormSavedAmenities(Project $project): array
{
    return $project->amenities()->get()
        ->map(fn (Amenity $amenity): array => [$amenity->name, (string) $amenity->pivot?->status->value])
        ->all();
}

describe('access', function () {
    it('sends guests to the login page', function (string $route, bool $needsProject) {
        $parameters = $needsProject ? ['project' => Project::factory()->create()] : [];

        $this->get(route($route, $parameters))->assertRedirect(route('login'));
    })->with([
        'list' => ['projects.index', false],
        'create' => ['projects.create', false],
        'show' => ['projects.show', true],
        'edit' => ['projects.edit', true],
    ]);

    it('lets every role see the list and a project', function (string $role) {
        $project = Project::factory()->create(['name' => 'Parcelación Inventada']);
        $user = User::factory()->{$role}()->create();

        $this->actingAs($user)->get(route('projects.index'))->assertOk()->assertSee('Parcelación Inventada');
        $this->actingAs($user)->get(route('projects.show', $project))->assertOk()->assertSee('Parcelación Inventada');
    })->with(['admin', 'editor', 'advisor']);

    it('lets administrators and editors open the create and edit pages', function (string $role) {
        $project = Project::factory()->create();
        $user = User::factory()->{$role}()->create();

        $this->actingAs($user)->get(route('projects.create'))->assertOk();
        $this->actingAs($user)->get(route('projects.edit', $project))->assertOk();
    })->with(['admin', 'editor']);

    it('forbids advisors to create or edit', function () {
        $project = Project::factory()->create();
        $advisor = User::factory()->advisor()->create();

        $this->actingAs($advisor)->get(route('projects.create'))->assertForbidden();
        $this->actingAs($advisor)->get(route('projects.edit', $project))->assertForbidden();
        projectForm($advisor)->assertForbidden();
    });

    it('forbids advisors to publish or unpublish', function () {
        $advisor = User::factory()->advisor()->create();
        $draft = Project::factory()->create();
        $published = Project::factory()->published()->create();

        projectPage($advisor, $draft)->call('publish')->assertForbidden();
        projectPage($advisor, $published)->call('unpublish')->assertForbidden();

        expect($draft->fresh()?->isPublished())->toBeFalse()
            ->and($published->fresh()?->isPublished())->toBeTrue();
    });

    it('shows the management buttons only to administrators and editors', function (string $role, bool $visible) {
        $project = Project::factory()->create();
        $user = User::factory()->{$role}()->create();

        $list = $this->actingAs($user)->get(route('projects.index'));
        $page = $this->actingAs($user)->get(route('projects.show', $project));

        if ($visible) {
            $list->assertSee('data-test="new-project-button"', escape: false);
            $page->assertSee('data-test="edit-project-button"', escape: false)
                ->assertSee('data-test="publish-project-button"', escape: false);
        } else {
            $list->assertDontSee('data-test="new-project-button"', escape: false);
            $page->assertDontSee('data-test="edit-project-button"', escape: false)
                ->assertDontSee('data-test="publish-project-button"', escape: false);
        }
    })->with([
        'admin' => ['admin', true],
        'editor' => ['editor', true],
        'advisor' => ['advisor', false],
    ]);

    it('shows the projects link to every role', function (string $role) {
        $this->actingAs(User::factory()->{$role}()->create())
            ->get(route('dashboard'))
            ->assertSee('data-test="nav-projects"', escape: false);
    })->with(['admin', 'editor', 'advisor']);
});

describe('creating and editing', function () {
    it('creates a draft with its location and financing', function (string $role) {
        $municipality = Municipality::factory()->create();

        fillProjectForm(projectForm(User::factory()->{$role}()->create()), $municipality)
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('projects.show', Project::query()->sole()));

        $project = Project::query()->sole();

        expect($project->name)->toBe('Parcelación Los Guayacanes')
            ->and($project->slug)->toBe('parcelacion-los-guayacanes')
            ->and($project->municipality_id)->toBe($municipality->id)
            ->and($project->zone?->value)->toBe('rural')
            ->and($project->reservation_amount)->toBe(5_000_000)
            ->and($project->down_payment_percent)->toBe(30)
            ->and($project->down_payment_installments)->toBe(6)
            ->and($project->balance_installments)->toBe(36)
            ->and($project->reservation_days)->toBe(8)
            ->and($project->isPublished())->toBeFalse();
    })->with(['admin', 'editor']);

    it('saves a draft without financing', function () {
        fillProjectForm(projectForm(User::factory()->editor()->create()), Municipality::factory()->create(), [
            'reservation_amount' => '',
            'down_payment_percent' => '',
            'down_payment_installments' => '',
            'balance_installments' => '',
        ])->call('save')->assertHasNoErrors();

        $project = Project::query()->sole();

        expect($project->reservation_amount)->toBeNull()
            ->and($project->missingForPublication())->toBe([
                __('Reservation amount'),
                __('Down payment (%)'),
                __('Number of down payment installments'),
                __('Number of balance installments'),
                __('Cover photo'),
            ]);
    });

    it('requires a name, a zone and a municipality, even for drafts', function () {
        projectForm(User::factory()->editor()->create())
            ->call('save')
            ->assertHasErrors(['name' => 'required', 'zone' => 'required', 'municipality_id' => 'required']);

        expect(Project::query()->count())->toBe(0);
    });

    it('asks for the municipality when editing an imported draft that lacks it', function () {
        $imported = Project::factory()->incomplete()->create(['zone' => 'rural', 'legacy_id' => 41]);

        projectForm(User::factory()->editor()->create(), $imported)
            ->set('name', 'Nombre Corregido')
            ->call('save')
            ->assertHasErrors(['municipality_id' => 'required']);

        expect($imported->fresh()?->name)->not->toBe('Nombre Corregido');
    });

    it('accepts the reservation amount with or without thousands separators', function (string $amount, int $stored) {
        fillProjectForm(projectForm(User::factory()->editor()->create()), Municipality::factory()->create(), [
            'reservation_amount' => $amount,
        ])->call('save')->assertHasNoErrors();

        expect(Project::query()->sole()->reservation_amount)->toBe($stored);
    })->with([
        'with dots' => ['5.000.000', 5_000_000],
        'plain' => ['5000000', 5_000_000],
        'small' => ['800', 800],
    ]);

    it('rejects reservation amounts that are not whole pesos', function (string $amount) {
        fillProjectForm(projectForm(User::factory()->editor()->create()), Municipality::factory()->create(), [
            'reservation_amount' => $amount,
        ])->call('save')->assertHasErrors(['reservation_amount' => 'regex']);
    })->with(['5.000.000,50', '5,000,000', '5.00.000', '-500000', 'cinco millones', '1234567890123']);

    it('keeps financing within its limits', function (string $field, string $value, bool $valid) {
        $form = fillProjectForm(projectForm(User::factory()->editor()->create()), Municipality::factory()->create(), [
            $field => $value,
        ])->call('save');

        $valid ? $form->assertHasNoErrors() : $form->assertHasErrors([$field]);
    })->with([
        'down payment 0 %' => ['down_payment_percent', '0', false],
        'down payment 1 %' => ['down_payment_percent', '1', true],
        'down payment 100 %' => ['down_payment_percent', '100', true],
        'down payment over 100 %' => ['down_payment_percent', '101', false],
        'negative down payment' => ['down_payment_percent', '-1', false],
        'a single down payment' => ['down_payment_installments', '1', true],
        'no down payment installments' => ['down_payment_installments', '0', false],
        'a single balance payment' => ['balance_installments', '1', true],
        'no balance installments' => ['balance_installments', '0', false],
        'decimal installments' => ['balance_installments', '1.5', false],
    ]);

    it('stores the longest description allowed, even with four-byte characters', function () {
        $form = projectForm(User::factory()->editor()->create());

        fillProjectForm($form, Municipality::factory()->create(), ['description' => str_repeat('🏡', 16_000)])
            ->call('save')
            ->assertHasNoErrors();

        expect(mb_strlen((string) Project::query()->sole()->description))->toBe(16_000);

        fillProjectForm($form, Municipality::factory()->create(), ['description' => str_repeat('a', 16_001)])
            ->call('save')
            ->assertHasErrors(['description' => 'max']);
    });

    it('fills the form when editing and keeps the slug after a rename', function () {
        $project = Project::factory()->create(['reservation_amount' => 12_500_000]);
        $originalSlug = $project->slug;

        projectForm(User::factory()->editor()->create(), $project)
            ->assertSet('name', $project->name)
            ->assertSet('reservation_amount', '12.500.000')
            ->assertSet('department_id', (string) $project->municipality?->department_id)
            ->set('name', 'Un Nombre Totalmente Nuevo')
            ->call('save')
            ->assertHasNoErrors();

        expect($project->fresh()?->name)->toBe('Un Nombre Totalmente Nuevo')
            ->and($project->fresh()?->slug)->toBe($originalSlug);
    });

    it('does not let a published project lose its location or financing', function (string $field) {
        $project = Project::factory()->published()->create();

        projectForm(User::factory()->editor()->create(), $project)
            ->set($field, '')
            ->call('save')
            ->assertHasErrors([$field => 'required']);

        expect($project->fresh()?->missingForPublication())->toBe([]);
    })->with([
        'municipality_id',
        'reservation_amount',
        'down_payment_percent',
        'down_payment_installments',
        'balance_installments',
    ]);
});

describe('internal rules', function () {
    it('shows them to administrators, with eight days by default', function () {
        projectForm(User::factory()->admin()->create())
            ->assertSet('reservation_days', '8')
            ->assertSeeHtml('data-test="internal-rules"')
            ->assertSee(__('Reservation validity (days)'));
    });

    it('hides them from editors, without sending the value', function () {
        $project = Project::factory()->create(['reservation_days' => 12]);

        projectForm(User::factory()->editor()->create(), $project)
            ->assertSet('reservation_days', '')
            ->assertDontSeeHtml('data-test="internal-rules"')
            ->assertDontSee(__('Reservation validity (days)'));
    });

    it('lets administrators change the validity', function (string $days, bool $valid) {
        $project = Project::factory()->create();

        $form = projectForm(User::factory()->admin()->create(), $project)
            ->set('reservation_days', $days)
            ->call('save');

        if ($valid) {
            $form->assertHasNoErrors();
            expect($project->fresh()?->reservation_days)->toBe((int) $days);
        } else {
            $form->assertHasErrors(['reservation_days']);
            expect($project->fresh()?->reservation_days)->toBe(Project::DEFAULT_RESERVATION_DAYS);
        }
    })->with([
        'fifteen days' => ['15', true],
        'one day' => ['1', true],
        'no days' => ['0', false],
        'empty' => ['', false],
    ]);

    it('ignores a validity sent by an editor', function () {
        $editor = User::factory()->editor()->create();
        $project = Project::factory()->create(['reservation_days' => 12]);

        projectForm($editor, $project)->set('reservation_days', '30')->call('save')->assertHasNoErrors();
        fillProjectForm(projectForm($editor), Municipality::factory()->create(), ['name' => 'Proyecto Nuevo'])
            ->set('reservation_days', '30')
            ->call('save')
            ->assertHasNoErrors();

        expect($project->fresh()?->reservation_days)->toBe(12)
            ->and(Project::query()->where('name', 'Proyecto Nuevo')->sole()->reservation_days)->toBe(Project::DEFAULT_RESERVATION_DAYS);
    });

    it('lets administrators set and clear the reference value per m²', function (string $typed, ?int $stored, bool $valid) {
        $project = Project::factory()->create(['reference_price_per_m2' => 300_000]);

        $form = projectForm(User::factory()->admin()->create(), $project)
            ->assertSet('reference_price_per_m2', '300.000')
            ->set('reference_price_per_m2', $typed)
            ->call('save');

        if ($valid) {
            $form->assertHasNoErrors();
            expect($project->fresh()?->reference_price_per_m2)->toBe($stored);
        } else {
            $form->assertHasErrors(['reference_price_per_m2']);
            expect($project->fresh()?->reference_price_per_m2)->toBe(300_000);
        }
    })->with([
        'with thousands dots' => ['350.000', 350_000, true],
        'without dots' => ['350000', 350_000, true],
        'cleared' => ['', null, true],
        'under $ 1.000' => ['999', null, false],
        'with decimals' => ['350.000,50', null, false],
        'letters' => ['mucho', null, false],
    ]);

    it('ignores a reference value sent by an editor', function () {
        $project = Project::factory()->create(['reference_price_per_m2' => 300_000]);

        projectForm(User::factory()->editor()->create(), $project)
            ->assertSet('reference_price_per_m2', '300.000')
            ->set('reference_price_per_m2', '1.000')
            ->call('save')
            ->assertHasNoErrors();

        expect($project->fresh()?->reference_price_per_m2)->toBe(300_000);
    });

    it('shows them on the project page only to administrators', function (string $role, bool $visible) {
        $response = $this->actingAs(User::factory()->{$role}()->create())
            ->get(route('projects.show', Project::factory()->create()));

        $visible
            ? $response->assertSee('data-test="internal-rules"', escape: false)
            : $response->assertDontSee('data-test="internal-rules"', escape: false)
                ->assertDontSee(__('Reservation validity (days)'));
    })->with([
        'admin' => ['admin', true],
        'editor' => ['editor', false],
        'advisor' => ['advisor', false],
    ]);
});

describe('sale terms', function () {
    it('no longer previews a plan in the project form: it is calculated on each unit', function () {
        $form = projectForm(User::factory()->admin()->create(), Project::factory()->create())
            ->assertSeeHtml('data-test="sale-terms"')
            ->assertDontSeeHtml('data-test="plan-preview"');

        expect(array_key_exists('example_price', get_object_vars($form->instance())))->toBeFalse();
    });

    it('shows the reference value per m² to every role on the project page', function (string $role) {
        $project = Project::factory()->create(['reference_price_per_m2' => 350_000]);

        $this->actingAs(User::factory()->{$role}()->create())
            ->get(route('projects.show', $project))
            ->assertOk()
            ->assertSee(__('Reference value per m²'))
            ->assertSee(Format::money(350_000));
    })->with(['admin', 'editor', 'advisor']);

    it('shows the reference value to editors as read only', function () {
        $project = Project::factory()->create(['reference_price_per_m2' => 350_000]);

        $html = projectForm(User::factory()->editor()->create(), $project)
            ->assertSet('reference_price_per_m2', '350.000')
            ->html();

        expect($html)->toMatch('/<input[^>]*readonly[^>]*data-test="reference-price-input"|<input[^>]*data-test="reference-price-input"[^>]*readonly/')
            ->and($html)->not->toContain('wire:model="reference_price_per_m2"');
    });
});

describe('slugs', function () {
    it('adds a number when the name is already taken', function () {
        $editor = User::factory()->editor()->create();

        $municipality = Municipality::factory()->create();

        foreach ([1, 2, 3] as $ignored) {
            fillProjectForm(projectForm($editor), $municipality, ['name' => 'Mirador del Río'])->call('save')->assertHasNoErrors();
        }

        expect(Project::query()->orderBy('id')->pluck('slug')->all())
            ->toBe(['mirador-del-rio', 'mirador-del-rio-2', 'mirador-del-rio-3']);
    });

    it('never uses only digits', function (string $name, string $slug) {
        fillProjectForm(projectForm(User::factory()->editor()->create()), Municipality::factory()->create(), ['name' => $name])
            ->call('save')
            ->assertHasNoErrors();

        expect(Project::query()->sole()->slug)->toBe($slug);
    })->with([
        'a number' => ['2024', 'proyecto-2024'],
        'numbers and spaces' => ['15 20', 'proyecto-15-20'],
        'only symbols' => ['¡¿!?', 'proyecto'],
    ]);

    it('fits in its column even for the longest names', function (string $name) {
        $editor = User::factory()->editor()->create();
        $municipality = Municipality::factory()->create();

        foreach ([1, 2] as $ignored) {
            fillProjectForm(projectForm($editor), $municipality, ['name' => $name])->call('save')->assertHasNoErrors();
        }

        $slugs = Project::query()->orderBy('id')->pluck('slug');

        expect($slugs)->toHaveCount(2)
            ->and(strlen((string) $slugs[1]))->toBeLessThanOrEqual(255)
            ->and((string) $slugs[1])->toBe($slugs[0].'-2');
    })->with([
        'letters' => [str_repeat('a', 255)],
        'digits' => [str_repeat('7', 255)],
    ]);
});

describe('location', function () {
    it('hides the country select when there is a single country', function () {
        expect(Country::query()->count())->toBe(1);

        projectForm(User::factory()->editor()->create())
            ->assertSet('country_id', (string) Country::query()->sole()->id)
            ->assertDontSeeHtml('wire:model.live="country_id"')
            ->assertSeeHtml('wire:model.live="department_id"');
    });

    it('shows the country select when there is more than one country', function () {
        Country::factory()->create();

        projectForm(User::factory()->editor()->create())
            ->assertSet('country_id', '')
            ->assertSeeHtml('wire:model.live="country_id"');
    });

    it('lists only the departments of the country and the municipalities of the department', function () {
        $department = Department::factory()->create(['name' => 'Departamento Elegido']);
        $neighbour = Department::factory()->for($department->country)->create(['name' => 'Departamento Vecino']);
        Department::factory()->create(['name' => 'Departamento de Otro País']);
        Municipality::factory()->for($department)->create(['name' => 'Municipio Elegido']);
        Municipality::factory()->for($neighbour)->create(['name' => 'Municipio Vecino']);

        projectForm(User::factory()->editor()->create())
            ->set('country_id', (string) $department->country_id)
            ->assertSee('Departamento Elegido')
            ->assertSee('Departamento Vecino')
            ->assertDontSee('Departamento de Otro País')
            ->set('department_id', (string) $department->id)
            ->assertSee('Municipio Elegido')
            ->assertDontSee('Municipio Vecino');
    });

    it('clears the municipality when the department changes, and both when the country changes', function () {
        $municipality = Municipality::factory()->create();
        $otherDepartment = Department::factory()->for($municipality->department->country)->create();

        fillProjectForm(projectForm(User::factory()->editor()->create()), $municipality)
            ->set('department_id', (string) $otherDepartment->id)
            ->assertSet('municipality_id', '')
            ->set('municipality_id', (string) $municipality->id)
            ->set('country_id', (string) Country::factory()->create()->id)
            ->assertSet('department_id', '')
            ->assertSet('municipality_id', '');
    });

    it('rejects a municipality outside the selected department', function () {
        $municipality = Municipality::factory()->create();
        $otherDepartment = Department::factory()->for($municipality->department->country)->create();

        fillProjectForm(projectForm(User::factory()->editor()->create()), $municipality)
            ->set('department_id', (string) $otherDepartment->id)
            ->set('municipality_id', (string) $municipality->id)
            ->call('save')
            ->assertHasErrors(['municipality_id' => 'exists']);

        expect(Project::query()->count())->toBe(0);
    });
});

describe('publishing', function () {
    it('publishes a complete draft', function (string $role) {
        $project = Project::factory()->withCover()->create();

        projectPage(User::factory()->{$role}()->create(), $project)->call('publish');

        expect($project->fresh()?->isPublished())->toBeTrue()
            ->and(Project::query()->published()->pluck('id')->all())->toBe([$project->id]);
    })->with(['admin', 'editor']);

    it('does not publish without location, zone or financing', function (string $field) {
        $project = Project::factory()->withCover()->create([$field => null]);

        projectPage(User::factory()->editor()->create(), $project)->call('publish');

        expect($project->fresh()?->isPublished())->toBeFalse();
    })->with([
        'municipality_id',
        'zone',
        'reservation_amount',
        'down_payment_percent',
        'down_payment_installments',
        'balance_installments',
    ]);

    it('does not publish without a cover photo', function () {
        $project = Project::factory()->create();

        projectPage(User::factory()->editor()->create(), $project)->call('publish');

        expect($project->fresh()?->isPublished())->toBeFalse()
            ->and($project->missingForPublication())->toBe([__('Cover photo')]);
    });

    it('tells what is missing before publishing', function () {
        $project = Project::factory()->incomplete()->create();

        $this->actingAs(User::factory()->editor()->create())
            ->get(route('projects.show', $project))
            ->assertSee(__('Not ready to publish'))
            ->assertSee(__('Municipality'))
            ->assertSee(__('Number of balance installments'))
            ->assertSee(__('Cover photo'));
    });

    it('unpublishes without deleting the project', function () {
        $project = Project::factory()->published()->create();

        projectPage(User::factory()->editor()->create(), $project)->call('unpublish');

        expect($project->fresh()?->isPublished())->toBeFalse();
    });
});

describe('description', function () {
    it('renders Markdown and lets no HTML or unsafe link through', function () {
        $project = Project::factory()->create([
            'description' => "**Lotes amplios**\n\n<script>alert('inyectado')</script>\n\n<img src=x onerror=\"alert('img')\">\n\n[Ver mapa](javascript:alert('enlace'))",
        ]);

        $this->actingAs(User::factory()->advisor()->create())
            ->get(route('projects.show', $project))
            ->assertOk()
            ->assertSee('<strong>Lotes amplios</strong>', escape: false)
            ->assertSee('Ver mapa')
            ->assertDontSee("alert('inyectado')", escape: false)
            ->assertDontSee('onerror', escape: false)
            ->assertDontSee("javascript:alert('enlace')", escape: false);
    });

    it('keeps every line break of a description written one line per row', function () {
        $project = Project::factory()->create([
            'description' => "🌳 Lotes desde 1.000 m²\n💧 Agua <img src=x onerror=\"alert('img')\"> y luz\n🛣️ Vía pavimentada",
        ]);

        $this->actingAs(User::factory()->advisor()->create())
            ->get(route('projects.show', $project))
            ->assertOk()
            ->assertSee("<p>🌳 Lotes desde 1.000 m²<br>\n💧 Agua  y luz<br>\n🛣️ Vía pavimentada</p>", escape: false)
            ->assertDontSee('onerror', escape: false);
    });
});

describe('amenities in the form', function () {
    it('creates a project with its marked amenities, new ones in the catalog order', function (string $role) {
        $pool = Amenity::factory()->create(['name' => 'Piscina de prueba', 'sort_order' => 901]);
        $park = Amenity::factory()->create(['name' => 'Parque de prueba', 'sort_order' => 902]);
        Amenity::factory()->create(['name' => 'Gimnasio de prueba', 'sort_order' => 903]);

        fillProjectForm(projectForm(User::factory()->{$role}()->create()), Municipality::factory()->create())
            ->set('amenityIds', [(string) $park->id, (string) $pool->id])
            ->set("amenityStatuses.{$pool->id}", 'planned')
            ->call('save')
            ->assertHasNoErrors();

        expect(projectFormSavedAmenities(Project::query()->sole()))->toBe([
            ['Piscina de prueba', 'planned'],
            ['Parque de prueba', 'ready'],
        ]);
    })->with(['admin', 'editor']);

    it('edits them: the ones kept keep their order, a removed one goes, new ones follow in the catalog order', function () {
        $pool = Amenity::factory()->create(['name' => 'Piscina de prueba', 'sort_order' => 901]);
        $lake = Amenity::factory()->create(['name' => 'Lago de prueba', 'sort_order' => 902]);
        $park = Amenity::factory()->create(['name' => 'Parque de prueba', 'sort_order' => 903]);
        $sauna = Amenity::factory()->create(['name' => 'Sauna de prueba', 'sort_order' => 904]);
        $gym = Amenity::factory()->create(['name' => 'Gimnasio de prueba', 'sort_order' => 905]);
        $project = Project::factory()->create();
        // The project's own order is the reverse of the catalog's.
        $project->amenities()->attach([
            $park->id => ['status' => 'ready', 'sort_order' => 1],
            $sauna->id => ['status' => 'ready', 'sort_order' => 2],
            $lake->id => ['status' => 'under_construction', 'sort_order' => 3],
        ]);

        projectForm(User::factory()->editor()->create(), $project)
            ->assertSet('amenityIds', [(string) $park->id, (string) $sauna->id, (string) $lake->id])
            ->assertSet("amenityStatuses.{$lake->id}", 'under_construction')
            ->set('amenityIds', [(string) $gym->id, (string) $lake->id, (string) $park->id, (string) $pool->id])
            ->set("amenityStatuses.{$lake->id}", 'ready')
            ->set("amenityStatuses.{$gym->id}", 'planned')
            ->call('save')
            ->assertHasNoErrors();

        expect(projectFormSavedAmenities($project))->toBe([
            ['Parque de prueba', 'ready'],
            ['Lago de prueba', 'ready'],
            ['Piscina de prueba', 'ready'],
            ['Gimnasio de prueba', 'planned'],
        ]);
    });

    it('keeps an inactive amenity the project has marked, and does not offer other inactive ones', function () {
        $kept = Amenity::factory()->create(['name' => 'Antigua de prueba']);
        $retired = Amenity::factory()->inactive()->create(['name' => 'Retirada de prueba']);
        $project = Project::factory()->create();
        $project->amenities()->attach($kept, ['status' => 'ready', 'sort_order' => 1]);
        $kept->forceFill(['is_active' => false])->save();

        projectForm(User::factory()->editor()->create(), $project)
            ->assertSet('amenityIds', [(string) $kept->id])
            ->assertSee('Antigua de prueba')
            ->assertDontSee('Retirada de prueba')
            ->call('save')
            ->assertHasNoErrors();

        expect(projectFormSavedAmenities($project))->toBe([['Antigua de prueba', 'ready']])
            ->and($retired->projects()->count())->toBe(0);
    });

    it('saves nothing of the project when its amenities are refused', function () {
        $retired = Amenity::factory()->inactive()->create(['name' => 'Retirada de prueba']);
        $project = Project::factory()->create(['name' => 'Nombre original']);

        projectForm(User::factory()->editor()->create(), $project)
            ->set('name', 'Nombre cambiado')
            ->set('amenityIds', [(string) $retired->id])
            ->call('save')
            ->assertHasErrors('amenities')
            ->assertNoRedirect();

        expect($project->fresh()?->name)->toBe('Nombre original')
            ->and($project->amenities()->count())->toBe(0);
    });

    it('lets administrators add an amenity to the catalog and marks it', function () {
        $form = fillProjectForm(projectForm(User::factory()->admin()->create()), Municipality::factory()->create())
            ->assertSeeHtml('data-test="add-amenity-to-catalog-button"')
            ->call('startAddingAmenity')
            ->set('newAmenityName', '  Mirador de prueba ')
            ->set('newAmenityIcon', 'mountain')
            ->call('addAmenity')
            ->assertHasNoErrors();

        $amenity = Amenity::query()->where('name', 'Mirador de prueba')->sole();

        $form->assertSet('amenityIds', [(string) $amenity->id])
            ->assertSee('Mirador de prueba')
            ->call('save')
            ->assertHasNoErrors();

        expect($amenity->icon->value)->toBe('mountain')
            ->and($amenity->is_active)->toBeTrue()
            ->and(projectFormSavedAmenities(Project::query()->sole()))->toBe([['Mirador de prueba', 'ready']]);
    });

    it('marks the amenity with that name instead of duplicating it, regardless of case and accents', function () {
        $existing = Amenity::factory()->create(['name' => 'Piscina de prueba', 'icon' => 'waves-ladder']);

        projectForm(User::factory()->admin()->create())
            ->call('startAddingAmenity')
            ->set('newAmenityName', 'PISCINÁ DE PRUEBA')
            ->set('newAmenityIcon', 'fish')
            ->call('addAmenity')
            ->assertHasNoErrors()
            ->assertSet('amenityIds', [(string) $existing->id]);

        expect(Amenity::query()->where('name', 'Piscina de prueba')->count())->toBe(1)
            ->and($existing->fresh()?->icon->value)->toBe('waves-ladder');
    });

    it('activates again an inactive amenity with that name and marks it, keeping its icon', function () {
        $existing = Amenity::factory()->inactive()->create(['name' => 'Retirada de prueba', 'icon' => 'fish']);

        projectForm(User::factory()->admin()->create())
            ->assertDontSee('Retirada de prueba')
            ->call('startAddingAmenity')
            ->set('newAmenityName', 'retirada de prueba')
            ->set('newAmenityIcon', 'tent')
            ->call('addAmenity')
            ->assertHasNoErrors()
            ->assertSet('amenityIds', [(string) $existing->id])
            ->assertSee('Retirada de prueba');

        expect($existing->fresh()?->is_active)->toBeTrue()
            ->and($existing->fresh()?->icon->value)->toBe('fish')
            ->and(Amenity::query()->where('name', 'Retirada de prueba')->count())->toBe(1);
    });

    it('validates the new amenity on its own fields', function (string $name, string $icon, string $field) {
        $before = Amenity::query()->count();

        projectForm(User::factory()->admin()->create())
            ->set('name', 'Proyecto de prueba')
            ->call('startAddingAmenity')
            ->set('newAmenityName', $name)
            ->set('newAmenityIcon', $icon)
            ->call('addAmenity')
            ->assertHasErrors($field)
            ->assertHasNoErrors('name')
            ->assertSet('amenityIds', []);

        expect(Amenity::query()->count())->toBe($before);
    })->with([
        'empty name' => ['', 'tent', 'newAmenityName'],
        'name too long' => [str_repeat('a', 61), 'tent', 'newAmenityName'],
        'no icon' => ['Mirador de prueba', '', 'newAmenityIcon'],
        'icon off the list' => ['Mirador de prueba', 'shield-check', 'newAmenityIcon'],
    ]);

    it('lets editors mark amenities but not add them to the catalog', function () {
        $editor = User::factory()->editor()->create();
        $before = Amenity::query()->count();

        projectForm($editor)
            ->assertDontSeeHtml('data-test="add-amenity-to-catalog-button"')
            ->assertSee(__('Missing an amenity? Ask an administrator to add it.'))
            ->call('startAddingAmenity')
            ->assertForbidden();

        projectForm($editor)
            ->set('newAmenityName', 'Mirador de prueba')
            ->set('newAmenityIcon', 'mountain')
            ->call('addAmenity')
            ->assertForbidden();

        expect(Amenity::query()->count())->toBe($before);
    });
});
