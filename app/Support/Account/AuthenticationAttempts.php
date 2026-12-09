<?php

namespace App\Support\Account;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

final class AuthenticationAttempts
{
    public function __construct(private readonly Request $request) {}

    /** @return array{string, string} */
    private function keys(string $action, string $email): array
    {
        $source = hash('sha256', (string) $this->request->ip());
        $account = hash('sha256', AccountEmail::normalize($email));

        return ["auth:{$action}:ip:{$source}", "auth:{$action}:account:{$account}"];
    }

    public function take(string $action, string $email, int $perSource, int $perAccount, int $decaySeconds = 60): void
    {
        [$source, $account] = $this->keys($action, $email);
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
        RateLimiter::clear($this->keys($action, $email)[1]);
    }

    public function atAccountLimit(string $action, string $email, int $limit): bool
    {
        return RateLimiter::tooManyAttempts($this->keys($action, $email)[1], $limit);
    }
}
