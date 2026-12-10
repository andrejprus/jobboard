<?php

namespace App\Enums\Moderation;

enum ReportPriority: string
{
    case Low = 'low';
    case Normal = 'normal';
    case High = 'high';
    case Urgent = 'urgent';
}
