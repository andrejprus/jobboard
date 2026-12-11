<?php

namespace Database\Seeders\Support;

use Faker\Provider\Lorem;

final class FactoryCompanyCopy extends Lorem
{
    public static function isPlaceholder(?string $text): bool
    {
        $words = preg_split('/[\s.,!?]+/', strtolower(trim((string) $text)), flags: PREG_SPLIT_NO_EMPTY);

        return count($words) >= 5 && array_diff($words, self::$wordList) === [];
    }
}
