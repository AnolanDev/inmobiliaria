<?php

use App\Actions\Advisors\SetAdvisorFeatured;
use App\Models\Advisor;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/*
 * "Orden en el sitio" of the advisors (administrators only, E5d): the
 * manual order of the advisors page, by dragging or with "Subir" and
 * "Bajar" (MoveAdvisor), and its "Destacado" mark, at most three
 * (SetAdvisorFeatured). Every change is saved at once. The order of each
 * project is another one and does not change.
 */

function advisorArrangePage(User $actor): Testable
{
    return Livewire::actingAs($actor)->test('pages::panel.advisors.arrange');
}

/**
 * Invented advisors at the head of the manual order, in the given order.
 *
 * @param  array<string, mixed>  $attributes
 * @return list<Advisor>
 */
function arrangedAdvisors(array $names, array $attributes = []): array
{
    // Whatever the database already holds goes after them.
    Advisor::query()->update(['sort_order' => 60_000, 'featured_slot' => null]);

    return array_map(
        fn (string $name, int $index): Advisor => Advisor::factory()->create(['name' => $name, 'sort_order' => $index + 1, ...$attributes]),
        $names,
        array_keys($names),
    );
}

/**
 * The first names of the manual order.
 *
 * @return list<string>
 */
function advisorSiteOrder(int $count): array
{
    return Advisor::query()->inSiteOrder()->limit($count)->pluck('name')->all();
}

describe('access', function () {
    it('is only for administrators', function (string $role, bool $allowed) {
        $user = User::factory()->{$role}()->create();

        $page = $this->actingAs($user)->get(route('advisors.arrange'));
        $list = $this->actingAs($user)->get(route('advisors.index'))->assertOk();

        if ($allowed) {
            $page->assertOk()->assertSee(__('Order of the advisors on the site'));
            $list->assertSee('data-test="arrange-advisors-button"', false);
        } else {
            $page->assertForbidden();
            $list->assertDontSee('data-test="arrange-advisors-button"', false);
        }
    })->with([
        'admin' => ['admin', true],
        'editor' => ['editor', false],
        'advisor' => ['advisor', false],
    ]);

    it('checks each action on its own, not only when the page opens', function (string $action) {
        [$first, $second] = arrangedAdvisors(['Primero Inventado', 'Segundo Inventado']);
        $page = advisorArrangePage(User::factory()->admin()->create());

        // The session changes hands after the page was opened.
        $this->actingAs(User::factory()->editor()->create());

        match ($action) {
            'drag' => $page->call('move', $second->id, 0)->assertForbidden(),
            'up' => $page->call('moveUp', $second->id)->assertForbidden(),
            'down' => $page->call('moveDown', $first->id)->assertForbidden(),
            'feature' => $page->set("featured.{$first->id}", true)->assertForbidden(),
        };

        expect(advisorSiteOrder(2))->toBe(['Primero Inventado', 'Segundo Inventado'])
            ->and($first->fresh()?->featured_slot)->toBeNull();
    })->with(['drag', 'up', 'down', 'feature']);
});

