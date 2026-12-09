<?php

namespace App\Http\Controllers\Api\V1\Account;

use App\Models\User;
use App\Support\Account\AuthenticationAttempts;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

final class VerificationController
{
    public function send(Request $request, AuthenticationAttempts $attempts): JsonResponse
    {
        $user = $request->user();
        if ($user->hasVerifiedEmail()) {
            return response()->json(['message' => 'This email address is already verified.']);
        }

        $attempts->take('verify-email', $user->email, perSource: 15, perAccount: 3, decaySeconds: 300);
        try {
            $user->sendEmailVerificationNotification();
        } catch (Throwable $failure) {
            logger()->warning('Email verification notification failed.', ['type' => $failure::class]);
            abort(503, 'Verification email could not be sent. Try again later.');
        }

        return response()->json(['message' => 'Verification email sent.']);
    }

    public function verify(int $id, string $hash): RedirectResponse
    {
        $user = User::query()->find($id);
        abort_unless($user && ! $user->isBlocked() && hash_equals(sha1($user->getEmailForVerification()), $hash), 403);

        $changed = User::query()->whereKey($id)->where('email', $user->email)->whereNull('blocked_at')->whereNull('email_verified_at')
            ->update(['email_verified_at' => now()]);

        if ($changed === 1) {
            event(new Verified($user->refresh()));
        }

        return redirect('/email/verified')->header('Referrer-Policy', 'no-referrer')->header('Cache-Control', 'no-store');
    }
}
