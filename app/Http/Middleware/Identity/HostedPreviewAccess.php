<?php

namespace App\Http\Middleware\Identity;

use App\Support\Identity\HostedPreview;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

final class HostedPreviewAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! app()->bound(HostedPreview::class)) {
            return $next($request);
        }

        $preview = app(HostedPreview::class);
        if (! $preview->available()) {
            $response = new Response('', 503);
            if ($request->isMethod('GET') && $request->header('Sec-Fetch-Mode') === 'navigate') {
                $response->headers->setCookie(Cookie::create(HostedPreview::COOKIE, '', 1, '/', null, true, false));
            }
        } else {
            Route::matched(static function (RouteMatched $event) use ($preview): void {
                $request = $event->request;
                abort_if($request->headers->has('Authorization') || $request->getRealMethod() !== $request->method(), 403);
                if ($request->isMethod('POST')) {
                    abort_unless($event->route->named('auth.logout')
                        || ($event->route->named('auth.login') && $preview->accepts($request->input('email'))), 403);

                    return;
                }

                abort_unless(in_array($request->method(), ['GET', 'HEAD'], true), 403);
                abort_if($event->route->named(
                    'verification.verify', 'auth.sessions.*', 'account.sessions.*', 'auth.tokens.*', 'auth.two-factor.*',
                    'audience.admin.seo.indexing.*', 'audience.admin.translation-workspace.provider-settings.*',
                ), 403);
            });

            // Login events, analytics and other writes triggered by reads must never persist.
            // The browser session and rate limits live in isolated files outside this transaction.
            $connection = DB::connection();
            $connection->beginTransaction();
            try {
                $response = $next($request);
            } finally {
                $connection->rollBack();
            }
        }

        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->setVary('Cookie', false);

        return $response;
    }
}
