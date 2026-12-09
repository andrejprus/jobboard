<?php

namespace App\Rules;

final class ValidSalaryRange
{
    /** Compare amounts with the bounds and decimal precision enforced by Fields::amount(). */
    public static function allows(string|int $minimum, string|int $maximum): bool
    {
        return self::minorUnits($minimum) <= self::minorUnits($maximum);
    }

    private static function minorUnits(string|int $amount): int
    {
        [$whole, $fraction] = array_pad(explode('.', (string) $amount, 2), 2, '');

        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
    }
}
