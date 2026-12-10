<?php

namespace App\Http\Middleware\Identity;

use App\Exceptions\Identity\AccountSuspended;
use App\Exceptions\ApiProblem;
use App\Services\Identity\BrowserSessions;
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
    public function __construct(private readonly BrowserSessions $sessions) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user?->isBlocked()) {
            $token = $user->currentAccessToken();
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

        if ($user && $request->hasSession() && ! ($user->currentAccessToken() instanceof PersonalAccessToken)
            && ! $this->sessions->isCurrent($request->session(), $user)) {
            Auth::guard('web')->logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            throw ApiProblem::translated(401, 'identity.session_expired', code: 'session_expired');
        }

        return $next($request);
    }
}
