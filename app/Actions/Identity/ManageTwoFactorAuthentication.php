<?php

namespace App\Actions\Identity;

use App\Enums\Identity\AuthenticationAttempt;
use App\Enums\Security\SecurityEventType;
use App\Exceptions\ApiProblem;
use App\Exceptions\Identity\AccountSuspended;
use App\Models\Users\User;
use App\Services\Identity\AuthenticationAttempts;
use App\Services\Identity\BrowserSessions;
use App\Services\Identity\TwoFactorAuthentication;
use App\Services\Security\SecurityEventRecorder;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class ManageTwoFactorAuthentication
{
    private const SETUP = 'identity.two_factor.setup';

    public function __construct(
        private TwoFactorAuthentication $factors,
        private AuthenticationAttempts $attempts,
        private BrowserSessions $sessions,
        private SecurityEventRecorder $security,
    ) {}

    public function setup(User $actor, Session $session, #[\SensitiveParameter] string $password, ?string $ip): string
    {
        $this->limit($actor, $ip);
        $this->verifyPassword($actor, $password);
        ApiProblem::when($actor->twoFactorEnabled(), 409, 'identity.two_factor_already_enabled');
        $secret = $this->factors->newSecret();
        $session->put(self::SETUP, [
            'user_id' => $actor->id, 'secret' => Crypt::encryptString($secret), 'expires' => now()->addMinutes(10)->timestamp,
        ]);
        $this->attempts->clearAccount(AuthenticationAttempt::SecondFactorSettings, $actor->email);

        return $secret;
    }

    /** @return array{User, list<string>} */
    public function enable(User $actor, Session $session, #[\SensitiveParameter] string $password, #[\SensitiveParameter] string $code, ?string $ip): array
    {
        $this->limit($actor, $ip);
        $pending = $session->get(self::SETUP);
        ApiProblem::unless(is_array($pending) && $pending['user_id'] === $actor->id && $pending['expires'] >= now()->timestamp,
            409, 'identity.two_factor_setup_expired');

        $result = DB::transaction(function () use ($actor, $session, $password, $code, $pending): array {
            $user = $this->current($actor, $password);
            ApiProblem::when($user->twoFactorEnabled(), 409, 'identity.two_factor_already_enabled');
            $user->two_factor_secret = Crypt::decryptString($pending['secret']);
            if (preg_match('/\A[0-9]{6}\z/', $code) !== 1) {
                throw ValidationException::withMessages(['two_factor_code' => __('identity.two_factor_invalid')]);
            }
            $this->factors->accept($user, $code);
            $codes = $this->factors->replaceRecoveryCodes($user);
            $user->two_factor_confirmed_at = now();
            $this->rotateCredentialVersion($user, $session);
            $this->security->record(SecurityEventType::TwoFactorEnabled, $user);

            return [$user, $codes];
        }, attempts: 3);
        $session->forget(self::SETUP);
        $this->attempts->clearAccount(AuthenticationAttempt::SecondFactorSettings, $actor->email);

        return $result;
    }

    /** @return list<string> */
    public function replaceRecoveryCodes(User $actor, #[\SensitiveParameter] string $password, #[\SensitiveParameter] string $code, ?string $ip): array
    {
        $this->limit($actor, $ip);
        $codes = DB::transaction(function () use ($actor, $password, $code): array {
            $user = $this->withFactor($actor, $password, $code);
            $codes = $this->factors->replaceRecoveryCodes($user);
            $user->save();
            $this->security->record(SecurityEventType::TwoFactorRecoveryChanged, $user);

            return $codes;
        }, attempts: 3);
        $this->attempts->clearAccount(AuthenticationAttempt::SecondFactorSettings, $actor->email);

        return $codes;
    }

    public function disable(User $actor, Session $session, #[\SensitiveParameter] string $password, #[\SensitiveParameter] string $code, ?string $ip): User
    {
        $this->limit($actor, $ip);
        $user = DB::transaction(function () use ($actor, $session, $password, $code): User {
            $user = $this->withFactor($actor, $password, $code);
            $user->forceFill([
                'two_factor_secret' => null, 'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null, 'two_factor_last_step' => null,
            ]);
            $this->rotateCredentialVersion($user, $session);
            $this->security->record(SecurityEventType::TwoFactorDisabled, $user);

            return $user;
        }, attempts: 3);
        $this->attempts->clearAccount(AuthenticationAttempt::SecondFactorSettings, $actor->email);

        return $user;
    }

    private function limit(User $user, ?string $ip): void
    {
        $this->attempts->take(AuthenticationAttempt::SecondFactorSettings, $user->email, $ip);
    }

    private function current(User $actor, #[\SensitiveParameter] string $password): User
    {
        $user = User::query()->lockForUpdate()->findOrFail($actor->id);
        if ($user->isBlocked()) {
            throw new AccountSuspended;
        }
        ApiProblem::unless($user->two_factor_version === $actor->two_factor_version, 401, 'identity.session_expired');
        $this->verifyPassword($user, $password);

        return $user;
    }

    private function verifyPassword(User $user, #[\SensitiveParameter] string $password): void
    {
        if (! Hash::check($password, $user->getAuthPassword())) {
            throw ValidationException::withMessages(['password' => __('identity.two_factor_password_invalid')]);
        }
    }

    private function withFactor(User $actor, #[\SensitiveParameter] string $password, #[\SensitiveParameter] string $code): User
    {
        $user = $this->current($actor, $password);
        ApiProblem::unless($user->twoFactorEnabled(), 409, 'identity.two_factor_not_enabled');
        $this->factors->accept($user, $code);

        return $user;
    }

    private function rotateCredentialVersion(User $user, Session $session): void
    {
        $user->two_factor_version = Str::random(32);
        $user->setRememberToken(Str::random(60));
        $user->save();
        $user->tokens()->delete();
        if ($this->sessions->isAvailable()) {
            $this->sessions->revokeOthers($user, $session->getId());
        }
    }
}
