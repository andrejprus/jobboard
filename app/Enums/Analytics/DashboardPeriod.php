<?php

namespace App\Enums\Analytics;

enum DashboardPeriod: string
{
    case Today = 'today';
    case Week = 'week';
    case Month = 'month';
    case Year = 'year';
    case All = 'all';
}
