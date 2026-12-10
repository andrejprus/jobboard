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
use Laravel\Sanctum\NewAccessToken;
use Laravel\Sanctum\PersonalAccessToken;

final class AccessTokens
{
    public function __construct(private readonly SecurityEventRecorder $security) {}

    public function legacy(User $user): string
    {
        return $this->issue($user, fn (User $current) => $current->createToken('auth_token', $this->availableAbilities($current)))->plainTextToken;
    }

    /**
     * @param  list<string>|null  $requestedAbilities
     * @return array{token: string, token_type: string, expires_at: string, abilities: list<string>}
     */
    public function forDevice(User $user, string $device, ?array $requestedAbilities = null, bool $readOnlyByDefault = false): array
    {
        $available = $this->availableAbilities($user);
        $abilities = $requestedAbilities ?? ($readOnlyByDefault ? $this->availableAbilities($user, writes: false) : $available);
        if (array_diff($abilities, $available) !== []) {
            throw ApiProblem::translated(403, 'identity.invalid_token_abilities', code: 'token_abilities_invalid');
        }

        $expiresAt = now()->addDays(30)->startOfSecond();

        return [
            'token' => $this->issue($user, fn (User $current) => $current->createToken($device, $abilities, $expiresAt))->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $expiresAt->toISOString(),
            'abilities' => $abilities,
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

    public function revokeDevice(User $user, PersonalAccessToken $token): void
    {
        $token->delete();
        $this->security->record(SecurityEventType::Logout, $user);
    }

    public function logout(User $user): void
    {
        $this->security->record(SecurityEventType::Logout, $user);

        $token = $user->currentAccessToken();
        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }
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

    /** @return list<string> */
    private function availableAbilities(User $user, bool $writes = true): array
    {
        $cabinet = $user->cabinet();
        $read = DeviceTokenAbility::forCabinet($cabinet, writes: false);
        $write = $writes ? DeviceTokenAbility::forCabinet($cabinet, writes: true) : null;

        return array_values(array_filter([DeviceTokenAbility::AccountRead->value, $read?->value, $write?->value]));
    }
}
