<?php

use App\Http\Controllers\SitemapController;
use App\Http\Controllers\SitePageController;
use App\Models\Advisor;
use App\Models\Amenity;
use App\Models\Lead;
use App\Models\PrivacyPolicy;
use App\Models\Project;
use App\Models\Reservation;
use App\Models\SiteSetting;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\Route;

// The public site: no session needed, only published projects.
Route::get('/', [SitePageController::class, 'home'])->name('home');
Route::view('proyectos', 'pages.site.projects')->name('projects.catalog');
// A slug always has a letter, so it never clashes with the previous website's project addresses
// (/proyectos/24), which redirect by legacy id: no leading zero, within a BIGINT.
Route::get('proyectos/{legacyId}', [SitePageController::class, 'legacyProject'])
    ->where('legacyId', '[1-9][0-9]{0,17}')
    ->name('site.legacy-project');
Route::get('proyectos/{slug}', [SitePageController::class, 'project'])
    ->where('slug', '[a-z0-9-]*[a-z][a-z0-9-]*')
    ->name('site.project');
Route::get('proyectos/{slug}/unidades/{unit}', [SitePageController::class, 'unit'])
    ->where('slug', '[a-z0-9-]*[a-z][a-z0-9-]*')
    ->whereNumber('unit')
    ->name('site.unit');
Route::get('proyectos/{slug}/brochure', [SitePageController::class, 'brochure'])
    ->where('slug', '[a-z0-9-]*[a-z][a-z0-9-]*')
    ->name('site.brochure');
Route::get('asesores', [SitePageController::class, 'advisors'])->name('site.advisors');
// Also the previous website's contact address: it shows the new page, no redirect (E5e).
Route::get('contacto', [SitePageController::class, 'contact'])->name('site.contact');
// The previous website's addresses live on in search engines and shared links (E7).
Route::permanentRedirect('agentes', '/asesores');
// Its blog is not imported: the list and any article, at any depth, go to the catalog. Never an article's name here.
Route::permanentRedirect('blog/{path?}', '/proyectos')->where('path', '.*');
Route::get('politica-de-datos', [SitePageController::class, 'privacyPolicy'])->name('site.privacy-policy');

// For search engines: no session, no user and no cookies, so they can be cached (Referrer-Policy stays).
Route::withoutMiddleware(SitemapController::STATELESS)->group(function () {
    Route::get('sitemap.xml', [SitemapController::class, 'sitemap'])->name('sitemap');
    Route::get('robots.txt', [SitemapController::class, 'robots'])->name('robots');
});

Route::livewire('invitacion/{token}', 'pages::auth.accept-invitation')
    ->middleware('guest')
    ->name('invitation.accept');

// The panel. "dashboard" keeps the kit's route name (Fortify and the layout
// link to it). Administrators must confirm two-factor authentication first.
Route::middleware(['auth', 'verified', 'two-factor.admin'])->prefix('panel')->group(function () {
    Route::view('/', 'dashboard')->name('dashboard');

    Route::livewire('usuarios', 'pages::panel.users')
        ->can('viewAny', User::class)
        ->name('users.index');

    Route::livewire('proyectos', 'pages::panel.projects.index')
        ->can('viewAny', Project::class)
        ->name('projects.index');
    Route::livewire('proyectos/crear', 'pages::panel.projects.form')
        ->can('create', Project::class)
        ->name('projects.create');
    Route::livewire('proyectos/orden', 'pages::panel.projects.arrange')
        ->can('arrange', Project::class)
        ->name('projects.arrange');
    Route::livewire('proyectos/{project}', 'pages::panel.projects.show')
        ->whereNumber('project')
        ->can('view', 'project')
        ->name('projects.show');
    Route::livewire('proyectos/{project}/editar', 'pages::panel.projects.form')
        ->whereNumber('project')
        ->can('update', 'project')
        ->name('projects.edit');

    Route::livewire('proyectos/{project}/unidades', 'pages::panel.units.index')
        ->whereNumber('project')
        ->can('viewAny', Unit::class)
        ->name('units.index');
    Route::livewire('proyectos/{project}/unidades/crear', 'pages::panel.units.form')
        ->whereNumber('project')
        ->can('create', Unit::class)
        ->name('units.create');
    Route::livewire('proyectos/{project}/unidades/cargar', 'pages::panel.units.import')
        ->whereNumber('project')
        ->can('import', Unit::class)
        ->name('units.import');
    Route::livewire('unidades/{unit}', 'pages::panel.units.show')
        ->whereNumber('unit')
        ->can('view', 'unit')
        ->name('units.show');
    Route::livewire('unidades/{unit}/editar', 'pages::panel.units.form')
        ->whereNumber('unit')
        ->can('update', 'unit')
        ->name('units.edit');
    Route::livewire('unidades/{unit}/separar', 'pages::panel.reservations.create')
        ->whereNumber('unit')
        ->can('create', Reservation::class)
        ->name('reservations.create');

    Route::livewire('separaciones', 'pages::panel.reservations.index')
        ->can('viewAny', Reservation::class)
        ->name('reservations.index');
    Route::livewire('separaciones/{reservation}', 'pages::panel.reservations.show')
        ->whereNumber('reservation')
        ->can('view', 'reservation')
        ->name('reservations.show');

    Route::livewire('solicitudes', 'pages::panel.leads.index')
        ->can('viewAny', Lead::class)
        ->name('leads.index');
    Route::livewire('solicitudes/{lead}', 'pages::panel.leads.show')
        ->whereNumber('lead')
        ->can('view', 'lead')
        ->name('leads.show');

    Route::livewire('amenidades', 'pages::panel.amenities')
        ->can('viewAny', Amenity::class)
        ->name('amenities.index');

    Route::livewire('sitio', 'pages::panel.site-settings')
        ->can('update', SiteSetting::class)
        ->name('site-settings.edit');

    Route::livewire('politica-de-datos', 'pages::panel.privacy-policy')
        ->can('viewAny', PrivacyPolicy::class)
        ->name('privacy-policy.index');

    Route::livewire('servidor', 'pages::panel.server')
        ->can('viewServerStatus')
        ->name('server.show');

    Route::livewire('asesores', 'pages::panel.advisors.index')
        ->can('viewAny', Advisor::class)
        ->name('advisors.index');
    Route::livewire('asesores/crear', 'pages::panel.advisors.form')
        ->can('create', Advisor::class)
        ->name('advisors.create');
    Route::livewire('asesores/orden', 'pages::panel.advisors.arrange')
        ->can('arrange', Advisor::class)
        ->name('advisors.arrange');
    Route::livewire('asesores/{advisor}/editar', 'pages::panel.advisors.form')
        ->whereNumber('advisor')
        ->can('update', 'advisor')
        ->name('advisors.edit');
});

require __DIR__.'/settings.php';
