<?php

namespace App\Actions\Users;

use App\Actions\Notifications\SendCabinetNotification;
use App\Data\Notifications\NotificationContext;
use App\Enums\Notifications\NotificationCategory;
use App\Models\Users\User;
use App\Services\Audit\AuditLogger;
use App\Services\Users\UserAdministration;

final readonly class NotifyUser
{
    public function __construct(
        private UserAdministration $administration,
        private SendCabinetNotification $notifications,
        private AuditLogger $audit,
    ) {}

    public function handle(User $actor, User $target, string $title, string $message, ?string $key, ?array $document = null, NotificationCategory $category = NotificationCategory::System): void
    {
        $this->administration->withTarget($actor, $target, function (User $account) use ($actor, $title, $message, $key, $document, $category): void {
            $delivery = $this->notifications->handle($account, $title, $message, $key === null ? null : "admin:{$actor->id}:{$key}", $document, new NotificationContext($category));
            if ($delivery->created) {
                $this->audit->record('user.notify', $account, ['notification_id' => $delivery->id]);
            }
        }, allowsSelf: true);
    }
}
