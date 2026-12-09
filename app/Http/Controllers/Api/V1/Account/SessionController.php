<?php

namespace App\Http\Controllers\Api\V1\Account;

use App\Support\Account\BrowserSessions;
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
            'sessions' => $available ? $sessions->active($request->user(), $request) : [],
        ]])->header('Cache-Control', 'no-store');
    }

    public function destroy(Request $request, BrowserSessions $sessions, string $session): Response
    {
        abort_unless($sessions->isAvailable(), 409, 'Session management requires database sessions.');
        abort_unless($sessions->revoke($request->user(), $request, $session), 404);

        return response()->noContent();
    }

    public function destroyOthers(Request $request, BrowserSessions $sessions): JsonResponse
    {
        abort_unless($sessions->isAvailable(), 409, 'Session management requires database sessions.');

        return response()->json(['data' => ['revoked' => $sessions->revokeOthers($request->user(), $request)]]);
    }
}
