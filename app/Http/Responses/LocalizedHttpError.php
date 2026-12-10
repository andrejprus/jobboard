<?php

namespace App\Http\Responses;

use App\Exceptions\ApiProblem;
use App\Exceptions\Identity\AccountSuspended;
use Illuminate\Foundation\Vite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Lang;
use Symfony\Component\HttpFoundation\AcceptHeader;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class LocalizedHttpError
{
    public static function forPage(Request $request, Response $response): Response
    {
        if ($request->is('api', 'api/*') || $request->expectsJson()
            || (! $response->isClientError() && ! $response->isServerError())
            || ($response->isServerError() && config('app.debug'))
            || ! str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')) {
            return $response;
        }

        $status = $response->getStatusCode();
        $locale = self::locale($request);
        $message = __('api_errors.'.self::code($response), locale: $locale);
        $page = compact('status', 'locale', 'message');
        $content = app(Vite::class)->isRunningHot() || is_file(public_path('build/manifest.json'))
            ? view('app', ['httpError' => $page, 'pageTitle' => "$status · $message", 'noIndex' => true])
            : view('errors.localized', $page);
        $response->setContent($content->render());
        $response->headers->remove('Content-Length');
        $response->headers->set('Content-Language', $locale);
        $response->setVary('Accept-Language', false);

        return $response;
    }

    public static function code(Response $response, ?Throwable $exception = null): string
    {
        return match (true) {
            $exception instanceof ApiProblem => $exception->errorCode,
            $exception instanceof AccountSuspended => 'account_suspended',
            default => match ($response->getStatusCode()) {
                400 => 'bad_request',
                401 => 'authentication_required',
                403 => 'forbidden',
                404 => 'not_found',
                405 => 'method_not_allowed',
                409 => 'conflict',
                410 => 'gone',
                412 => 'precondition_failed',
                413 => 'payload_too_large',
                415 => 'unsupported_media_type',
                419 => 'csrf_mismatch',
                422 => 'validation_failed',
                429 => 'rate_limited',
                503 => 'service_unavailable',
                default => $response->isServerError() ? 'internal_error' : 'request_failed',
            },
        };
    }

    public static function locale(Request $request): string
    {
        $locale = $request->attributes->get('api_locale');
        if (is_string($locale)) {
            return $locale;
        }

        foreach (AcceptHeader::fromString($request->headers->get('Accept-Language'))->all() as $item) {
            $language = strtolower(explode('-', str_replace('_', '-', $item->getValue()))[0]);
            if ($item->getQuality() > 0 && preg_match('/\A[a-z]{2,3}\z/', $language)
                && Lang::hasForLocale('api_errors.not_found', $language)) {
                return $language;
            }
        }

        return app()->getLocale();
    }
}
