<?php

namespace App\Actions\Identity;

use App\Enums\Security\SecurityEventType;
use App\Exceptions\Identity\AccountSuspended;
use App\Models\Users\User;
use App\Services\Identity\AuthenticationAttempts;
use App\Services\Security\SecurityEventRecorder;
use App\Support\Identity\AccountEmail;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class AuthenticateCredentials
{
    public function __construct(
        private readonly AuthenticationAttempts $attempts,
        private readonly SecurityEventRecorder $security,
    ) {}

    public function handle(string $email, #[\SensitiveParameter] string $password, ?string $ip): User
    {
        $this->attempts->take('login', $email, $ip, perSource: 30, perAccount: 5);
        $user = AccountEmail::query($email)->first();
        $passwordMatches = $user
            ? Hash::check($password, $user->password)
            : $this->consumePasswordHashingTime();

        if (! $user || ! $passwordMatches) {
            $this->security->record(SecurityEventType::LoginFailed, $user, $email, [
                'reason' => $user ? 'bad_password' : 'unknown_email',
            ]);
            if ($this->attempts->atAccountLimit('login', $email, 5)) {
                $this->security->record(SecurityEventType::Lockout, $user, $email);
            }

            throw ValidationException::withMessages(['email' => [__('jobboard_validation.login_invalid')]]);
        }

        if ($user->isBlocked()) {
            $this->security->record(SecurityEventType::LoginFailed, $user, $email, ['reason' => 'account_suspended']);
            throw new AccountSuspended;
        }

        $this->attempts->clearAccount('login', $email);
        User::withoutTimestamps(fn () => $user->forceFill(['last_login_at' => now()])->save());
        $this->security->record(SecurityEventType::LoginSucceeded, $user, $email);

        return $user;
    }

    private function consumePasswordHashingTime(): false
    {
        Hash::make(Str::random(32));

        return false;
    }
}
