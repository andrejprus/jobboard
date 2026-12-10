<?php

namespace App\Enums\Companies;

enum CompanyMediaType: string
{
    case Logo = 'logo';
    case Cover = 'cover';
    case Office = 'office';

    public const int OFFICE_PHOTO_LIMIT = 16;

    public function maximumKibibytes(): int
    {
        return match ($this) {
            self::Cover => 10 * 1024,
            self::Logo, self::Office => 5 * 1024,
        };
    }
}
