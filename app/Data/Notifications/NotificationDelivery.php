<?php

namespace App\Data\Notifications;

final readonly class NotificationDelivery
{
    public function __construct(public int $id, public bool $created) {}
}
