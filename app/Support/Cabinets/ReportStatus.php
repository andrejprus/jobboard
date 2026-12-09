<?php

namespace App\Support\Cabinets;

/**
 * `reports.status`.
 */
enum ReportStatus: string
{
    case Open = 'open';
    case Resolved = 'resolved';
    case Dismissed = 'dismissed';
}
