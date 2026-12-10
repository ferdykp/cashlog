<?php

use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Sentry\Laravel\Integration;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();
        $middleware->append(SecurityHeaders::class);
        // Android's Web Share Target POST cannot include the SPA's CSRF token.
        $middleware->validateCsrfTokens(except: ['share-target']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Error tracking aktif otomatis setelah `composer require sentry/sentry-laravel`
        // dan SENTRY_LARAVEL_DSN diisi. Tanpa paketnya, baris ini dilewati.
        if (class_exists(Integration::class)) {
            Integration::handles($exceptions);
        }
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
