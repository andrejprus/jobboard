<?php

namespace App\Http\Controllers\Identity;

use App\Actions\Identity\AuthenticateCredentials;
use App\Enums\Identity\DeviceTokenAbility;
use App\Http\Requests\Identity\IssueClientTokenRequest;
use App\Http\Requests\Identity\IssueScopedClientTokenRequest;
use App\Http\Requests\Identity\ListClientTokensRequest;
use App\Http\Resources\Identity\AccessTokenResource;
use App\Http\Resources\Identity\AccountResource;
use App\Http\Resources\Identity\DeviceTokenResource;
use App\Queries\Identity\AccountDetails;
use App\Services\Identity\AccessTokens;
use App\Services\Identity\Cabinets;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

final class ClientTokenController
{
    public function store(IssueClientTokenRequest $request, AuthenticateCredentials $authenticate, AccessTokens $tokens): JsonResponse
    {
        return $this->issue($request, $authenticate, $tokens, scoped: false);
    }

    public function storeScoped(IssueScopedClientTokenRequest $request, AuthenticateCredentials $authenticate, AccessTokens $tokens): JsonResponse
    {
        return $this->issue($request, $authenticate, $tokens, scoped: true);
    }

    public function index(ListClientTokensRequest $request, AccessTokens $tokens): JsonResponse
    {
        $devices = $tokens->listDevices($request->user(), (int) $request->validated('page', 1), (int) $request->validated('per_page', 25));

        return DeviceTokenResource::collection($devices)->response()->header('Cache-Control', 'no-store');
    }

    public function show(Request $request, AccountDetails $accounts): JsonResponse
    {
        $user = $accounts->withPhoto($request->user());

        return (new AccountResource($user, Cabinets::abilitiesFor($user)))->response()->header('Cache-Control', 'no-store');
    }

    public function destroy(Request $request, AccessTokens $tokens): Response
    {
        $token = $request->user()->currentAccessToken();
        abort_unless($token instanceof PersonalAccessToken, 403);

        $tokens->revokeDevice($request->user(), $token);

        return response()->noContent();
    }

    public function destroyOwn(Request $request, int $token, AccessTokens $tokens): Response
    {
        $tokens->revokeOwnDevice($request->user(), $token);

        return response()->noContent();
    }

    private function issue(IssueClientTokenRequest $request, AuthenticateCredentials $authenticate, AccessTokens $tokens, bool $scoped): JsonResponse
    {
        $data = $request->validated();
        $user = $authenticate->handle($data['email'], $data['password'], $request->ip(), $data['two_factor_code'] ?? null);
        $abilities = isset($data['abilities']) ? array_map(DeviceTokenAbility::from(...), $data['abilities']) : null;
        $issued = $tokens->forDevice($user, $data['device_name'], $abilities, readOnlyByDefault: $scoped);

        return (new AccessTokenResource($issued, includeAbilities: $scoped))->response()
            ->setStatusCode(201)->header('Cache-Control', 'no-store');
    }
}
