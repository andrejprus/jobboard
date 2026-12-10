<?php

namespace App\Http\Responses;

use App\Exceptions\ApiProblem;
use App\Exceptions\Identity\AccountSuspended;
use Illuminate\Http\JsonResponse as LaravelJsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Lang;
use Symfony\Component\HttpFoundation\AcceptHeader;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class ApiContract
{
    public const MEDIA_TYPE = 'application/vnd.jobboard.v1+json';

    private const PAGINATION = ['current_page', 'last_page', 'per_page', 'total', 'from', 'to', 'has_more', 'next_before', 'next_after', 'next_cursor', 'prev_cursor'];

    public static function apply(Request $request, Response $response, ?Throwable $exception = null): Response
    {
        if (! $request->is('api/v1', 'api/v1/*')) {
            return $response;
        }

        $response->headers->set('X-API-Version', '1');
        $code = null;
        if ($response->isClientError() || $response->isServerError()) {
            $code = $response->headers->get('X-Error-Code') ?? self::errorCode($response, $exception);
            $response->headers->set('X-Error-Code', $code);
        }

        if (! $response instanceof JsonResponse || $response->headers->get('Content-Type') !== 'application/json'
            || $response->headers->has('Content-Disposition') || $response->isEmpty()) {
            return $response;
        }

        $response->setVary('Accept', false);
        $preferred = AcceptHeader::fromString($request->headers->get('Accept'))->first();
        if ($preferred?->getValue() !== self::MEDIA_TYPE || $preferred->getQuality() === 0.0) {
            return $response;
        }

        $body = $response instanceof LaravelJsonResponse ? $response->getData() : json_decode((string) $response->getContent());
        $response->setData($code === null ? self::success($body) : self::error($request, $response, $body, $code, $exception));
        $response->headers->set('Content-Type', self::MEDIA_TYPE);
        if ($request->isMethod('HEAD')) {
            $response->setContent(null);
        }

        return $response;
    }

    private static function success(mixed $body): array
    {
        if (! is_object($body) || ! property_exists($body, 'data')) {
            return ['data' => $body, 'meta' => (object) [], 'links' => (object) []];
        }

        $fields = (array) $body;
        $meta = (array) ($fields['meta'] ?? []);
        $links = $fields['links'] ?? (object) [];
        unset($fields['data'], $fields['meta'], $fields['links']);
        $meta += $fields;
        $pagination = array_intersect_key($meta, array_flip(self::PAGINATION));
        if ($pagination !== []) {
            $meta = array_diff_key($meta, $pagination);
            $meta['pagination'] = $pagination;
        }

        return ['data' => $body->data, 'meta' => (object) $meta, 'links' => (object) $links];
    }

    private static function errorCode(Response $response, ?Throwable $exception): string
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

    private static function error(Request $request, Response $response, mixed $body, string $code, ?Throwable $exception): array
    {
        $locale = $request->attributes->get('api_locale') ?? self::fallbackLocale($request);
        $response->headers->set('Content-Language', $locale);
        $response->setVary('Accept-Language', false);
        $details = $response->getStatusCode() === 422 ? (object) ($body->errors ?? []) : (object) [];
        $message = match (true) {
            $response->isServerError() => __('api_errors.'.$code, locale: $locale),
            $exception instanceof ApiProblem => $exception->getMessage(),
            $code === 'validation_failed' && isset($body->errors, $body->message) => $body->message,
            str_contains($code, '.') && Lang::has($code, $locale) => __($code, locale: $locale),
            default => __('api_errors.'.$code, locale: $locale),
        };

        return ['error' => ['code' => $code, 'message' => $message, 'details' => $details]];
    }

    private static function fallbackLocale(Request $request): string
    {
        foreach ($request->getLanguages() as $locale) {
            $language = strtolower(explode('_', $locale)[0]);
            if (Lang::hasForLocale('api_errors.not_found', $language)) {
                return $language;
            }
        }

        return app()->getLocale();
    }
}
