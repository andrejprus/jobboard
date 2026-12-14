<?php

namespace App\Http\Middleware;

use App\Support\PageAddress;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class NormalizePageAddress
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('GET') && ! $request->isMethod('HEAD')) {
            return $next($request);
        }

        $uri = $request->getRequestUri();
        $decoded = PageAddress::decode($uri);
        if ($decoded === $uri) {
            // A malformed verification suffix must never fall through to the SPA's catch-all.
            abort_if(preg_match('#^/email/verify/[0-9]+/[a-f0-9]{40}/_/#', $uri) === 1, 403);

            return $next($request);
        }

        // Preserve the exact signed parameter order. Laravel's signed:relative middleware
        // validates QUERY_STRING separately from the parsed input used by controllers.
        [, $query] = explode('?', $decoded, 2);
        parse_str($query, $parameters);
        $server = $request->server->all();
        $server['REQUEST_URI'] = $decoded;
        $server['QUERY_STRING'] = $query;
        unset($server['VAPOR_RAW_QUERY_STRING']);
        $request->initialize($parameters, $request->request->all(), $request->attributes->all(),
            $request->cookies->all(), $request->files->all(), $server, $request->getContent());

        return $next($request);
    }
}
