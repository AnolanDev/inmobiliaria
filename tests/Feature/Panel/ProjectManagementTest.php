<?php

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
            ->assertSet('reference_price_per_m2', '')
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
                ->assertDontSee(__('Reservation validity (days)'))
                ->assertDontSee(__('Reference value per m²'));
    })->with([
        'admin' => ['admin', true],
        'editor' => ['editor', false],
        'advisor' => ['advisor', false],
    ]);
});

describe('plan preview', function () {
    it('shows the plan for an example price as the terms are typed', function () {
        fillProjectForm(projectForm(User::factory()->editor()->create()), Municipality::factory()->create(), [
            'reservation_amount' => '5.000.000',
            'down_payment_percent' => '30',
            'down_payment_installments' => '6',
            'balance_installments' => '48',
        ])
            ->set('example_price', '100.000.000')
            ->assertSee(Format::money(5_000_000))
            ->assertSee(__(':count × :amount', ['count' => 6, 'amount' => Format::money(4_166_666)]))
            ->assertSee(__('The last one, :amount', ['amount' => Format::money(4_166_670)]))
            ->assertSee(Format::money(70_000_000))
            ->assertSee(__(':count × :amount', ['count' => 48, 'amount' => Format::money(1_458_333)]))
            ->assertSee(__('The last one, :amount', ['amount' => Format::money(1_458_349)]));
    });

    it('shows when the reservation covers the whole down payment', function () {
        fillProjectForm(projectForm(User::factory()->editor()->create()), Municipality::factory()->create(), [
            'reservation_amount' => '40.000.000',
            'down_payment_percent' => '30',
        ])
            ->set('example_price', '100.000.000')
            ->assertSee(__('Covered by the reservation'))
            ->assertSee(Format::money(60_000_000))
            ->assertSee(__('Includes a discount of :amount: the part of the reservation beyond the down payment.', [
                'amount' => Format::money(10_000_000),
            ]));
    });

    it('asks for valid terms instead of showing a wrong plan', function (array $overrides) {
        fillProjectForm(projectForm(User::factory()->editor()->create()), Municipality::factory()->create(), $overrides)
            ->set('example_price', $overrides['example_price'] ?? '100.000.000')
            ->assertDontSeeHtml('data-test="plan-reservation"')
            ->assertSee(__('Complete the financing terms and type an example price above the reservation to see the plan.'));
    })->with([
        'price not above the reservation' => [['example_price' => '5.000.000']],
        'price with decimals' => [['example_price' => '100.000.000,50']],
        'missing percent' => [['down_payment_percent' => '']],
        'percent over 100' => [['down_payment_percent' => '120']],
        'no balance installments' => [['balance_installments' => '0']],
    ]);

    it('never saves the example price', function () {
        fillProjectForm(projectForm(User::factory()->editor()->create()), Municipality::factory()->create())
            ->set('example_price', '100.000.000')
            ->call('save')
            ->assertHasNoErrors();

        expect(Project::query()->sole()->getAttributes())->not->toHaveKey('example_price');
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
