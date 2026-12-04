<?php

use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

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
    Route::livewire('proyectos/{project}', 'pages::panel.projects.show')
        ->whereNumber('project')
        ->can('view', 'project')
        ->name('projects.show');
    Route::livewire('proyectos/{project}/editar', 'pages::panel.projects.form')
        ->whereNumber('project')
        ->can('update', 'project')
        ->name('projects.edit');
});

require __DIR__.'/settings.php';
