<?php

namespace App\Http\Controllers\Identity;

use App\Actions\Identity\ManageTwoFactorAuthentication;
use App\Http\Requests\Identity\TwoFactorCodeRequest;
use App\Http\Requests\Identity\TwoFactorSetupRequest;
use App\Http\Resources\Identity\TwoFactorResource;
use App\Services\Identity\BrowserSessions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class TwoFactorController
{
    public function __construct(private ManageTwoFactorAuthentication $factors, private BrowserSessions $sessions) {}

    public function show(Request $request): JsonResponse
    {
        return $this->response(new TwoFactorResource($request->user()->twoFactorEnabled()));
    }

    public function setup(TwoFactorSetupRequest $request): JsonResponse
    {
        $secret = $this->factors->setup($request->user(), $request->session(), $request->validated('password'), $request->ip());

        return $this->response(new TwoFactorResource(false, secret: $secret));
    }

    public function confirm(TwoFactorCodeRequest $request): JsonResponse
    {
        $input = $request->validated();
        [$user, $codes] = $this->factors->enable(
            $request->user(), $request->session(), $input['password'], $input['two_factor_code'], $request->ip(),
        );
        $this->sessions->updateCredentialVersion($request->session(), $user);

        return $this->response(new TwoFactorResource(true, codes: $codes));
    }

    public function replaceRecoveryCodes(TwoFactorCodeRequest $request): JsonResponse
    {
        $input = $request->validated();
        $codes = $this->factors->replaceRecoveryCodes($request->user(), $input['password'], $input['two_factor_code'], $request->ip());

        return $this->response(new TwoFactorResource(true, codes: $codes));
    }

    public function destroy(TwoFactorCodeRequest $request): JsonResponse
    {
        $input = $request->validated();
        $user = $this->factors->disable(
            $request->user(), $request->session(), $input['password'], $input['two_factor_code'], $request->ip(),
        );
        $this->sessions->updateCredentialVersion($request->session(), $user);

        return $this->response(new TwoFactorResource(false));
    }

    private function response(TwoFactorResource $resource): JsonResponse
    {
        return $resource->response()->header('Cache-Control', 'no-store');
    }
}
