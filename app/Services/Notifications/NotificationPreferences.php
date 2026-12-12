<?php

namespace App\Services\Notifications;

use App\Enums\Notifications\DigestFrequency;
use App\Enums\Notifications\NotificationCategory;
use App\Models\Users\User;

final class NotificationPreferences
{
    /** @return array{in_app: array<string, bool>, email: array<string, bool>, search_digest:string} */
    public static function for(User $user): array
    {
        $settings = $user->settings->data ?? [];
        $stored = $settings['notification_in_app'] ?? [];
        $frequency = self::digestFrequency($user, $settings);
        $inApp = [];
        foreach (NotificationCategory::cases() as $category) {
            $legacy = self::legacyKey($user, $category->value);
            $inApp[$category->value] = (bool) ($legacy === null ? ($stored[$category->value] ?? true) : ($settings[$legacy] ?? true));
        }

        return [
            'in_app' => $inApp,
            'search_digest' => $frequency->value,
            'email' => $user->isEmployer() ? ['applications' => (bool) ($settings['notify_new_applications'] ?? true)] : [],
        ];
    }

    /** @param array<string, mixed> $settings */
    public static function digestFrequency(User $user, array $settings): DigestFrequency
    {
        if (! is_string($settings['search_digest_address'] ?? null)
            || ! is_int($settings['search_digest_since'] ?? null)
            || $settings['search_digest_since'] < 1
            || ! is_string($settings['search_digest'] ?? null)
            || ! hash_equals(self::digestAddress($user), $settings['search_digest_address'])) {
            return DigestFrequency::Off;
        }

        return DigestFrequency::tryFrom($settings['search_digest']) ?? DigestFrequency::Off;
    }

    public static function digestAddress(User $user): string
    {
        return hash_hmac('sha256', $user->getKey()."\0".$user->email, (string) config('app.key'));
    }

    /** @return list<string> */
    public static function hidden(User $user): array
    {
        return array_keys(array_filter(self::for($user)['in_app'], static fn (bool $enabled): bool => ! $enabled));
    }

    public static function legacyKey(User $user, string $category): ?string
    {
        return match ($category) {
            NotificationCategory::Messages->value => 'notify_messages',
            NotificationCategory::Applications->value => $user->isSeeker() ? 'notify_application_updates' : null,
            default => null,
        };
    }
}
