<?php

namespace App\Enums\Companies;

enum CompanyMediaType: string
{
    case Logo = 'logo';
    case Cover = 'cover';
    case Office = 'office';
    case Team = 'team';
    case Workplace = 'workplace';
    case Equipment = 'equipment';
    case Production = 'production';
    case Event = 'event';
    case Product = 'product';

    public const int OFFICE_PHOTO_LIMIT = 16;

    public function isGallery(): bool
    {
        return $this !== self::Logo && $this !== self::Cover;
    }

    public function maximumKibibytes(): int
    {
        return $this === self::Cover ? 10 * 1024 : 5 * 1024;
    }
}
