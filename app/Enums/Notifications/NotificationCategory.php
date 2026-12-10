<?php

namespace App\Enums\Notifications;

enum NotificationCategory: string
{
    case Applications = 'applications';
    case Jobs = 'jobs';
    case Messages = 'messages';
    case Interviews = 'interviews';
    case Recommendations = 'recommendations';
    case SavedSearches = 'saved_searches';
    case Security = 'security';
    case System = 'system';
}
