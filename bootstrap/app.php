<?php

use App\Http\Middleware\BlockSearchEnginesOnStaging;
use App\Http\Middleware\DisableLiteSpeedCache;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\RequireTwoFactorForAdmins;
use App\Http\Middleware\SetReferrerPolicy;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Outermost, so every response gets them: errors, redirects and maintenance too.
        $middleware->prepend([DisableLiteSpeedCache::class, BlockSearchEnginesOnStaging::class]);

        $middleware->web(append: [EnsureUserIsActive::class, SetReferrerPolicy::class]);

        $middleware->alias([
            'two-factor.admin' => RequireTwoFactorForAdmins::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
