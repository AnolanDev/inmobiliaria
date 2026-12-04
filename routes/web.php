<?php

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
});

require __DIR__.'/settings.php';
