<?php

namespace App\Enums\Jobs;

use App\Enums\HasValues;

enum SalaryPeriod: string
{
    use HasValues;

    case Hourly = 'hourly';
    case Daily = 'daily';
    case Weekly = 'weekly';
    case Monthly = 'monthly';
    case Yearly = 'yearly';

    public function matchingUnit(): MatchingSalaryPeriod
    {
        return match ($this) {
            self::Hourly => MatchingSalaryPeriod::Hour,
            self::Daily => MatchingSalaryPeriod::Day,
            self::Weekly => MatchingSalaryPeriod::Week,
            self::Monthly => MatchingSalaryPeriod::Month,
            self::Yearly => MatchingSalaryPeriod::Year,
        };
    }
}
