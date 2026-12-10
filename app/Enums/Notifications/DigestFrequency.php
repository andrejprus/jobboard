<?php

namespace App\Enums\Notifications;

enum DigestFrequency: string
{
    case Off = 'off';
    case Daily = 'daily';
    case Weekly = 'weekly';
}
