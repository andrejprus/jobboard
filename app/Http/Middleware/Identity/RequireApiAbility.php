<?php

namespace App\Http\Middleware\Identity;

use App\Enums\Identity\Cabinet;
use App\Enums\Identity\DeviceTokenAbility;
use App\Exceptions\ApiProblem;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

final class RequireApiAbility
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $token = $user?->currentAccessToken();
        if (! $request->bearerToken() || ! ($token instanceof PersonalAccessToken)) {
            return $next($request);
        }

        $abilities = $token->abilities ?? [];
        if (in_array('*', $abilities, true)) {
            return $next($request);
        }

        $path = $request->route()->uri();
        if (in_array($path, ['api/logout', 'api/v1/account/tokens/current', 'api/v1/auth/tokens/current'], true)) {
            return $next($request);
        }

        $ability = $this->requiredAbility($request, $path, $user->cabinetType());
        if ($ability === null || ! in_array($ability->value, $abilities, true)) {
            throw ApiProblem::translated(403, 'identity.api_ability_required', code: 'token_ability_denied');
        }

        return $next($request);
    }

    private function requiredAbility(Request $request, string $path, ?Cabinet $cabinet): ?DeviceTokenAbility
    {
        if (in_array($path, ['api/user', 'api/v1/account/me', 'api/v1/auth/me', 'api/v1/auth/avatar', 'api/v1/auth/avatars/{user}'], true)) {
            return DeviceTokenAbility::AccountRead;
        }

        if ($request->routeIs('auth.recruitment-documents.*')) {
            return DeviceTokenAbility::forCabinet($cabinet, ! $request->isMethodSafe());
        }

        if (str_starts_with($path, 'api/v1/account/') || str_starts_with($path, 'api/v1/auth/')) {
            return null;
        }

        $segments = explode('/', $path, 4);
        $audience = ($segments[1] ?? null) === 'v1' ? Cabinet::tryFrom($segments[2] ?? '') : $cabinet;

        return DeviceTokenAbility::forCabinet($audience, ! $request->isMethodSafe());
    }
}
