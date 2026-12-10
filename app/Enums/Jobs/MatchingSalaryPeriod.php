<?php

namespace App\Enums\Jobs;

/** Compatibility vocabulary stored in matching_requirements.salary_period. */
enum MatchingSalaryPeriod: string
{
    case Hour = 'hour';
    case Day = 'day';
    case Week = 'week';
    case Month = 'month';
    case Year = 'year';
}
