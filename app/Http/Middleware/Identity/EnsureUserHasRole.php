<?php

namespace App\Http\Middleware\Identity;

use App\Enums\Identity\Cabinet;
use App\Http\Resources\Support\MessageResource;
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
            $audience = match ($role) {
                'admin' => __('errors.audiences.admin'),
                'employer' => __('errors.audiences.employer'),
                'seeker' => __('errors.audiences.seeker'),
                default => __('errors.audiences.candidate'),
            };

            return (new MessageResource(__('errors.cabinet_forbidden', ['audience' => $audience])))
                ->response($request)->setStatusCode(403);
        }

        return $next($request);
    }
}
