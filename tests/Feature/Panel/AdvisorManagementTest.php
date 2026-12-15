<?php

use App\Actions\Advisors\SaveAdvisor;
use App\Models\Advisor;
use App\Models\Project;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

function advisorForm(User $actor, ?Advisor $advisor = null): Testable
{
    return Livewire::actingAs($actor)->test('pages::panel.advisors.form', $advisor === null ? [] : ['advisor' => $advisor]);
}

function advisorsList(User $actor): Testable
{
    return Livewire::actingAs($actor)->test('pages::panel.advisors.index');
}

describe('access', function () {
    it('sends guests to the login page', function (string $route, bool $needsAdvisor) {
        $parameters = $needsAdvisor ? ['advisor' => Advisor::factory()->create()] : [];

        $this->get(route($route, $parameters))->assertRedirect(route('login'));
    })->with([
        'list' => ['advisors.index', false],
        'create' => ['advisors.create', false],
        'edit' => ['advisors.edit', true],
    ]);

    it('shows the list to every role', function (string $role) {
        $advisor = Advisor::factory()->create(['name' => 'Marcela Inventada']);

        $this->actingAs(User::factory()->{$role}()->create())
            ->get(route('advisors.index'))
            ->assertOk()
            ->assertSee('Marcela Inventada')
            ->assertSee('+57 300 555', escape: false);
    })->with(['admin', 'editor', 'advisor']);

    it('lets administrators and editors create and edit', function (string $role) {
        $user = User::factory()->{$role}()->create();
        $advisor = Advisor::factory()->create();

        $this->actingAs($user)->get(route('advisors.create'))->assertOk();
        $this->actingAs($user)->get(route('advisors.edit', $advisor))->assertOk();
    })->with(['admin', 'editor']);

    it('lets advisors only look', function () {
        $user = User::factory()->advisor()->create();
        $advisor = Advisor::factory()->create();

        $this->actingAs($user)->get(route('advisors.create'))->assertForbidden();
        $this->actingAs($user)->get(route('advisors.edit', $advisor))->assertForbidden();
        advisorsList($user)
            ->assertDontSee('data-test="new-advisor-button"', escape: false)
            ->call('delete', $advisor->id)
            ->assertForbidden();

        expect($advisor->fresh())->not->toBeNull();
    });

    it('authorizes every action, not only the page', function (string $action) {
        $advisor = Advisor::factory()->create(['name' => 'Nombre Original']);
        $form = advisorForm(User::factory()->editor()->create(), $advisor);

        // The account is demoted to advisor while the form is open.
        $this->actingAs(User::factory()->advisor()->create());

        $form->set('name', 'Nombre Cambiado')
            ->call($action)
            ->assertForbidden();

        expect($advisor->fresh()?->name)->toBe('Nombre Original');
    })->with(['save', 'savePhoto', 'removePhoto']);

    it('lets only administrators delete', function () {
        $advisor = Advisor::factory()->create();

        advisorsList(User::factory()->editor()->create())
            ->assertDontSee('data-test="delete-advisor-'.$advisor->id.'"', escape: false)
            ->call('delete', $advisor->id)
            ->assertForbidden();

        expect($advisor->fresh())->not->toBeNull();
    });
});

describe('saving', function () {
    it('creates a profile with the phones in +57 format', function () {
        advisorForm(User::factory()->editor()->create())
            ->set('name', 'Andrés Inventado')
            ->set('phone', '(604) 555 1234')
            ->set('whatsapp', '300 555 1234')
            ->set('email', 'Andres.Inventado@Example.com')
            ->set('social_links.instagram', 'https://www.instagram.com/andres.inventado/')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('advisors.edit', Advisor::query()->sole()));

        $advisor = Advisor::query()->sole();

        expect($advisor->phone)->toBe('+576045551234')
            ->and($advisor->whatsapp)->toBe('+573005551234')
            ->and($advisor->email)->toBe('andres.inventado@example.com')
            ->and($advisor->social_links)->toBe(['instagram' => 'https://www.instagram.com/andres.inventado/'])
            ->and($advisor->is_public)->toBeFalse()
            ->and($advisor->public_authorized_at)->toBeNull();
    });

    it('rejects invalid phones', function (string $field, string $value) {
        advisorForm(User::factory()->editor()->create())
            ->set('name', 'Andrés Inventado')
            ->set($field, $value)
            ->call('save')
            ->assertHasErrors($field);

        expect(Advisor::query()->count())->toBe(0);
    })->with([
        'phone with seven digits' => ['phone', '2345678'],
        'phone of another country' => ['phone', '+1 300 555 1234'],
        'WhatsApp on a landline' => ['whatsapp', '601 555 1234'],
        'WhatsApp with letters' => ['whatsapp', '300 ABC 1234'],
    ]);

    it('accepts social links only to the network itself', function () {
        advisorForm(User::factory()->editor()->create())
            ->set('name', 'Andrés Inventado')
            ->set('social_links.facebook', 'https://example.com/andres')
            ->call('save')
            ->assertHasErrors('social_links.facebook');

        expect(Advisor::query()->count())->toBe(0);
    });

    it('links a panel account to one profile only', function () {
        $account = User::factory()->advisor()->create();
        Advisor::factory()->create(['user_id' => $account->id]);

        advisorForm(User::factory()->editor()->create())
            ->set('name', 'Andrés Inventado')
            ->set('user_id', (string) $account->id)
            ->call('save')
            ->assertHasErrors(['user_id' => 'unique']);
    });
});

