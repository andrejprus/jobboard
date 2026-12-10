<?php

namespace App\Http\Middleware\Api;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

final class RequestCorrelation
{
    public const ATTRIBUTE = 'request_id';

    public const HEADER = 'X-Request-ID';

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->is('api', 'api/*')) {
            return $next($request);
        }

        $values = $request->headers->all(self::HEADER);
        $requestId = count($values) === 1 && preg_match('/\A[A-Za-z0-9][A-Za-z0-9._-]{0,63}\z/', $values[0]) === 1
            ? $values[0]
            : Str::uuid()->toString();

        $request->attributes->set(self::ATTRIBUTE, $requestId);
        $response = Context::scope(fn (): Response => $next($request), [self::ATTRIBUTE => $requestId]);
        $response->headers->set(self::HEADER, $requestId);

        return $response;
    }
}
