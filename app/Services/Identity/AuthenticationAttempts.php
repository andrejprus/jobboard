<?php

namespace App\Services\Identity;

use App\Support\Identity\AccountEmail;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

final class AuthenticationAttempts
{
    private function accountKey(string $action, string $email): string
    {
        $account = hash('sha256', AccountEmail::normalize($email));

        return "auth:{$action}:account:{$account}";
    }

    public function take(string $action, string $email, ?string $ip, int $perSource, int $perAccount, int $decaySeconds = 60): void
    {
        $source = 'auth:'.$action.':ip:'.hash('sha256', (string) $ip);
        $account = $this->accountKey($action, $email);
        foreach ([$source => $perSource, $account => $perAccount] as $key => $limit) {
            if (RateLimiter::tooManyAttempts($key, $limit)) {
                throw new TooManyRequestsHttpException(max(1, RateLimiter::availableIn($key)), 'Too many attempts. Try again shortly.');
            }
        }

        RateLimiter::hit($source, $decaySeconds);
        RateLimiter::hit($account, $decaySeconds);
    }

    public function clearAccount(string $action, string $email): void
    {
        RateLimiter::clear($this->accountKey($action, $email));
    }

    public function atAccountLimit(string $action, string $email, int $limit): bool
    {
        return RateLimiter::tooManyAttempts($this->accountKey($action, $email), $limit);
    }
}
