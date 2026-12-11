<?php

namespace App\Http\Controllers\Identity;

use App\Actions\Identity\VerifyAccountEmail;
use App\Http\Resources\Support\MessageResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class VerificationController
{
    public function send(Request $request, VerifyAccountEmail $verification): JsonResponse
    {
        $sent = $verification->send($request->user(), $request->ip());

        return (new MessageResource(__($sent ? 'identity.verification_sent' : 'identity.already_verified')))->response();
    }

    public function verify(int $id, string $hash, VerifyAccountEmail $verification): RedirectResponse
    {
        $verification->verify($id, $hash);

        return redirect()->route('web.email.verified')->with('identity_email_verified', true)
            ->header('Referrer-Policy', 'no-referrer')->header('Cache-Control', 'no-store');
    }
}
