<?php

namespace App\Http\Middleware\Identity;

use App\Enums\Identity\Cabinet;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restricts a route to one cabinet, e.g. `role:employer`, `role:candidate` (legacy alias `role:seeker`) or
 * `role:admin`. It compares against User::cabinet(), so administrators have no employer or candidate powers
 * and the other cabinets have no administrator powers.
 */
class EnsureUserHasRole
{
    public function handle(Request $request, Closure $next, string $role): Response
    {
        $cabinet = Cabinet::forRole($role)?->value ?? $role;

        if ($request->user()?->cabinet() !== $cabinet) {
            $audience = $role === Cabinet::Admin->value ? 'administrators' : "{$role}s";

            return response()->json([
                'message' => "This action is only available to {$audience}.",
            ], 403);
        }

        return $next($request);
    }
}
