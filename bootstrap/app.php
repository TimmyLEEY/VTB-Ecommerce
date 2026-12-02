<?php

use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureSessionIsValid;
use App\Http\Middleware\EnsureUserIsAdmin;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(
    basePath: dirname(__DIR__)
)
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {

        /*
        |--------------------------------------------------------------------------
        | Custom Middleware
        |--------------------------------------------------------------------------
        */

        $middleware->alias([
            'account.active' => EnsureAccountIsActive::class,
            'admin' => EnsureUserIsAdmin::class,
        ]);

        /*
        |--------------------------------------------------------------------------
        | Global Web Session Security
        |--------------------------------------------------------------------------
        */

        $middleware->web(append: [
            EnsureSessionIsValid::class,
        ]);

        /*
        |--------------------------------------------------------------------------
        | Authentication Redirects
        |--------------------------------------------------------------------------
        */

        $middleware->redirectGuestsTo(
            fn (Request $request) => route('login')
        );

        $middleware->redirectUsersTo(
            fn (Request $request) => route('account.index')
        );

    })
    ->withExceptions(function (Exceptions $exceptions): void {

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) =>
                $request->is('api/*') ||
                $request->expectsJson(),
        );

        $exceptions->dontFlash([
    'current_password',
    'password',
    'password_confirmation',
    'token',
]);

    })
    ->create();