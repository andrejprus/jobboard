<?php

namespace App\Http\Middleware\Identity;

use App\Exceptions\ApiProblem;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

final class RequireDeviceToken
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->bearerToken() || ! ($request->user()?->currentAccessToken() instanceof PersonalAccessToken)) {
            throw ApiProblem::translated(403, 'identity.api_token_required', code: 'api_token_required');
        }

        return $next($request);
    }
}
