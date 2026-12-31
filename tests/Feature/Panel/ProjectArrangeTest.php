<?php

use App\Actions\Projects\SetProjectFeatured;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/*
 * "Orden en el sitio" (administrators only): the manual order of the
 * projects on the public site, by dragging or with "Subir" and "Bajar"
 * (MoveProject), and the "Destacado" mark of the home page cover, at most
 * five (SetProjectFeatured). Every change is saved at once.
 */

function arrangePage(User $actor): Testable
{
    return Livewire::actingAs($actor)->test('pages::panel.projects.arrange');
}

/**
 * Invented projects at the head of the manual order, in the given order.
 *
 * @param  array<string, mixed>  $attributes
 * @return list<Project>
 */
function arrangedProjects(array $names, array $attributes = []): array
{
    // Whatever the database already holds goes after them.
    Project::query()->update(['sort_order' => 60_000, 'featured_slot' => null]);

    return array_map(
        fn (string $name, int $index): Project => Project::factory()->create(['name' => $name, 'sort_order' => $index + 1, ...$attributes]),
        $names,
        array_keys($names),
    );
}

/**
 * The first names of the manual order.
 *
 * @return list<string>
 */
function siteOrder(int $count): array
{
    return Project::query()->inSiteOrder()->limit($count)->pluck('name')->all();
}

describe('access', function () {
    it('is only for administrators', function (string $role, bool $allowed) {
        $user = User::factory()->{$role}()->create();

        $page = $this->actingAs($user)->get(route('projects.arrange'));
        $list = $this->actingAs($user)->get(route('projects.index'))->assertOk();

        if ($allowed) {
            $page->assertOk()->assertSee(__('Order on the site'));
            $list->assertSee('data-test="arrange-projects-button"', false);
        } else {
            $page->assertForbidden();
            $list->assertDontSee('data-test="arrange-projects-button"', false);
        }
    })->with([
        'admin' => ['admin', true],
        'editor' => ['editor', false],
        'advisor' => ['advisor', false],
    ]);

    it('checks each action on its own, not only when the page opens', function (string $action) {
        [$first, $second] = arrangedProjects(['Primero Inventado', 'Segundo Inventado']);
        $page = arrangePage(User::factory()->admin()->create());

        // The session changes hands after the page was opened.
        $this->actingAs(User::factory()->editor()->create());

        match ($action) {
            'drag' => $page->call('move', $second->id, 0)->assertForbidden(),
            'up' => $page->call('moveUp', $second->id)->assertForbidden(),
            'down' => $page->call('moveDown', $first->id)->assertForbidden(),
            'feature' => $page->set("featured.{$first->id}", true)->assertForbidden(),
        };

        expect(siteOrder(2))->toBe(['Primero Inventado', 'Segundo Inventado'])
            ->and($first->fresh()?->featured_slot)->toBeNull();
    })->with(['drag', 'up', 'down', 'feature']);
});

describe('order', function () {
    it('moves a dragged project to its new place and renumbers the rest', function () {
        [, , , $fourth] = arrangedProjects(['A Inventado', 'B Inventado', 'C Inventado', 'D Inventado']);

        arrangePage(User::factory()->admin()->create())->call('move', $fourth->id, 1);

        expect(siteOrder(4))->toBe(['A Inventado', 'D Inventado', 'B Inventado', 'C Inventado'])
            ->and(Project::query()->inSiteOrder()->limit(4)->pluck('sort_order')->all())->toBe([1, 2, 3, 4]);
    });

    it('moves a project one place with "Subir" and "Bajar", and says where it went', function () {
        [$first, , $third] = arrangedProjects(['A Inventado', 'B Inventado', 'C Inventado']);
        $page = arrangePage(User::factory()->admin()->create());

        $page->call('moveUp', $third->id)
            ->assertSet('announcement', 'C Inventado: posición 2 de '.Project::query()->count().'.');
        expect(siteOrder(3))->toBe(['A Inventado', 'C Inventado', 'B Inventado']);

        $page->call('moveDown', $first->id);
        expect(siteOrder(3))->toBe(['C Inventado', 'A Inventado', 'B Inventado']);
    });

    it('offers no "Subir" to the first project nor "Bajar" to the last, and names its buttons', function () {
        [$first, $middle, $last] = arrangedProjects(['Primero Inventado', 'Medio Inventado', 'Último Inventado']);
        // After whatever the database already holds.
        $last->forceFill(['sort_order' => 65_535])->save();

        arrangePage(User::factory()->admin()->create())
            ->assertDontSeeHtml('data-test="move-up-'.$first->id.'"')
            ->assertSeeHtml('data-test="move-down-'.$first->id.'"')
            ->assertSeeHtml('aria-label="Subir Medio Inventado"')
            ->assertSeeHtml('aria-label="Bajar Medio Inventado"')
            ->assertSeeHtml('data-test="move-up-'.$last->id.'"')
            ->assertDontSeeHtml('data-test="move-down-'.$last->id.'"')
            ->assertSeeHtml('id="move-up-'.$middle->id.'"');
    });

    it('lists the drafts too, in their place', function () {
        arrangedProjects([]);
        catalogProject(['name' => 'Publicado Inventado', 'sort_order' => 1]);
        Project::factory()->create(['name' => 'Borrador Inventado', 'sort_order' => 2]);

        arrangePage(User::factory()->admin()->create())
            ->assertSeeInOrder(['Publicado Inventado', 'Publicado', 'Borrador Inventado', 'Borrador']);
    });

    it('changes neither the order nor the mark into a change of the project (updated_at)', function () {
        [$first, $second] = arrangedProjects(['A Inventado', 'B Inventado'], ['updated_at' => now()->subMonth()]);
        $before = $first->fresh()?->updated_at?->toDateTimeString();

        $page = arrangePage(User::factory()->admin()->create())
            ->call('move', $second->id, 0)
            ->set("featured.{$first->id}", true);

        expect($first->fresh()?->updated_at?->toDateTimeString())->toBe($before)
            ->and($first->fresh()?->sort_order)->toBe(2)
            ->and($first->fresh()?->featured_slot)->not->toBeNull();

        $page->set("featured.{$first->id}", false);

        expect($first->fresh()?->updated_at?->toDateTimeString())->toBe($before)
            ->and($first->fresh()?->featured_slot)->toBeNull();
    });
});

