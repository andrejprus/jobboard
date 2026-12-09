<?php

namespace App\Rules;

use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\Rules\FileRule;

final class CareerFiles
{
    private const IMAGE_TYPES = ['jpg', 'jpeg', 'png', 'webp'];

    private const ATTACHMENT_TYPES = ['pdf', ...self::IMAGE_TYPES];

    private const MAX_KILOBYTES = 5120;

    public static function attachment(): FileRule
    {
        return FluentRule::file()->bail()->max(self::MAX_KILOBYTES)
            ->mimes(...self::ATTACHMENT_TYPES)->extensions(...self::ATTACHMENT_TYPES);
    }
}
