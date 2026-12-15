<?php

use App\Enums\AmenityIcon;
use App\Enums\AmenityStatus;
use App\Models\Amenity;
use App\Models\Project;
use App\Models\User;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

function amenitiesPage(User $actor): Testable
{
    return Livewire::actingAs($actor)->test('pages::panel.amenities');
}

describe('access', function () {
    it('is only for administrators', function (string $role, bool $allowed) {
        $user = User::factory()->{$role}()->create();

        $page = $this->actingAs($user)->get(route('amenities.index'));
        $menu = $this->actingAs($user)->get(route('dashboard'));

        if ($allowed) {
            $page->assertOk()->assertSee('Piscina');
            $menu->assertSee('data-test="nav-amenities"', escape: false);
        } else {
            $page->assertForbidden();
            $menu->assertDontSee('data-test="nav-amenities"', escape: false);
        }
    })->with([
        'admin' => ['admin', true],
        'editor' => ['editor', false],
        'advisor' => ['advisor', false],
    ]);

    it('sends guests to the login page', function () {
        $this->get(route('amenities.index'))->assertRedirect(route('login'));
    });

    it('refuses the component to others', function (string $role) {
        amenitiesPage(User::factory()->{$role}()->create())->assertForbidden();
    })->with(['editor', 'advisor']);

    it('checks each action on its own, not only when the page opens', function (string $action) {
        $amenity = Amenity::factory()->create(['name' => 'Mirador']);
        $page = amenitiesPage(User::factory()->admin()->create());

        // The session changes hands after the page was opened.
        $this->actingAs(User::factory()->editor()->create());

        match ($action) {
            'create' => $page->call('startCreating')->assertForbidden(),
            'edit' => $page->call('startEditing', $amenity->id)->assertForbidden(),
            'save' => $page->set('name', 'Kiosco')->set('icon', 'tent')->call('save')->assertForbidden(),
            'deactivate' => $page->call('setActive', $amenity->id, false)->assertForbidden(),
            'move' => $page->call('move', $amenity->id, 0)->assertForbidden(),
            'delete' => $page->call('delete', $amenity->id)->assertForbidden(),
        };

        expect($amenity->fresh()?->is_active)->toBeTrue()
            ->and(Amenity::query()->where('name', 'Kiosco')->exists())->toBeFalse();
    })->with(['create', 'edit', 'save', 'deactivate', 'move', 'delete']);
});

describe('catalog', function () {
    it('creates an amenity at the end of the list', function () {
        $last = (int) Amenity::query()->max('sort_order');

        amenitiesPage(User::factory()->admin()->create())
            ->call('startCreating')
            ->set('name', '  Mirador  ')
            ->set('icon', 'mountain')
            ->call('save')
            ->assertHasNoErrors();

        $amenity = Amenity::query()->where('name', 'Mirador')->sole();

        expect($amenity->icon)->toBe(AmenityIcon::Mountain)
            ->and($amenity->is_active)->toBeTrue()
            ->and($amenity->sort_order)->toBe($last + 1);
    });

    it('edits an amenity', function () {
        $amenity = Amenity::factory()->create(['name' => 'Mirador', 'icon' => AmenityIcon::Mountain]);

        amenitiesPage(User::factory()->admin()->create())
            ->call('startEditing', $amenity->id)
            ->assertSet('name', 'Mirador')
            ->set('name', 'Mirador al valle')
            ->set('icon', 'sun-medium')
            ->call('save')
            ->assertHasNoErrors();

        expect($amenity->fresh()?->name)->toBe('Mirador al valle')
            ->and($amenity->fresh()?->icon)->toBe(AmenityIcon::SunMedium);
    });

    it('rejects invalid amenities', function (string $field, string $value) {
        Amenity::factory()->create(['name' => 'Mirador']);

        $form = amenitiesPage(User::factory()->admin()->create())
            ->call('startCreating')
            ->set('name', 'Kiosco')
            ->set('icon', 'tent')
            ->set($field, $value)
            ->call('save')
            ->assertHasErrors([$field]);

        expect(Amenity::query()->where('name', 'Kiosco')->exists())->toBeFalse();
    })->with([
        'repeated name, other case' => ['name', 'MIRADOR'],
        'empty name' => ['name', '   '],
        'name too long' => ['name', str_repeat('a', 61)],
        'icon outside the curated list' => ['icon', 'skull'],
        'no icon' => ['icon', ''],
    ]);

    it('reorders the catalog', function () {
        Amenity::query()->update(['sort_order' => 0]);
        $first = Amenity::factory()->create(['sort_order' => 1]);
        $second = Amenity::factory()->create(['sort_order' => 2]);
        $third = Amenity::factory()->create(['sort_order' => 3]);

        amenitiesPage(User::factory()->admin()->create())->call('move', $third->id, 0);

        expect(Amenity::query()->whereKey([$first->id, $second->id, $third->id])->orderBy('sort_order')->pluck('id')->all())
            ->toBe([$third->id, $first->id, $second->id]);
    });

    it('deletes an amenity no project uses', function () {
        $amenity = Amenity::factory()->create();

        amenitiesPage(User::factory()->admin()->create())->call('delete', $amenity->id)->assertHasNoErrors();

        expect($amenity->fresh())->toBeNull();
    });

    it('does not delete an amenity in use and suggests deactivating it', function () {
        $amenity = Amenity::factory()->create();
        Project::factory()->create()->amenities()->attach($amenity, ['status' => AmenityStatus::Ready->value]);

        $page = amenitiesPage(User::factory()->admin()->create())
            ->assertDontSeeHtml('data-test="delete-amenity-'.$amenity->id.'"')
            ->call('delete', $amenity->id)
            ->assertHasErrors(['amenity']);

        expect($page->errors()->first('amenity'))->toBe('Un proyecto usa esta amenidad: desactívela en su lugar.')
            ->and($amenity->fresh())->not->toBeNull();
    });

    it('deactivates and activates an amenity', function () {
        $amenity = Amenity::factory()->create();
        $page = amenitiesPage(User::factory()->admin()->create());

        $page->call('setActive', $amenity->id, false);
        expect($amenity->fresh()?->is_active)->toBeFalse();

        $page->call('setActive', $amenity->id, true);
        expect($amenity->fresh()?->is_active)->toBeTrue();
    });
});
