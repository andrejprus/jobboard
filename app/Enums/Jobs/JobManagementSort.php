<?php

namespace App\Enums\Jobs;

enum JobManagementSort: string
{
    case PublishedAt = 'published_at';
    case ExpiresAt = 'expires_at';
    case Title = 'title';
    case ViewsCount = 'views_count';
    case ApplicationsCount = 'applications_count';
    case Priority = 'priority';
}
