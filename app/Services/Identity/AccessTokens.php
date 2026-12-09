<?php

namespace App\Services\Identity;

use App\Enums\Security\SecurityEventType;
use App\Models\Users\User;
use App\Services\Security\SecurityEventRecorder;
use Laravel\Sanctum\PersonalAccessToken;

final class AccessTokens
{
    public function __construct(private readonly SecurityEventRecorder $security) {}

    public function legacy(User $user): string
    {
        return $user->createToken('auth_token')->plainTextToken;
    }

    /** @return array{token: string, token_type: string, expires_at: string} */
    public function forDevice(User $user, string $device): array
    {
        $expiresAt = now()->addDays(30)->startOfSecond();

        return [
            'token' => $user->createToken($device, expiresAt: $expiresAt)->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $expiresAt->toISOString(),
        ];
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
}
