<?php

use App\Console\Commands\ResetUserTwoFactor;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

function resetQuestion(User $user): string
{
    return __('Remove two-factor authentication from :email?', ['email' => $user->email]);
}

it('removes two-factor authentication after confirmation and logs it', function () {
    Log::spy();
    $admin = User::factory()->admin()->create();

    $this->artisan('users:reset-two-factor', ['email' => $admin->email])
        ->expectsConfirmation(resetQuestion($admin), 'yes')
        ->assertSuccessful();

    expect($admin->refresh())
        ->two_factor_secret->toBeNull()
        ->two_factor_recovery_codes->toBeNull()
        ->two_factor_confirmed_at->toBeNull();

    Log::shouldHaveReceived('warning')->once()->withArgs(
        fn (string $message, array $context): bool => $context === ['user_id' => $admin->id, 'email' => $admin->email],
    );
});

it('changes nothing and logs nothing when not confirmed', function () {
    Log::spy();
    $admin = User::factory()->admin()->create();

    $this->artisan('users:reset-two-factor', ['email' => $admin->email])
        ->expectsConfirmation(resetQuestion($admin), 'no')
        ->assertFailed();

    expect($admin->refresh()->two_factor_confirmed_at)->not->toBeNull();
    Log::shouldNotHaveReceived('warning');
});

it('fails for an unknown e-mail', function () {
    $this->artisan('users:reset-two-factor', ['email' => 'nadie@example.com'])->assertFailed();
});

it('has no web route', function () {
    $actions = collect(Route::getRoutes()->getRoutes())
        ->map(fn (Illuminate\Routing\Route $route): string => $route->getActionName().' '.$route->uri());

    expect($actions->filter(fn (string $action): bool => str_contains($action, class_basename(ResetUserTwoFactor::class))
        || str_contains($action, 'reset-two-factor')))->toBeEmpty();
});
