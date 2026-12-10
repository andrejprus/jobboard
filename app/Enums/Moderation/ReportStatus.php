<?php

namespace App\Enums\Moderation;

/**
 * `reports.status`.
 */
enum ReportStatus: string
{
    case Open = 'open';
    case Resolved = 'resolved';
    case Dismissed = 'dismissed';

    public function isResolved(): bool
    {
        return $this !== self::Open;
    }
}