describe('order on the site', function () {
    it('puts a new profile at the end of the manual order', function () {
        Advisor::factory()->create(['sort_order' => 41]);

        advisorForm(User::factory()->editor()->create())->set('name', 'Nuevo Inventado')->call('save')->assertHasNoErrors();

        expect(Advisor::query()->where('name', 'Nuevo Inventado')->sole()->sort_order)->toBe((int) Advisor::query()->max('sort_order'))
            ->and(Advisor::query()->where('name', 'Nuevo Inventado')->sole()->sort_order)->toBeGreaterThan(41);
    });

    it('has no order field: the order changes only in "Orden en el sitio", and saving ignores one sent', function () {
        $advisor = Advisor::factory()->create(['sort_order' => 7]);

        advisorForm(User::factory()->editor()->create(), $advisor)
            ->assertDontSeeHtml('wire:model="sort_order"')
            ->set('name', 'Nombre Cambiado')
            ->call('save')
            ->assertHasNoErrors();
        app(SaveAdvisor::class)->handle($advisor->fresh(), ['name' => 'Otro Nombre', 'email' => null, 'phone' => null, 'whatsapp' => null, 'user_id' => null, 'sort_order' => 1]);

        expect($advisor->fresh()?->sort_order)->toBe(7)
            ->and($advisor->fresh()?->name)->toBe('Otro Nombre');
    });
});

describe('public profile', function () {
    it('cannot be public without the advisor authorization', function () {
        advisorForm(User::factory()->editor()->create())
            ->set('name', 'Andrés Inventado')
            ->set('is_public', true)
            ->call('save')
            ->assertHasErrors('public_authorization');

        expect(Advisor::query()->count())->toBe(0);
    });

    it('asks for the authorization again after unchecking public', function () {
        advisorForm(User::factory()->editor()->create())
            ->set('name', 'Andrés Inventado')
            ->set('is_public', true)
            ->set('public_authorization', true)
            ->set('is_public', false)
            ->set('is_public', true)
            ->call('save')
            ->assertHasErrors('public_authorization');

        expect(Advisor::query()->count())->toBe(0);
    });

    it('records when the authorization was given', function () {
        $this->travelTo(Carbon::parse('2026-12-06 15:00:00'));

        advisorForm(User::factory()->editor()->create())
            ->set('name', 'Andrés Inventado')
            ->set('is_public', true)
            ->set('public_authorization', true)
            ->call('save')
            ->assertHasNoErrors();

        $advisor = Advisor::query()->sole();

        expect($advisor->is_public)->toBeTrue()
            ->and($advisor->public_authorized_at?->toDateTimeString())->toBe('2026-12-06 15:00:00');
    });

    it('keeps the date of the last authorization when made private', function () {
        $advisor = Advisor::factory()->public()->create(['public_authorized_at' => '2026-11-01 12:00:00']);

        advisorForm(User::factory()->editor()->create(), $advisor)
            ->set('is_public', false)
            ->call('save')
            ->assertHasNoErrors();

        $advisor->refresh();

        expect($advisor->is_public)->toBeFalse()
            ->and($advisor->public_authorized_at?->toDateTimeString())->toBe('2026-11-01 12:00:00');
    });

    it('keeps the authorization date while it stays public, and renews it when made public again', function () {
        $this->travelTo(Carbon::parse('2026-12-06 15:00:00'));
        $editor = User::factory()->editor()->create();
        $public = Advisor::factory()->public()->create(['public_authorized_at' => '2026-11-01 12:00:00']);
        $private = Advisor::factory()->create(['public_authorized_at' => '2026-10-01 12:00:00']);

        advisorForm($editor, $public)->set('name', 'Nuevo Nombre')->call('save')->assertHasNoErrors();
        advisorForm($editor, $private)->set('is_public', true)->set('public_authorization', true)->call('save')->assertHasNoErrors();

        expect($public->fresh()?->public_authorized_at?->toDateTimeString())->toBe('2026-11-01 12:00:00')
            ->and($private->fresh()?->public_authorized_at?->toDateTimeString())->toBe('2026-12-06 15:00:00');
    });
});

