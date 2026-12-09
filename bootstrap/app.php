<?php

use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\UseManagedLanguage;
use App\Support\Admin\RecordApiMetrics;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();
        $middleware->prependToGroup('api', RecordApiMetrics::class);
        $middleware->appendToGroup('api', UseManagedLanguage::class);

        $middleware->alias([
            'role' => EnsureUserHasRole::class,
        ]);

        // API guests get a 401 JSON response (there is no web "login" route to redirect to);
        // page requests are sent to the SPA's login screen.
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('api', 'api/*') ? null : '/login');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api', 'api/*') || $request->expectsJson(),
        );
    })->create();
