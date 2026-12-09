<?php

namespace App\Http\Controllers\Identity;

use App\Actions\Identity\VerifyAccountEmail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class VerificationController
{
    public function send(Request $request, VerifyAccountEmail $verification): JsonResponse
    {
        $sent = $verification->send($request->user(), $request->ip());

        return response()->json(['message' => __($sent ? 'identity.verification_sent' : 'identity.already_verified')]);
    }

    public function verify(int $id, string $hash, VerifyAccountEmail $verification): RedirectResponse
    {
        $verification->verify($id, $hash);

        return redirect('/email/verified')->header('Referrer-Policy', 'no-referrer')->header('Cache-Control', 'no-store');
    }
}
