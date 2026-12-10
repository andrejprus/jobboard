<?php

namespace App\Enums\Identity;

enum AuthenticationAttempt: string
{
    case SignIn = 'login';
    case Register = 'register';
    case RequestPasswordReset = 'forgot';
    case ResetPassword = 'reset';
    case VerifyEmail = 'verify-email';
    case SecondFactor = 'two-factor';
    case SecondFactorSettings = 'two-factor-settings';

    /** @return array{source: int, account: int, seconds: int} */
    public function limits(): array
    {
        return match ($this) {
            self::SignIn => ['source' => 30, 'account' => 5, 'seconds' => 60],
            self::Register => ['source' => 12, 'account' => 3, 'seconds' => 60],
            self::RequestPasswordReset, self::VerifyEmail => ['source' => 15, 'account' => 3, 'seconds' => 300],
            self::ResetPassword => ['source' => 25, 'account' => 8, 'seconds' => 300],
            self::SecondFactor => ['source' => 25, 'account' => 5, 'seconds' => 120],
            self::SecondFactorSettings => ['source' => 25, 'account' => 6, 'seconds' => 300],
        };
    }
}
