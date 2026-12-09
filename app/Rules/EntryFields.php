<?php

namespace App\Rules;

use SanderMuller\FluentValidation\FluentRule;

final class EntryFields
{
    public static function period(): array
    {
        return [
            'starts_at' => FluentRule::date()->nullable()->format('Y-m-d'),
            'ends_at' => FluentRule::date()->nullable()->format('Y-m-d'),
        ];
    }

    public static function location(): array
    {
        return [
            'country_code' => Fields::text(8)->nullable(),
            'region_id' => Fields::id()->nullable(),
            'city_id' => Fields::id()->nullable(),
            'country' => Fields::text(100)->nullable(),
            'city' => Fields::text(120)->nullable(),
        ];
    }
}
