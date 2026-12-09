<?php

namespace App\Enums\Moderation;

/**
 * `reports.reason`.
 */
enum ReportReason: string
{
    case Spam = 'spam';
    case Scam = 'scam';
    case Discrimination = 'discrimination';
    case Misleading = 'misleading';
    case Duplicate = 'duplicate';
    case Inappropriate = 'inappropriate';
    case Other = 'other';
}
