<?php

namespace App\Support\Jobs;

use Carbon\CarbonImmutable;
use DateTimeInterface;

final class ApplicationDeadline
{
    public static function isDateOnly(string $value): bool
    {
        return strlen($value) === 10;
    }

    public static function instant(string $value): ?CarbonImmutable
    {
        if (preg_match('/\A(\d{4})-(\d{2})-(\d{2})(?:T(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d(?:\.\d{1,6})?)?(?:Z|[+-](?:[01]\d|2[0-3]):[0-5]\d))?\z/', $value, $date) !== 1
            || ! checkdate((int) $date[2], (int) $date[3], (int) $date[1])) {
            return null;
        }

        return self::isDateOnly($value) ? self::endOfDay($value) : CarbonImmutable::parse($value);
    }

    public static function endOfDay(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date)->endOfDay();
    }

    public static function hasPassed(string $value): bool
    {
        return self::instant($value)?->isPast() ?? true;
    }

    public static function filterTimestamp(mixed $value): ?int
    {
        if ($value === null) {
            return null;
        }

        $deadline = is_string($value) ? self::instant($value) : null;

        return $deadline === null ? PHP_INT_MIN : self::microseconds($deadline);
    }

    public static function microseconds(DateTimeInterface $instant): int
    {
        return $instant->getTimestamp() * 1_000_000 + (int) $instant->format('u');
    }
}
