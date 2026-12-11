<?php

namespace App\Http\Responses;

use App\Exceptions\ApiProblem;
use App\Exceptions\Identity\AccountSuspended;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse as LaravelJsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Lang;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\AcceptHeader;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class ApiContract
{
    public const MEDIA_TYPE = 'application/vnd.jobboard.v1+json';

    private const PAGINATION = ['current_page', 'last_page', 'per_page', 'total', 'from', 'to', 'has_more', 'next_before', 'next_after', 'next_cursor', 'prev_cursor'];

    public static function apply(Request $request, Response $response, ?Throwable $exception = null): Response
    {
        if ($exception !== null && $response instanceof JsonResponse && ($response->isClientError() || $response->isServerError())) {
            $body = $response instanceof LaravelJsonResponse ? $response->getData() : json_decode((string) $response->getContent());
            if (is_object($body) && isset($body->exception, $body->file, $body->line)) {
                unset($body->exception, $body->file, $body->line, $body->trace);
                $response->setData($body);
            }
        }

        if (! $request->is('api/v1', 'api/v1/*')) {
            if (($request->is('api', 'api/*') || $request->expectsJson()) && $response instanceof JsonResponse) {
                self::localizeStandardError($request, $response, $exception);
            }

            return $response;
        }

        $response->headers->set('X-API-Version', '1');
        $code = null;
        if ($response->isClientError() || $response->isServerError()) {
            $code = $response->headers->get('X-Error-Code') ?? LocalizedHttpError::code($response, $exception);
            $response->headers->set('X-Error-Code', $code);
        }

        if (! $response instanceof JsonResponse || $response->headers->get('Content-Type') !== 'application/json'
            || $response->headers->has('Content-Disposition') || $response->isEmpty()) {
            return $response;
        }

        $response->setVary('Accept', false);
        $preferred = AcceptHeader::fromString($request->headers->get('Accept'))->first();
        if ($preferred?->getValue() !== self::MEDIA_TYPE || $preferred->getQuality() === 0.0) {
            self::localizeStandardError($request, $response, $exception);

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

    private static function localizeStandardError(Request $request, JsonResponse $response, ?Throwable $exception): void
    {
        if ($exception === null || $response->isSuccessful() || $response->isEmpty()
            || $exception instanceof ApiProblem || $exception instanceof AccountSuspended
            || $exception instanceof ValidationException || $exception instanceof HttpResponseException) {
            return;
        }

        $status = $response->getStatusCode();
        $genericStatus = in_array($status, [400, 401, 403, 404, 405, 419, 429], true);
        $explicitMessage = ! $response->isServerError() && $exception instanceof HttpExceptionInterface
            && $exception->getPrevious() === null && $exception->getMessage() !== ''
            && ! in_array($status, [400, 401, 404, 405, 419, 429], true);
        if ($explicitMessage || (! $genericStatus && ! $response->isServerError() && $exception->getMessage() !== '')) {
            return;
        }

        $body = $response instanceof LaravelJsonResponse ? $response->getData() : json_decode((string) $response->getContent());
        if (! is_object($body) || ! isset($body->message)) {
            return;
        }

        $locale = LocalizedHttpError::locale($request);
        $key = $exception instanceof AuthenticationException
            ? 'runtime.api.unauthenticated'
            : 'api_errors.'.LocalizedHttpError::code($response, $exception);
        $body->message = __($key, locale: $locale);
        $response->setData($body);
        $response->headers->set('Content-Language', $locale);
        $response->setVary('Accept-Language', false);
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

    private static function error(Request $request, Response $response, mixed $body, string $code, ?Throwable $exception): array
    {
        $locale = LocalizedHttpError::locale($request);
        $response->headers->set('Content-Language', $locale);
        $response->setVary('Accept-Language', false);
        $details = $response->getStatusCode() === 422 ? (object) ($body->errors ?? []) : (object) [];
        $message = match (true) {
            $exception instanceof ApiProblem => $exception->getMessage(),
            $code === 'validation_failed' && isset($body->errors, $body->message) => $body->message,
            str_contains($code, '.') && Lang::has($code, $locale) => __($code, locale: $locale),
            default => __('api_errors.'.$code, locale: $locale),
        };

        return ['error' => ['code' => $code, 'message' => $message, 'details' => $details]];
    }
}
