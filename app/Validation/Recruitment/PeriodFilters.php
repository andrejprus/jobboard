<?php

namespace App\Validation\Recruitment;

use SanderMuller\FluentValidation\FluentRule;

final class PeriodFilters
{
    public static function rules(bool $hasStart): array
    {
        $end = FluentRule::date()->format('Y-m-d')->nullable();

        return [
            'from' => FluentRule::date()->format('Y-m-d')->nullable(),
            'to' => $hasStart ? $end->afterOrEqual('from') : $end,
        ];
    }
}
