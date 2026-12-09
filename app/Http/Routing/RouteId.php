<?php

namespace App\Http\Routing;

final class RouteId
{
    /** @return array<string, string> */
    public static function constraints(string ...$parameters): array
    {
        static $pattern;
        $pattern ??= self::pattern();

        return array_fill_keys($parameters, $pattern);
    }

    private static function pattern(): string
    {
        $maximum = (string) PHP_INT_MAX;
        $length = strlen($maximum);
        $ranges = [$maximum, '[0-9]{1,'.($length - 1).'}'];

        // The first differing digit of an integer with maximal length must be lower.
        foreach (str_split($maximum) as $position => $digit) {
            if ($digit === '0') {
                continue;
            }

            $prefix = substr($maximum, 0, $position);
            $ranges[] = $prefix.'[0-'.((int) $digit - 1).'][0-9]{'.($length - $position - 1).'}';
        }

        return '0*(?:'.implode('|', $ranges).')';
    }
}
