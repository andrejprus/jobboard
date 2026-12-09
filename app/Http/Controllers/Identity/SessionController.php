<?php

namespace App\Http\Controllers\Identity;

use App\Services\Identity\BrowserSessions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class SessionController
{
    public function index(Request $request, BrowserSessions $sessions): JsonResponse
    {
        $available = $sessions->isAvailable();

        return response()->json(['data' => [
            'available' => $available,
            'sessions' => $available ? $sessions->active($request->user(), $this->currentSession($request)) : [],
        ]])->header('Cache-Control', 'no-store');
    }

    public function destroy(Request $request, BrowserSessions $sessions, string $session): Response
    {
        abort_unless($sessions->isAvailable(), 409, __('identity.database_sessions_required'));
        abort_unless($sessions->revoke($request->user(), $this->currentSession($request), $session), 404);

        return response()->noContent();
    }

    public function destroyOthers(Request $request, BrowserSessions $sessions): JsonResponse
    {
        abort_unless($sessions->isAvailable(), 409, __('identity.database_sessions_required'));

        return response()->json(['data' => ['revoked' => $sessions->revokeOthers($request->user(), $this->currentSession($request))]]);
    }

    private function currentSession(Request $request): ?string
    {
        return $request->hasSession() && $request->user('web')?->is($request->user()) ? $request->session()->getId() : null;
    }
}
