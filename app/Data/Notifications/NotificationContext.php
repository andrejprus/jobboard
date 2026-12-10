<?php

namespace App\Data\Notifications;

use App\Enums\Notifications\NotificationCategory;

final readonly class NotificationContext
{
    public function __construct(
        public NotificationCategory $category,
        public ?int $relatedId = null,
        public ?int $companyId = null,
    ) {}
}
