<?php

namespace App\Actions\Identity;

use App\Enums\Identity\AuthenticationAttempt;
use App\Models\Users\User;
use App\Services\Identity\AuthenticationAttempts;
use Illuminate\Auth\Events\Verified;
use Throwable;

final class VerifyAccountEmail
{
    public function __construct(private readonly AuthenticationAttempts $attempts) {}

    public function send(User $user, ?string $ip): bool
    {
        if ($user->hasVerifiedEmail()) {
            return false;
        }

        $this->attempts->take(AuthenticationAttempt::VerifyEmail, $user->email, $ip);
        try {
            $user->sendEmailVerificationNotification();
        } catch (Throwable $failure) {
            logger()->warning('Email verification notification failed.', ['type' => $failure::class]);
            abort(503, __('identity.verification_unavailable'));
        }

        return true;
    }

    public function verify(int $id, string $hash): void
    {
        $user = User::query()->find($id);
        abort_unless($user && ! $user->isBlocked() && hash_equals(sha1($user->getEmailForVerification()), $hash), 403);

        $changed = User::query()->whereKey($id)->where('email', $user->email)->whereNull('blocked_at')->whereNull('email_verified_at')
            ->update(['email_verified_at' => now()]);

        if ($changed === 1) {
            event(new Verified($user->refresh()));
        }
    }
}
