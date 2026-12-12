<?php

use App\Exceptions\Identity\AccountSuspended;
use App\Http\Middleware\Api\ApiResponseContract;
use App\Http\Middleware\Api\ConditionalPublicResponse;
use App\Http\Middleware\Api\RequestCorrelation;
use App\Http\Middleware\Identity\EnsureUserHasRole;
use App\Http\Middleware\Identity\HostedPreviewAccess;
use App\Http\Middleware\Localization\UseManagedLanguage;
use App\Http\Middleware\SystemHealth\RecordApiMetrics;
use App\Http\Resources\Support\MessageResource;
use App\Http\Resources\Support\ValidationErrorsResource;
use App\Http\Responses\ApiContract;
use App\Http\Responses\LocalizedHttpError;
use App\Support\Identity\HostedPreview;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\HealthCheck;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

$basePath = dirname(__DIR__);
$app = Application::configure(basePath: $basePath)
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: static fn () => Route::getRoutes()->getByAction(HealthCheck::class)->name('web.health'),
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();
        $middleware->prepend([RequestCorrelation::class, HostedPreviewAccess::class]);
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
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('api', 'api/*') ? null : route('web.workspace', ['cabinet' => 'login'], absolute: false));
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
        $exceptions->respond(fn (Response $response, Throwable $error, Request $request) => LocalizedHttpError::forPage(
            $request, ApiContract::apply($request, $response, $error),
        ));
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api', 'api/*') || $request->expectsJson(),
        );
    })->create();

$app->afterBootstrapping(LoadConfiguration::class, HostedPreview::configure(...));

if (is_file($basePath.'/index.php') && is_file($basePath.'/build/manifest.json')) {
    $app->usePublicPath($basePath);
} elseif (! is_dir($basePath.'/public') && is_dir(dirname($basePath).'/public_html')) {
    $app->usePublicPath(dirname($basePath).'/public_html');
}

return $app;
