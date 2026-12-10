<?php

namespace App\Services\Identity;

use App\Models\Users\User;
use Illuminate\Validation\ValidationException;
use PragmaRX\Google2FA\Google2FA;

final readonly class TwoFactorAuthentication
{
    public function __construct(private Google2FA $totp) {}

    public function newSecret(): string
    {
        return $this->totp->generateSecretKey();
    }

    /** The caller must hold the account's write lock before accepting and saving an authenticator. */
    public function accept(User $user, #[\SensitiveParameter] string $code): void
    {
        $normalized = strtolower(str_replace([' ', '-'], '', $code));
        if (preg_match('/\A[0-9a-f]{32}\z/', $normalized) === 1) {
            $stored = $user->two_factor_recovery_codes ?? [];
            $match = array_search(hash('sha256', $normalized), $stored, true);
            if ($match !== false) {
                unset($stored[$match]);
                $user->two_factor_recovery_codes = array_values($stored);

                return;
            }
        } elseif (preg_match('/\A[0-9]{6}\z/', $normalized) === 1 && is_string($user->two_factor_secret)) {
            $step = $this->totp->verifyKeyNewer(
                $user->two_factor_secret, $normalized, $user->two_factor_last_step ?? 0,
                window: 1, timestamp: intdiv(now()->timestamp, 30),
            );
            if (is_int($step)) {
                $user->two_factor_last_step = $step;

                return;
            }
        }

        throw ValidationException::withMessages(['two_factor_code' => __('identity.two_factor_invalid')]);
    }

    /** @return list<string> */
    public function replaceRecoveryCodes(User $user): array
    {
        $codes = $hashes = [];
        for ($count = 0; $count < 8; $count++) {
            $raw = bin2hex(random_bytes(16));
            $hashes[] = hash('sha256', $raw);
            $codes[] = implode('-', str_split($raw, 8));
        }
        $user->two_factor_recovery_codes = $hashes;

        return $codes;
    }
}
