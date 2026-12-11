<?php

namespace App\Actions\Notifications;

use App\Data\Notifications\NotificationContext;
use App\Data\Notifications\NotificationDelivery;
use App\Enums\Notifications\NotificationCategory;
use App\Exceptions\ApiProblem;
use App\Models\Notifications\CabinetNotification;
use App\Models\Users\User;
use Illuminate\Support\Facades\DB;

final class SendCabinetNotification
{
    public function handle(User $recipient, string $title, string $message, ?string $deliveryKey = null, ?array $document = null, ?NotificationContext $context = null): NotificationDelivery
    {
        $attributes = [
            'user_id' => $recipient->id,
            'title' => $title,
            'message' => $message,
            'message_document' => $document === null ? null : json_encode($document, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'delivery_key' => $deliveryKey,
            'category' => ($context->category ?? NotificationCategory::System)->value,
            'related_id' => $context?->relatedId,
            'company_id' => $context?->companyId,
            'created_at' => now(),
            'updated_at' => now(),
        ];

        if ($deliveryKey === null) {
            return new NotificationDelivery(CabinetNotification::query()->insertGetId($attributes), true);
        }

        return DB::transaction(function () use ($recipient, $deliveryKey, $attributes): NotificationDelivery {
            $created = CabinetNotification::query()->insertOrIgnore($attributes) === 1;
            $notification = CabinetNotification::query()
                ->where(['user_id' => $recipient->id, 'delivery_key' => $deliveryKey])
                ->firstOrFail(['id', 'title', 'message', 'message_document', 'category', 'related_id', 'company_id']);

            ApiProblem::when(
                $notification->title !== $attributes['title'] || $notification->message !== $attributes['message']
                    || $notification->message_document !== $attributes['message_document']
                    || $notification->category !== $attributes['category']
                    || $notification->related_id !== $attributes['related_id']
                    || $notification->company_id !== $attributes['company_id'],
                409,
                'admin_validation.notification_key_conflict',
            );

            return new NotificationDelivery((int) $notification->id, $created);
        }, attempts: 3);
    }
}
