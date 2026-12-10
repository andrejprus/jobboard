<?php

use App\Exceptions\Identity\AccountSuspended;
use App\Http\Middleware\Api\ApiResponseContract;
use App\Http\Middleware\Api\ConditionalPublicResponse;
use App\Http\Middleware\Api\RequestCorrelation;
use App\Http\Middleware\Identity\EnsureUserHasRole;
use App\Http\Middleware\Localization\UseManagedLanguage;
use App\Http\Middleware\SystemHealth\RecordApiMetrics;
use App\Http\Resources\Support\MessageResource;
use App\Http\Resources\Support\ValidationErrorsResource;
use App\Http\Responses\ApiContract;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();
        $middleware->prepend(RequestCorrelation::class);
        $middleware->trimStrings(except: [
            'form.description.*.text',
            'content.formatted.*.text',
            '*_document.*.text',
        ]);
        $middleware->prependToGroup('api', RecordApiMetrics::class);
        $middleware->appendToGroup('api', [ConditionalPublicResponse::class, ApiResponseContract::class, UseManagedLanguage::class]);

        $middleware->alias([
            'role' => EnsureUserHasRole::class,
        ]);

        // API guests get a 401 JSON response (there is no web "login" route to redirect to);
        // page requests are sent to the SPA's login screen.
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('api', 'api/*') ? null : '/login');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(fn (AccountSuspended $error) => (new MessageResource($error->getMessage()))
            ->response()->setStatusCode($error->getStatusCode()));
        $exceptions->render(function (ValidationException $error, Request $request) {
            if ($request->is('api', 'api/*') && $error->response === null) {
                return (new ValidationErrorsResource($error))->response($request)->setStatusCode($error->status);
            }

            return null;
        });
        $exceptions->respond(fn (Response $response, Throwable $error, Request $request) => ApiContract::apply($request, $response, $error));
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api', 'api/*') || $request->expectsJson(),
        );
    })->create();
