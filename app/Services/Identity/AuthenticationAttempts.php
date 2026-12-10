<?php

namespace App\Services\Identity;

use App\Enums\Identity\AuthenticationAttempt;
use App\Support\Identity\AccountEmail;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

final class AuthenticationAttempts
{
    private function accountKey(AuthenticationAttempt $action, string $email): string
    {
        $account = hash('sha256', AccountEmail::normalize($email));

        return "auth:{$action->value}:account:{$account}";
    }

    public function take(AuthenticationAttempt $action, string $email, ?string $ip): void
    {
        $source = 'auth:'.$action->value.':ip:'.hash('sha256', (string) $ip);
        $account = $this->accountKey($action, $email);
        $policy = $action->limits();
        $limits = [$source => $policy['source'], $account => $policy['account']];
        foreach ($limits as $key => $limit) {
            if (RateLimiter::tooManyAttempts($key, $limit)) {
                throw new TooManyRequestsHttpException(max(1, RateLimiter::availableIn($key)), __('api_errors.rate_limited'));
            }
        }

        foreach ($limits as $key => $limit) {
            if (RateLimiter::hit($key, $policy['seconds']) > $limit) {
                throw new TooManyRequestsHttpException(max(1, RateLimiter::availableIn($key)), __('api_errors.rate_limited'));
            }
        }
    }

    public function clearAccount(AuthenticationAttempt $action, string $email): void
    {
        RateLimiter::clear($this->accountKey($action, $email));
    }

    public function atAccountLimit(AuthenticationAttempt $action, string $email): bool
    {
        return RateLimiter::tooManyAttempts($this->accountKey($action, $email), $action->limits()['account']);
    }
}
