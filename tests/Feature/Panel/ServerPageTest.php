<?php

use App\Enums\Role;
use App\Models\User;
use App\Support\Doctor\PhpRuntime;
use Livewire\Livewire;
use Tests\Doubles\FakePhpRuntime;

/*
 * The "Server" page (/panel/servidor): administrators only, read only, the
 * web PHP and its opcache, never paths of the account, values of .env nor
 * phpinfo().
 */

beforeEach(function () {
    $this->php = new FakePhpRuntime;
    $this->php->sapi = 'litespeed';
    app()->instance(PhpRuntime::class, $this->php);
});

it('is only for administrators', function (string $role, bool $allowed) {
    $user = User::factory()->{$role}()->create();

    $page = $this->actingAs($user)->get(route('server.show'));
    $menu = $this->actingAs($user)->get(route('dashboard'));

    if ($allowed) {
        $page->assertOk()->assertSee(__('Server'))->assertSee('data-test="server-checks"', escape: false);
        $menu->assertSee('data-test="nav-server"', escape: false);
    } else {
        $page->assertForbidden();
        $menu->assertDontSee('data-test="nav-server"', escape: false);
    }
})->with([
    'admin' => ['admin', true],
    'editor' => ['editor', false],
    'advisor' => ['advisor', false],
]);

it('sends guests to the login', function () {
    $this->get(route('server.show'))->assertRedirect(route('login'));
});

it('authorizes every request, not only the first one', function () {
    $admin = User::factory()->admin()->create();
    $page = Livewire::actingAs($admin)->test('pages::panel.server')->assertOk();

    $admin->forceFill(['role' => Role::Editor])->save();

    $page->call('$refresh')->assertForbidden();
});

it('shows how the web PHP is configured, with its checks', function () {
    $this->php->ini['upload_max_filesize'] = '8M';
    $this->php->missingExtensions = ['exif'];

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('server.show'))
        ->assertOk()
        ->assertSeeInOrder([__('PHP version'), '8.3.38'])
        ->assertSeeInOrder([__('Server API'), 'litespeed'])
        ->assertSeeInOrder(['memory_limit', '256M'])
        ->assertSeeInOrder([__('Largest photo accepted'), '8 MB'])
        ->assertSee(__('Missing: :extensions.', ['extensions' => 'exif']))
        ->assertSee(__('Warning'))
        // The console checks belong to app:doctor.
        ->assertDontSee(__('proc_open available'))
        ->assertDontSee(__('symlink available'));
});

it('shows whether opcache is on, with its counters', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->get(route('server.show'))
        ->assertSee(__('Off. It is turned on in the hosting for the whole account (see the deployment guide).'));

    $this->php->opcacheLoaded = true;
    $this->php->opcache = ['enabled' => true, 'hit_rate' => 97.53, 'used_memory' => 52_428_800, 'free_memory' => 81_788_928, 'cached_scripts' => 4210];

    $this->actingAs($admin)->get(route('server.show'))
        ->assertSeeInOrder([__('Hit rate'), '97,5 %'])
        ->assertSeeInOrder([__('Memory used'), '50,0 MB'])
        ->assertSeeInOrder([__('Memory free'), '78,0 MB'])
        ->assertSeeInOrder([__('Cached scripts'), '4.210'])
        ->assertDontSee(__('Off. It is turned on in the hosting for the whole account (see the deployment guide).'));
});

it('never shows paths of the account, values of .env nor phpinfo()', function () {
    $content = (string) $this->actingAs(User::factory()->admin()->create())
        ->get(route('server.show'))
        ->assertOk()
        ->getContent();

    expect($content)->not->toContain(base_path())
        ->not->toContain((string) config('app.key'))
        ->not->toContain((string) config('database.connections.mysql.username'))
        ->not->toContain((string) config('database.connections.mysql.database'))
        ->not->toContain('PHP License')
        ->not->toContain('phpinfo');
});

it('never shows opcache as off when it is loaded but its status cannot be read', function () {
    $this->php->opcacheLoaded = true;
    $this->php->opcache = null;

    $this->actingAs(User::factory()->admin()->create())->get(route('server.show'))
        ->assertSee(__('Not checkable: opcache is loaded but its status cannot be read (opcache.restrict_api).'))
        ->assertDontSee(__('Off. It is turned on in the hosting for the whole account (see the deployment guide).'));
});

it('shows opcache as off when it is loaded and disabled', function () {
    $this->php->opcacheLoaded = true;
    $this->php->opcache = ['enabled' => false, 'hit_rate' => 0.0, 'used_memory' => 0, 'free_memory' => 0, 'cached_scripts' => 0];

    $this->actingAs(User::factory()->admin()->create())->get(route('server.show'))
        ->assertSee(__('Off. It is turned on in the hosting for the whole account (see the deployment guide).'))
        ->assertDontSee(__('Hit rate'));
});
