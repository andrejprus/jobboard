<?php

namespace App\Actions\Notifications;

use App\Data\Notifications\NotificationDelivery;
use App\Models\Users\User;
use Illuminate\Support\Facades\DB;

final class SendCabinetNotification
{
    public function handle(User $recipient, string $title, string $message, ?string $deliveryKey = null): NotificationDelivery
    {
        $attributes = [
            'user_id' => $recipient->id,
            'title' => $title,
            'message' => $message,
            'delivery_key' => $deliveryKey,
            'created_at' => now(),
            'updated_at' => now(),
        ];

        if ($deliveryKey === null) {
            return new NotificationDelivery(DB::table('cabinet_notifications')->insertGetId($attributes), true);
        }

        return DB::transaction(function () use ($recipient, $deliveryKey, $attributes): NotificationDelivery {
            $created = DB::table('cabinet_notifications')->insertOrIgnore($attributes) === 1;
            $notification = DB::table('cabinet_notifications')
                ->where(['user_id' => $recipient->id, 'delivery_key' => $deliveryKey])
                ->firstOrFail(['id', 'title', 'message']);

            abort_if(
                $notification->title !== $attributes['title'] || $notification->message !== $attributes['message'],
                409,
                __('admin_validation.notification_key_conflict'),
            );

            return new NotificationDelivery((int) $notification->id, $created);
        }, attempts: 3);
    }
}
