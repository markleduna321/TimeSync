<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->statefulApi(); // Enables Sanctum session-cookie auth for API routes

        $middleware->web(append: [
            \App\Http\Middleware\HandleInertiaRequests::class,
            \Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->alias([
            'password.changed' => \App\Http\Middleware\EnsurePasswordChanged::class,
            'external.token'   => \Laravel\Sanctum\Http\Middleware\CheckAbilities::class,
            'clock.web'        => \App\Http\Middleware\EnsureWebClockInAllowed::class,
            'tracker.token'    => \Laravel\Sanctum\Http\Middleware\CheckForAnyAbility::class,
            'tracker.desktop'  => \App\Http\Middleware\EnsureDesktopClockInAllowed::class,
            'session.only'     => \App\Http\Middleware\RejectApiTokens::class,
            'addon.biometric'  => \App\Http\Middleware\EnsureBiometricAddonEnabled::class,
        ]);

        //
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
