<?php

namespace App\Enums\Notifications;

enum RecruitmentNotificationSource: string
{
    case Activity = 'event';
    case Application = 'application';
    case Task = 'task';
    case Notice = 'notice';

    /** @var array<string, NotificationCategory> */
    public const array ACTIVITY_CATEGORIES = [
        'application' => NotificationCategory::Applications,
        'offer' => NotificationCategory::Applications,
        'interview' => NotificationCategory::Interviews,
        'job' => NotificationCategory::Jobs,
        'saved_search' => NotificationCategory::SavedSearches,
    ];

    public static function activityCategory(string $subjectType): NotificationCategory
    {
        return self::ACTIVITY_CATEGORIES[$subjectType] ?? NotificationCategory::System;
    }

    public function dateColumn(): string
    {
        return $this === self::Task ? 'due_at' : 'created_at';
    }

    public function key(int $id): string
    {
        return $this->value.'-'.$id;
    }
}