describe('featured', function () {
    it('marks and unmarks a featured project, also a draft, which the page says is not shown', function () {
        [$draft] = arrangedProjects(['Borrador Inventado']);
        $page = arrangePage(User::factory()->admin()->create())->set("featured.{$draft->id}", true);

        expect($draft->fresh()?->featured_slot)->toBe(1);
        $page->assertSeeHtml('data-test="featured-draft-'.$draft->id.'"')
            ->assertSee('Borrador: no se ve en el sitio.')
            ->assertSee('1 de 5 destacados');

        $page->set("featured.{$draft->id}", false);

        expect($draft->fresh()?->featured_slot)->toBeNull();
        $page->assertSee('0 de 5 destacados');
    });

    it('refuses a sixth featured project and leaves its checkbox unchecked', function () {
        $projects = arrangedProjects(['A Inventado', 'B Inventado', 'C Inventado', 'D Inventado', 'E Inventado', 'F Inventado']);

        foreach (array_slice($projects, 0, 5) as $index => $project) {
            $project->forceFill(['featured_slot' => $index + 1])->save();
        }

        arrangePage(User::factory()->admin()->create())
            ->set("featured.{$projects[5]->id}", true)
            ->assertHasErrors('featured')
            ->assertSee('Ya hay 5 proyectos destacados: quite uno antes de destacar otro.')
            ->assertSet("featured.{$projects[5]->id}", false);

        expect($projects[5]->fresh()?->featured_slot)->toBeNull();
    });

    it('says so when another administrator takes the same slot meanwhile', function () {
        [$mine, $theirs] = arrangedProjects(['Mío Inventado', 'Suyo Inventado']);
        $page = arrangePage(User::factory()->admin()->create());

        // Right after the free slots are read, another administrator takes slot 1.
        $taken = false;
        DB::listen(function (QueryExecuted $query) use (&$taken, $theirs): void {
            if (! $taken && str_contains($query->sql, '`featured_slot` is not null')) {
                $taken = true;
                DB::table('projects')->where('id', $theirs->id)->update(['featured_slot' => 1]);
            }
        });

        $page->set("featured.{$mine->id}", true)
            ->assertHasErrors('featured')
            ->assertSee('Otro administrador acaba de cambiar los destacados. Intente de nuevo.')
            ->assertSet("featured.{$mine->id}", false)
            ->assertSet("featured.{$theirs->id}", true);

        expect($mine->fresh()?->featured_slot)->toBeNull();
    });

    it('takes the first free slot', function () {
        [$a, $b, $c, $d] = arrangedProjects(['A Inventado', 'B Inventado', 'C Inventado', 'D Inventado']);
        $a->forceFill(['featured_slot' => 1])->save();
        $b->forceFill(['featured_slot' => 2])->save();
        $c->forceFill(['featured_slot' => 4])->save();

        app(SetProjectFeatured::class)->handle($d, true);

        expect($d->fresh()?->featured_slot)->toBe(3);
    });
});
