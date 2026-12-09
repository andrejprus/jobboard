<?php

namespace App\Http\Controllers\Api\V1\Account;

use App\Models\User;
use App\Support\Account\AccountEmail;
use App\Support\Account\AuthenticationAttempts;
use App\Support\Account\BrowserSessions;
use App\Support\Account\Passwords;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

final class PasswordController
{
    public function requestLink(Request $request, AuthenticationAttempts $attempts): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'string', 'email', 'max:255']]);
        $attempts->take('forgot', $data['email'], perSource: 15, perAccount: 3, decaySeconds: 300);

        $email = AccountEmail::query($data['email'])->value('email') ?? AccountEmail::normalize($data['email']);
        try {
            Password::sendResetLink(['email' => $email]);
        } catch (Throwable $failure) {
            logger()->warning('Password recovery notification failed.', ['type' => $failure::class]);
        }

        return response()->json(['message' => 'If an account exists for that email, a reset link will be sent.']);
    }

    public function reset(Request $request, AuthenticationAttempts $attempts, BrowserSessions $sessions): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'token' => ['required', 'string', 'max:128'],
            'password' => Passwords::rules(),
        ]);
        $attempts->take('reset', $data['email'], perSource: 25, perAccount: 8, decaySeconds: 300);
        $data['email'] = AccountEmail::query($data['email'])->value('email') ?? AccountEmail::normalize($data['email']);

        $updated = null;
        $status = DB::transaction(function () use ($data, $sessions, &$updated) {
            return Password::reset($data, function (User $user, string $password) use ($sessions, &$updated) {
                $user->forceFill(['password' => $password])->setRememberToken(Str::random(60));
                $user->save();
                $sessions->revokeAll($user);
                $updated = $user;
            });
        }, attempts: 3);

        if ($status !== Password::PASSWORD_RESET || $updated === null) {
            throw ValidationException::withMessages(['email' => ['This password reset link is invalid or has expired.']]);
        }

        if ($request->hasSession() && $request->user('web')?->is($updated)) {
            Auth::guard('web')->logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }
        event(new PasswordReset($updated));

        return response()->json(['message' => 'Your password has been reset. Sign in with your new password.']);
    }
}