describe('photo', function () {
    beforeEach(function () {
        Storage::fake('public');
    });

    it('saves a vertical (4:5) WebP without metadata, under a random name', function () {
        $advisor = Advisor::factory()->create();

        $upload = jpegWithExif('GPS-INVENTADO-6.2518-75.5636');

        expect($upload)->toContain('GPS-INVENTADO');

        advisorForm(User::factory()->editor()->create(), $advisor)
            ->set('photo', UploadedFile::fake()->createWithContent('retrato-de-marcela.jpg', $upload))
            ->call('savePhoto')
            ->assertReturned(['saved' => true, 'message' => null]);

        $path = (string) $advisor->fresh()?->photo_path;
        $bytes = (string) Storage::disk('public')->get($path);

        expect($path)->toStartWith('advisors/'.$advisor->id.'/')
            ->and($path)->not->toContain('retrato')
            ->and(getimagesizefromstring($bytes))->toMatchArray(['mime' => 'image/webp'])
            ->and((int) getimagesizefromstring($bytes)[0] * 5)->toBe((int) getimagesizefromstring($bytes)[1] * 4)
            ->and($bytes)->not->toContain('GPS-INVENTADO');
    });

    it('never enlarges a small photo', function () {
        $advisor = Advisor::factory()->create();

        advisorForm(User::factory()->editor()->create(), $advisor)
            ->set('photo', fakePhoto('pequena.png', 300, 200, 'png'))
            ->call('savePhoto');

        expect(getimagesizefromstring((string) Storage::disk('public')->get((string) $advisor->fresh()?->photo_path)))
            ->toMatchArray([0 => 160, 1 => 200]);
    });

    it('reduces a large photo to 800 × 1000', function () {
        $advisor = Advisor::factory()->create();

        advisorForm(User::factory()->editor()->create(), $advisor)
            ->set('photo', fakePhoto('grande.jpg', 2400, 2400))
            ->call('savePhoto');

        expect(getimagesizefromstring((string) Storage::disk('public')->get((string) $advisor->fresh()?->photo_path)))
            ->toMatchArray([0 => 800, 1 => 1000]);
    });

    it('crops from the top, so a portrait keeps the head', function () {
        // A tall photo: the top 300 px red, the rest blue. A centered crop would keep only blue.
        $image = imagecreatetruecolor(800, 3000);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 0, 0, 255));
        imagefilledrectangle($image, 0, 0, 799, 299, (int) imagecolorallocate($image, 255, 0, 0));
        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();
        $advisor = Advisor::factory()->create();

        advisorForm(User::factory()->editor()->create(), $advisor)
            ->set('photo', UploadedFile::fake()->createWithContent('retrato-alto.png', $png))
            ->call('savePhoto');

        $saved = imagecreatefromstring((string) Storage::disk('public')->get((string) $advisor->fresh()?->photo_path));
        expect($saved)->not->toBeFalse();
        $top = imagecolorsforindex($saved, (int) imagecolorat($saved, 400, 50));
        $bottom = imagecolorsforindex($saved, (int) imagecolorat($saved, 400, 950));

        expect($top['red'])->toBeGreaterThan(200)->and($top['blue'])->toBeLessThan(60)
            ->and($bottom['blue'])->toBeGreaterThan(200)->and($bottom['red'])->toBeLessThan(60);
    });

    it('rejects files that are not photos', function () {
        $advisor = Advisor::factory()->create();

        advisorForm(User::factory()->editor()->create(), $advisor)
            ->set('photo', UploadedFile::fake()->createWithContent('foto.jpg', 'esto no es una foto'))
            ->call('savePhoto')
            ->assertReturned(['saved' => false, 'message' => __('Only JPG, PNG or WebP photos are accepted.')]);

        expect($advisor->fresh()?->photo_path)->toBeNull();
    });

    it('replaces and removes the photo, deleting the files', function () {
        $advisor = Advisor::factory()->create();
        $form = advisorForm(User::factory()->editor()->create(), $advisor);

        $form->set('photo', fakePhoto('primera.jpg'))->call('savePhoto');
        $first = (string) $advisor->fresh()?->photo_path;
        $form->set('photo', fakePhoto('segunda.jpg'))->call('savePhoto');

        expect(Storage::disk('public')->exists($first))->toBeFalse()
            ->and(Storage::disk('public')->allFiles())->toHaveCount(1);

        $form->call('removePhoto');

        expect($advisor->fresh()?->photo_path)->toBeNull()
            ->and(Storage::disk('public')->allFiles())->toBe([]);
    });
});

