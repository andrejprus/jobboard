<?php

namespace App\Http\Controllers\Identity;

use App\Exceptions\ApiProblem;
use App\Http\Resources\Identity\BrowserSessionsResource;
use App\Http\Resources\Identity\SessionRevocationResource;
use App\Services\Identity\BrowserSessions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class SessionController
{
    public function index(Request $request, BrowserSessions $sessions): JsonResponse
    {
        $available = $sessions->isAvailable();

        $active = $available ? $sessions->active($request->user(), $this->currentSession($request)) : [];

        return (new BrowserSessionsResource($active, $available))->response()->header('Cache-Control', 'no-store');
    }

    public function destroy(Request $request, BrowserSessions $sessions, string $session): Response
    {
        ApiProblem::unless($sessions->isAvailable(), 409, 'identity.database_sessions_required');
        abort_unless($sessions->revoke($request->user(), $this->currentSession($request), $session), 404);

        return response()->noContent();
    }

    public function destroyOthers(Request $request, BrowserSessions $sessions): SessionRevocationResource
    {
        ApiProblem::unless($sessions->isAvailable(), 409, 'identity.database_sessions_required');

        return new SessionRevocationResource($sessions->revokeOthers($request->user(), $this->currentSession($request)));
    }

    private function currentSession(Request $request): ?string
    {
        return $request->hasSession() && $request->user('web')?->is($request->user()) ? $request->session()->getId() : null;
    }
}
