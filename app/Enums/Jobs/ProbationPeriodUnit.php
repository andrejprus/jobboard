<?php

namespace App\Enums\Jobs;

enum ProbationPeriodUnit: string
{
    case Days = 'days';
    case Weeks = 'weeks';
    case Months = 'months';

    public function maximum(): int
    {
        return match ($this) {
            self::Days => 730,
            self::Weeks => 104,
            self::Months => 24,
        };
    }

    /** @return array<string, int> */
    public static function limits(): array
    {
        $limits = [];
        foreach (self::cases() as $unit) {
            $limits[$unit->value] = $unit->maximum();
        }

        return $limits;
    }
}
