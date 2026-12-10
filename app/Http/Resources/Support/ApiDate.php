<?php

namespace App\Http\Resources\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;

final class ApiDate
{
    public static function iso(string|DateTimeInterface|null $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $date = is_string($value) ? CarbonImmutable::parse($value, 'UTC') : $value;

        return $date->format(DateTimeInterface::ATOM);
    }
}
