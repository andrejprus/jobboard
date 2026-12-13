<?php

namespace App\Http\Responses;

use App\Exceptions\ApiProblem;
use App\Exceptions\Identity\AccountSuspended;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Lang;
use Symfony\Component\HttpFoundation\AcceptHeader;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class LocalizedHttpError
{
    /**
     * @template T of Response
     *
     * @param  T  $response
     * @return T
     */
    public static function forPage(Request $request, Response $response): Response
    {
        if ($request->is('api', 'api/*') || $request->expectsJson()
            || (! $response->isClientError() && ! $response->isServerError())
            || ! str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')) {
            return $response;
        }

        $status = $response->getStatusCode();
        $locale = self::locale($request);
        $description = 'runtime.error_page.descriptions.'.$status;
        $message = Lang::has($description, $locale)
            ? __($description, locale: $locale)
            : __('api_errors.'.self::code($response), locale: $locale);
        $missingJob = $status === 404 && $request->routeIs('web.jobs.show');
        $publicNotFound = $status === 404 && $request->routeIs('web.jobs.show', 'web.public.company', 'web.discovery.*');
        $robots = $publicNotFound ? 'noindex, follow' : 'noindex, nofollow';
        $titleKey = 'runtime.error_page.'.($missingJob ? 'job_not_found' : 'titles.'.$status);
        $title = Lang::has($titleKey, $locale) ? __($titleKey, locale: $locale) : __('runtime.error_page.generic', locale: $locale);
        $retry = in_array($status, [408, 419, 429, 500, 502, 503, 504], true) && $request->isMethod('GET');
        $signIn = $status === 401;
        $recovery = compact('status', 'locale', 'robots', 'title', 'message', 'retry', 'signIn');
        $content = '';
        if (! $request->isMethod('HEAD')) {
            if ($request->isMethod('GET') && ($status === 403 || ($status === 404 && $request->routeIs('web.public.not-found')))) {
                try {
                    $content = view('app', ['pageTitle' => $title, 'noIndex' => true, 'robotsDirective' => $robots, 'recovery' => $recovery])->render();
                } catch (Throwable) {
                    // Keep the static recovery document available when the application shell fails.
                }
            }
            $content = $content === '' ? view('errors.localized', $recovery)->render() : $content;
        }
        $response->setContent($content);
        $response->headers->remove('Content-Length');
        $response->headers->set('Content-Language', $locale);
        $response->headers->set('X-Robots-Tag', $robots);
        $response->headers->set('Cache-Control', 'private, no-store');
        if ($status === 403) {
            $response->headers->set('Referrer-Policy', 'no-referrer');
        }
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
        $requested = $request->is('api', 'api/*') || $request->expectsJson() ? null : $request->query('lang');
        if (is_string($requested) && preg_match('/\A[a-z]{2,3}\z/', $requested)
            && Lang::hasForLocale('runtime.error_page.generic', $requested)) {
            return $requested;
        }
        $locale = $request->attributes->get('api_locale');
        if (is_string($locale) && Lang::hasForLocale('runtime.error_page.generic', $locale)) {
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