describe('order', function () {
    it('moves a dragged advisor to its new place and renumbers the rest', function () {
        [, , , $fourth] = arrangedAdvisors(['A Inventado', 'B Inventado', 'C Inventado', 'D Inventado']);

        advisorArrangePage(User::factory()->admin()->create())->call('move', $fourth->id, 1);

        expect(advisorSiteOrder(4))->toBe(['A Inventado', 'D Inventado', 'B Inventado', 'C Inventado'])
            ->and(Advisor::query()->inSiteOrder()->limit(4)->pluck('sort_order')->all())->toBe([1, 2, 3, 4]);
    });

    it('moves an advisor one place with "Subir" and "Bajar", and says where it went', function () {
        [$first, , $third] = arrangedAdvisors(['A Inventado', 'B Inventado', 'C Inventado']);
        $page = advisorArrangePage(User::factory()->admin()->create());

        $page->call('moveUp', $third->id)
            ->assertSet('announcement', 'C Inventado: posición 2 de '.Advisor::query()->count().'.');
        expect(advisorSiteOrder(3))->toBe(['A Inventado', 'C Inventado', 'B Inventado']);

        $page->call('moveDown', $first->id);
        expect(advisorSiteOrder(3))->toBe(['C Inventado', 'A Inventado', 'B Inventado']);
    });

    it('offers no "Subir" to the first advisor nor "Bajar" to the last, and names its buttons', function () {
        [$first, $middle, $last] = arrangedAdvisors(['Primero Inventado', 'Medio Inventado', 'Último Inventado']);
        // After whatever the database already holds.
        $last->forceFill(['sort_order' => 65_535])->save();

        advisorArrangePage(User::factory()->admin()->create())
            ->assertDontSeeHtml('data-test="move-up-'.$first->id.'"')
            ->assertSeeHtml('data-test="move-down-'.$first->id.'"')
            ->assertSeeHtml('aria-label="Subir Medio Inventado"')
            ->assertSeeHtml('aria-label="Bajar Medio Inventado"')
            ->assertSeeHtml('data-test="move-up-'.$last->id.'"')
            ->assertDontSeeHtml('data-test="move-down-'.$last->id.'"')
            ->assertSeeHtml('id="move-up-'.$middle->id.'"');
    });

    it('lists the private advisors too, in their place', function () {
        arrangedAdvisors([]);
        Advisor::factory()->public()->create(['name' => 'Pública Inventada', 'sort_order' => 1]);
        Advisor::factory()->create(['name' => 'Privado Inventado', 'sort_order' => 2]);

        advisorArrangePage(User::factory()->admin()->create())
            ->assertSeeInOrder(['Pública Inventada', 'Público', 'Privado Inventado', 'No público']);
    });

    it('leaves the order of each project as it was', function () {
        [$first, $second] = arrangedAdvisors(['A Inventado', 'B Inventado'], ['is_public' => true, 'public_authorized_at' => now()]);
        $project = catalogProject();
        $project->advisors()->attach([$second->id => ['sort_order' => 1], $first->id => ['sort_order' => 2]]);

        advisorArrangePage(User::factory()->admin()->create())->call('move', $second->id, 1);

        expect(advisorSiteOrder(2))->toBe(['A Inventado', 'B Inventado'])
            ->and(Advisor::forPublicSite($project)->pluck('name')->all())->toBe(['B Inventado', 'A Inventado']);
    });

    it('changes neither the order nor the mark into a change of the profile (updated_at)', function () {
        [$first, $second] = arrangedAdvisors(['A Inventado', 'B Inventado'], ['updated_at' => now()->subMonth()]);
        $before = $first->fresh()?->updated_at?->toDateTimeString();

        $page = advisorArrangePage(User::factory()->admin()->create())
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
    it('marks and unmarks a featured advisor, also a private one, which the page says is not shown', function () {
        [$private] = arrangedAdvisors(['Privado Inventado']);
        $page = advisorArrangePage(User::factory()->admin()->create())->set("featured.{$private->id}", true);

        expect($private->fresh()?->featured_slot)->toBe(1);
        $page->assertSeeHtml('data-test="featured-private-'.$private->id.'"')
            ->assertSee('Privado: no se ve en el sitio.')
            ->assertSee('1 de 3 destacados');

        $page->set("featured.{$private->id}", false);

        expect($private->fresh()?->featured_slot)->toBeNull();
        $page->assertSee('0 de 3 destacados');
    });

    it('refuses a fourth featured advisor and leaves its checkbox unchecked', function () {
        $advisors = arrangedAdvisors(['A Inventado', 'B Inventado', 'C Inventado', 'D Inventado']);

        foreach (array_slice($advisors, 0, 3) as $index => $advisor) {
            $advisor->forceFill(['featured_slot' => $index + 1])->save();
        }

        advisorArrangePage(User::factory()->admin()->create())
            ->set("featured.{$advisors[3]->id}", true)
            ->assertHasErrors('featured')
            ->assertSee('Ya hay 3 asesores destacados: quite uno antes de destacar otro.')
            ->assertSet("featured.{$advisors[3]->id}", false);

        expect($advisors[3]->fresh()?->featured_slot)->toBeNull();
    });

    it('says so when another administrator takes the same slot meanwhile', function () {
        [$mine, $theirs] = arrangedAdvisors(['Mío Inventado', 'Suyo Inventado']);
        $page = advisorArrangePage(User::factory()->admin()->create());

        // Right after the free slots are read, another administrator takes slot 1.
        $taken = false;
        DB::listen(function (QueryExecuted $query) use (&$taken, $theirs): void {
            if (! $taken && str_contains($query->sql, '`featured_slot` is not null')) {
                $taken = true;
                DB::table('advisors')->where('id', $theirs->id)->update(['featured_slot' => 1]);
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
        [$a, $b, $c] = arrangedAdvisors(['A Inventado', 'B Inventado', 'C Inventado']);
        $a->forceFill(['featured_slot' => 1])->save();
        $b->forceFill(['featured_slot' => 3])->save();

        app(SetAdvisorFeatured::class)->handle($c, true);

        expect($c->fresh()?->featured_slot)->toBe(2);
    });
});
