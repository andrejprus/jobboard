<?php

namespace App\Actions\Notifications;

use App\Models\Users\User;
use App\Services\Notifications\NotificationPreferences;
use Illuminate\Support\Facades\DB;

final class UpdateNotificationPreferences
{
    /** @param array{in_app?: array<string, bool|int|string>, email?: array{applications?: bool|int|string}} $changes */
    public function run(User $actor, array $changes): array
    {
        return DB::transaction(function () use ($actor, $changes): array {
            User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
            $setting = $actor->settings()->firstOrNew();
            $stored = $setting->data ?? [];
            foreach ($changes['in_app'] ?? [] as $category => $enabled) {
                $legacy = NotificationPreferences::legacyKey($actor, $category);
                if ($legacy === null) {
                    $stored['notification_in_app'][$category] = (bool) $enabled;
                } else {
                    $stored[$legacy] = (bool) $enabled;
                }
            }
            if ($actor->isEmployer() && isset($changes['email']['applications'])) {
                $stored['notify_new_applications'] = (bool) $changes['email']['applications'];
            }
            $setting->data = $stored;
            $setting->save();
            $actor->setRelation('settings', $setting);

            return NotificationPreferences::for($actor);
        }, attempts: 3);
    }
}
