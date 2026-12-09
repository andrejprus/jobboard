<?php

namespace App\Http\Controllers\Identity;

use App\Actions\Identity\AuthenticateCredentials;
use App\Http\Requests\Identity\IssueClientTokenRequest;
use App\Http\Resources\Identity\AccountResource;
use App\Services\Identity\AccessTokens;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

final class ClientTokenController
{
    public function store(IssueClientTokenRequest $request, AuthenticateCredentials $authenticate, AccessTokens $tokens): JsonResponse
    {
        $data = $request->validated();
        $user = $authenticate->handle($data['email'], $data['password'], $request->ip());

        return response()->json(['data' => $tokens->forDevice($user, $data['device_name'])], 201)
            ->header('Cache-Control', 'no-store');
    }

    public function show(Request $request): JsonResponse
    {
        return (new AccountResource($request->user()))->response()->header('Cache-Control', 'no-store');
    }

    public function destroy(Request $request, AccessTokens $tokens): Response
    {
        $token = $request->user()->currentAccessToken();
        abort_unless($token instanceof PersonalAccessToken, 403);

        $tokens->revokeDevice($request->user(), $token);

        return response()->noContent();
    }
}
