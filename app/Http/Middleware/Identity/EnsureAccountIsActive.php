<?php

namespace App\Http\Middleware\Identity;

use App\Exceptions\Identity\AccountSuspended;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rejects requests of suspended accounts (`users.blocked_at`) with 403 and ends their session, so blocking
 * an account takes effect on its next request. Place it after `auth:sanctum`.
 */
class EnsureAccountIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->isBlocked()) {
            $token = $request->user()->currentAccessToken();
            if ($token instanceof PersonalAccessToken) {
                $token->delete();
            }

            if ($request->hasSession()) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            throw new AccountSuspended;
        }

        return $next($request);
    }
}
