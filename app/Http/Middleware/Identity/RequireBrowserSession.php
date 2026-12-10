<?php

namespace App\Http\Middleware\Identity;

use App\Exceptions\ApiProblem;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RequireBrowserSession
{
    public function handle(Request $request, Closure $next, string $mode = 'start'): Response
    {
        $signedIn = $mode === 'authenticated';

        if (! $request->hasSession() || ($signedIn && ! $request->user('web')?->is($request->user()))) {
            throw ApiProblem::translated($signedIn ? 403 : 419, 'identity.browser_session_required', code: 'browser_session_required');
        }

        return $next($request);
    }
}
