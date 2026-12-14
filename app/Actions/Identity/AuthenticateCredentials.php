<?php

namespace App\Actions\Identity;

use App\Enums\Identity\AuthenticationAttempt;
use App\Enums\Security\SecurityEventType;
use App\Exceptions\ApiProblem;
use App\Exceptions\Identity\AccountSuspended;
use App\Models\Users\User;
use App\Services\Identity\AuthenticationAttempts;
use App\Services\Identity\SignInOptions;
use App\Services\Identity\TwoFactorAuthentication;
use App\Services\Security\SecurityEventRecorder;
use App\Support\Identity\AccountEmail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class AuthenticateCredentials
{
    public function __construct(
        private readonly AuthenticationAttempts $attempts,
        private readonly SignInOptions $options,
        private readonly SecurityEventRecorder $security,
        private readonly TwoFactorAuthentication $factors,
    ) {}

    public function handle(string $email, #[\SensitiveParameter] string $password, ?string $ip, #[\SensitiveParameter] ?string $code = null): User
    {
        $this->attempts->take(AuthenticationAttempt::SignIn, $email, $ip);
        $user = AccountEmail::query($email)->first();
        $passwordMatches = $user
            ? Hash::check($password, $user->password)
            : $this->consumePasswordHashingTime();

        if (! $user || ! $passwordMatches || ! $this->options->permitsPassword($user->email, $password, $ip)) {
            $this->security->record(SecurityEventType::LoginFailed, $user, $email, [
                'reason' => $user ? 'bad_password' : 'unknown_email',
            ]);
            if ($this->attempts->atAccountLimit(AuthenticationAttempt::SignIn, $email)) {
                $this->security->record(SecurityEventType::Lockout, $user, $email);
            }

            throw ValidationException::withMessages(['email' => [__('jobboard_validation.login_invalid')]]);
        }

        if ($user->isBlocked()) {
            $this->security->record(SecurityEventType::LoginFailed, $user, $email, ['reason' => 'account_suspended']);
            throw new AccountSuspended;
        }

        if ($user->twoFactorEnabled()) {
            $user = $this->verifySecondFactor($user, $code, $ip);
        }

        $this->attempts->clearAccount(AuthenticationAttempt::SignIn, $email);
        User::withoutTimestamps(fn () => $user->forceFill(['last_login_at' => now()])->save());
        $this->security->record(SecurityEventType::LoginSucceeded, $user, $email);

        return $user;
    }

    private function verifySecondFactor(User $user, #[\SensitiveParameter] ?string $code, ?string $ip): User
    {
        if ($code === null) {
            throw ValidationException::withMessages(['two_factor_code' => __('identity.two_factor_required')]);
        }
        $this->attempts->take(AuthenticationAttempt::SecondFactor, $user->email, $ip);

        try {
            $current = DB::transaction(function () use ($user, $code): User {
                $current = User::query()->lockForUpdate()->findOrFail($user->id);
                if ($current->isBlocked()) {
                    throw new AccountSuspended;
                }
                ApiProblem::unless($current->two_factor_version === $user->two_factor_version
                    && $current->getAuthPassword() === $user->getAuthPassword(), 409, 'identity.credentials_changed');
                $this->factors->accept($current, $code);
                $current->save();

                return $current;
            }, attempts: 3);
        } catch (ValidationException $failure) {
            $this->security->record(SecurityEventType::LoginFailed, $user, $user->email, ['reason' => 'invalid_second_factor']);

            throw $failure;
        }
        $this->attempts->clearAccount(AuthenticationAttempt::SecondFactor, $user->email);

        return $current;
    }

    private function consumePasswordHashingTime(): false
    {
        Hash::make(Str::random(32));

        return false;
    }
}
