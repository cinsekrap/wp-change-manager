<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            \Illuminate\Support\Facades\Route::prefix('connector/v1')
                ->middleware(['throttle:connector', \Illuminate\Routing\Middleware\SubstituteBindings::class])
                ->group(__DIR__.'/../routes/connector.php');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            \App\Http\Middleware\RedirectToInstaller::class,
            \App\Http\Middleware\ContentSecurityPolicy::class,
        ]);
        $middleware->alias([
            'admin' => \App\Http\Middleware\RequireAdmin::class,
            'super_admin' => \App\Http\Middleware\RequireSuperAdmin::class,
            'mfa' => \App\Http\Middleware\RequireMfa::class,
            'installer' => \App\Http\Middleware\InstallerAccess::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
