<?php

namespace App\Services\Identity;

use App\Enums\Identity\DeviceTokenAbility;
use App\Enums\Security\SecurityEventType;
use App\Exceptions\ApiProblem;
use App\Exceptions\Identity\AccountSuspended;
use App\Models\Users\User;
use App\Services\Security\SecurityEventRecorder;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Contracts\HasAbilities;
use Laravel\Sanctum\NewAccessToken;
use Laravel\Sanctum\PersonalAccessToken;

final class AccessTokens
{
    public function __construct(private readonly SecurityEventRecorder $security) {}

    public function legacy(User $user): string
    {
        return $this->issue($user, fn (User $current) => $current->createToken(
            'auth_token', array_column($this->availableAbilities($current), 'value'),
        ))->plainTextToken;
    }

    /**
     * @param  list<DeviceTokenAbility>|null  $requestedAbilities
     * @return array{token: string, token_type: string, expires_at: string, abilities: list<string>}
     */
    public function forDevice(User $user, string $device, ?array $requestedAbilities = null, bool $readOnlyByDefault = false): array
    {
        $expiresAt = now()->addDays(30)->startOfSecond();
        $token = $this->issue($user, function (User $current) use ($device, $requestedAbilities, $readOnlyByDefault, $expiresAt) {
            $available = $this->availableAbilities($current);
            $abilities = $requestedAbilities ?? ($readOnlyByDefault ? $this->availableAbilities($current, writes: false) : $available);
            foreach ($abilities as $ability) {
                if (! in_array($ability, $available, true)) {
                    throw ApiProblem::translated(403, 'identity.invalid_token_abilities', code: 'token_abilities_invalid');
                }
            }

            return $current->createToken($device, array_column($abilities, 'value'), $expiresAt);
        });

        return [
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $expiresAt->toISOString(),
            'abilities' => $token->accessToken->abilities,
        ];
    }

    public function listDevices(User $user, int $page, int $perPage): LengthAwarePaginator
    {
        return $user->tokens()->latest('id')
            ->paginate($perPage, ['id', 'name', 'abilities', 'created_at', 'last_used_at', 'expires_at'], page: $page)
            ->appends(['per_page' => $perPage]);
    }

    public function revokeOwnDevice(User $user, int $tokenId): void
    {
        $this->revokeDevice($user, $user->tokens()->findOrFail($tokenId));
    }

    /** Browser sessions use Sanctum's transient token and have no device record to revoke. */
    public static function deviceToken(?HasAbilities $token): ?PersonalAccessToken
    {
        return $token instanceof PersonalAccessToken ? $token : null;
    }

    public function revokeDevice(User $user, PersonalAccessToken $token): void
    {
        $token->delete();
        $this->security->record(SecurityEventType::Logout, $user);
    }

    public function logout(User $user): void
    {
        $this->security->record(SecurityEventType::Logout, $user);

        self::deviceToken($user->currentAccessToken())?->delete();
    }

    private function issue(User $user, Closure $create): NewAccessToken
    {
        return DB::transaction(function () use ($user, $create): NewAccessToken {
            $current = User::query()->lockForUpdate()->findOrFail($user->id);
            if ($current->isBlocked()) {
                throw new AccountSuspended;
            }
            ApiProblem::unless($current->two_factor_version === $user->two_factor_version
                && $current->getAuthPassword() === $user->getAuthPassword(), 409, 'identity.credentials_changed');

            return $create($current);
        }, attempts: 3);
    }

    /** @return list<DeviceTokenAbility> */
    private function availableAbilities(User $user, bool $writes = true): array
    {
        $cabinet = $user->cabinetType();
        $read = DeviceTokenAbility::forCabinet($cabinet, writes: false);
        $write = $writes ? DeviceTokenAbility::forCabinet($cabinet, writes: true) : null;

        return array_values(array_filter([DeviceTokenAbility::AccountRead, $read, $write]));
    }
}
