<?php

namespace App\Http\Controllers\Identity;

use App\Http\Resources\Identity\SignInOptionResource;
use App\Services\Identity\SignInOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class SignInOptionsController
{
    public function __invoke(Request $request, SignInOptions $options): JsonResponse
    {
        $trusted = $request->headers->get('Sec-Fetch-Site', 'same-origin') === 'same-origin'
            && ! $request->headers->has('Forwarded') && ! $request->headers->has('X-Forwarded-For')
            && $request->headers->get('Origin', $request->getSchemeAndHttpHost()) === $request->getSchemeAndHttpHost();
        $cards = $trusted ? $options->available($request->getSchemeAndHttpHost(), (string) $request->server('REMOTE_ADDR')) : [];

        return SignInOptionResource::collection($cards)->response()
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cross-Origin-Resource-Policy', 'same-origin');
    }
}