it('deletes a profile with its photo and project assignments', function () {
    Storage::fake('public');
    $advisor = Advisor::factory()->create(['photo_path' => 'advisors/1/retrato.webp']);
    Storage::disk('public')->put('advisors/1/retrato.webp', 'imagen');
    $project = Project::factory()->create();
    $project->advisors()->attach($advisor);

    advisorsList(User::factory()->admin()->create())->call('delete', $advisor->id);

    expect($advisor->fresh())->toBeNull()
        ->and($project->advisors()->count())->toBe(0)
        ->and(Storage::disk('public')->allFiles())->toBe([]);
});

describe('advisors with reservations', function () {
    it('cannot be deleted, and the page suggests making the profile private', function (string $state) {
        $account = User::factory()->advisor()->create();
        $advisor = Advisor::factory()->create(['user_id' => $account->id]);
        Reservation::factory()->{$state}()->create(['user_id' => $account->id]);

        advisorsList(User::factory()->admin()->create())
            ->call('delete', $advisor->id)
            ->assertHasErrors(['advisor'])
            ->assertSee(__('This advisor has registered reservations and cannot be deleted. You can make the profile private to take it off the site.'));

        expect($advisor->fresh())->not->toBeNull();
    })->with(['released', 'pastDeadline']);

    it('can be deleted when their account has no reservations', function () {
        $account = User::factory()->advisor()->create();
        $advisor = Advisor::factory()->create(['user_id' => $account->id]);
        Reservation::factory()->create();

        advisorsList(User::factory()->admin()->create())->call('delete', $advisor->id)->assertHasNoErrors();

        expect($advisor->fresh())->toBeNull();
    });

    it('cannot have their account unlinked or changed, but can be edited and made private', function () {
        $account = User::factory()->advisor()->create();
        $advisor = Advisor::factory()->create(['user_id' => $account->id, 'name' => 'Asesor Inventado']);
        Reservation::factory()->create(['user_id' => $account->id]);
        $admin = User::factory()->admin()->create();

        advisorForm($admin, $advisor)->set('user_id', '')->call('save')->assertHasErrors(['user_id']);
        advisorForm($admin, $advisor)->set('user_id', (string) User::factory()->advisor()->create()->id)->call('save')->assertHasErrors(['user_id']);
        advisorForm($admin, $advisor)->set('name', 'Asesor Renombrado')->set('is_public', false)->call('save')->assertHasNoErrors();

        expect($advisor->fresh()?->user_id)->toBe($account->id)
            ->and($advisor->fresh()?->name)->toBe('Asesor Renombrado');
    });

    // A reservation registered meanwhile checks its foreign key against the
    // account's row, so it cannot slip in between the lock and the delete.
    it('are looked up with the account locked when the profile is deleted or unlinked', function (string $change) {
        $account = User::factory()->advisor()->create();
        $advisor = Advisor::factory()->create(['user_id' => $account->id]);
        $admin = User::factory()->admin()->create();
        $queries = [];

        DB::listen(function (QueryExecuted $query) use (&$queries): void {
            if (preg_match('/from `(users|reservations)`/', $query->sql, $table) === 1) {
                $queries[] = $table[1].(str_contains($query->sql, 'for update') ? ':lock' : ':read');
            }
        });

        $change === 'delete'
            ? advisorsList($admin)->call('delete', $advisor->id)->assertHasNoErrors()
            : advisorForm($admin, $advisor)->set('user_id', '')->call('save')->assertHasNoErrors();

        $lock = array_search('users:lock', $queries, true);
        $lastRead = array_search('reservations:read', array_reverse($queries, true), true);

        expect($lock)->not->toBeFalse()
            ->and($lastRead)->toBeGreaterThan($lock);
    })->with(['delete', 'unlink']);
});
