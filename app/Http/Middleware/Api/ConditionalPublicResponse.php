<?php

namespace App\Http\Middleware\Api;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ConditionalPublicResponse
{
    public const ROUTES = [
        'audience.public.categories.index',
        'audience.public.enums.index',
        'audience.public.enums.show',
        'audience.public.job-types.index',
        'audience.public.languages.index',
        'audience.public.references.index',
        'audience.public.settings',
        'audience.public.translations.show',
        'audience.public.translations.manifest',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $response instanceof JsonResponse || $response->getStatusCode() !== Response::HTTP_OK
            || ! in_array($request->getMethod(), ['GET', 'HEAD'], true) || ! in_array($request->route()?->getName(), self::ROUTES, true)
            || $request->headers->has('Authorization') || $request->headers->has('Cookie')
            || $request->cookies->count() !== 0 || $request->getUser() !== null || $request->hasSession()
            || $request->user() !== null || $response->headers->getCookies() !== []
            || $request->headers->hasCacheControlDirective('no-store') || $response->headers->hasCacheControlDirective('no-store')) {
            return $response;
        }

        $this->varyByRepresentation($response);

        if ($request->routeIs('audience.public.enums.*')) {
            $response->setCache(['public' => true, 'max_age' => 0, 'must_revalidate' => true]);
        }

        if ($response->getEtag() === null) {
            // Router preparation clears the HEAD body but retains the original JSON in JsonResponse.
            $content = $request->isMethod('HEAD')
                ? json_encode($response->getData(), $response->getEncodingOptions() | JSON_THROW_ON_ERROR)
                : $response->getContent();

            $etag = hash('sha256', implode("\0", [
                $response->headers->get('Content-Type'),
                $response->headers->get('Content-Language'),
                $content,
                ...$response->headers->all('Link'),
            ]));

            // Compression can be applied by the web server after Laravel sends the response.
            $response->setEtag($etag, weak: true);
        }

        $lastModified = $response->headers->get('Last-Modified');
        if ($response->isNotModified($request) && $lastModified !== null) {
            $response->headers->set('Last-Modified', $lastModified);
        }

        return $response;
    }

    private function varyByRepresentation(Response $response): void
    {
        $vary = $response->getVary();

        if (! in_array('*', $vary, true)) {
            $names = [...$vary, 'Accept', 'Accept-Language'];
            $unique = array_combine(array_map(strtolower(...), $names), $names);
            $response->setVary(implode(', ', $unique));
        }
    }
}
