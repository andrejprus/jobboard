<?php

namespace App\Enums\Companies;

enum HiringStageDurationUnit: string
{
    case Minutes = 'minutes';
    case Hours = 'hours';
    case Days = 'days';
    case Weeks = 'weeks';
}
