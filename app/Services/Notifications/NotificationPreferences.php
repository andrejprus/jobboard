<?php

namespace App\Services\Notifications;

use App\Enums\Notifications\NotificationCategory;
use App\Models\Users\User;

final class NotificationPreferences
{
    /** @return array{in_app: array<string, bool>, email: array<string, bool>} */
    public static function for(User $user): array
    {
        $settings = $user->settings?->data ?? [];
        $stored = $settings['notification_in_app'] ?? [];
        $inApp = [];
        foreach (NotificationCategory::cases() as $category) {
            $legacy = self::legacyKey($user, $category->value);
            $inApp[$category->value] = (bool) ($legacy === null ? ($stored[$category->value] ?? true) : ($settings[$legacy] ?? true));
        }

        return [
            'in_app' => $inApp,
            'email' => $user->isEmployer() ? ['applications' => (bool) ($settings['notify_new_applications'] ?? true)] : [],
        ];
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
