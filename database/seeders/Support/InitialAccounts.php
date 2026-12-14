<?php

namespace Database\Seeders\Support;

use App\Models\Companies\Company;
use App\Models\Users\User;
use App\Services\Identity\SignInOptions;
use Database\Factories\Users\UserFactory;
use Illuminate\Database\Eloquent\Builder;

final class InitialAccounts
{
    /** @return array{email: string, password: string} */
    public static function credentials(string $cabinet): array
    {
        if (app()->isLocal() && SignInOptions::configured()) {
            foreach (app(SignInOptions::class)->available('https://jobboard.test', '127.0.0.1') as $option) {
                if ($option['cabinet'] === $cabinet) {
                    return ['email' => $option['email'], 'password' => $option['password']];
                }
            }

            throw new \RuntimeException('Local credentials are unavailable.');
        }

        return config('identity.development_sign_in.'.$cabinet);
    }

    /** @return list<string> */
    public static function employers(): array
    {
        return [InitialAccounts::credentials('employer')['email'], 'hiring-employer@jobboard.test',
            ...array_map(static fn (int $n) => "owner-{$n}@jobboard.test", range(1, 20))];
    }

    /** @return list<string> */
    public static function candidates(): array
    {
        return [InitialAccounts::credentials('candidate')['email'], 'hiring-candidate@jobboard.test',
            ...array_map(static fn (int $n) => "candidate-{$n}@jobboard.test", range(1, 10))];
    }

    /** @return Builder<Company> */
    public static function companies(): Builder
    {
        return Company::query()->whereHas('user', static fn (Builder $users) => $users
            ->employers()->accountAvailable()->whereIn('email', self::employers()));
    }

    /** Earlier local installations used a subdomain. Never duplicate those identities or change their credentials. */
    public static function existing(string $email): ?User
    {
        $parts = explode('@', $email, 2);

        return User::query()->where('email', $email)
            ->when($parts[1] === 'jobboard.test', fn (Builder $accounts) => $accounts
                ->orWhere('email', 'like', $parts[0].'@%.jobboard.test'))->first();
    }

    public static function account(string $email, UserFactory $factory, ?string $name = null): User
    {
        return self::existing($email) ?? $factory->create(array_filter(['email' => $email, 'name' => $name]));
    }
}
