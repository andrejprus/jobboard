<?php

namespace App\Rules;

use App\Support\MinorUnits;

final class ValidSalaryRange
{
    /** Callers validate currency precision separately, including when a draft has no currency yet. */
    public static function allows(string|int $minimum, string|int $maximum): bool
    {
        $low = MinorUnits::fromDecimal($minimum, 4);
        $high = MinorUnits::fromDecimal($maximum, 4);

        return $low !== null && $high !== null && $low <= $high;
    }
}
