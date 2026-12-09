<?php

namespace App\Validation\Career;

use Illuminate\Validation\Rule;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\Rules\FileRule;
use SanderMuller\FluentValidation\Rules\ImageRule;

final class CareerFiles
{
    private const IMAGE_TYPES = ['jpg', 'jpeg', 'png', 'webp'];

    private const ATTACHMENT_TYPES = ['pdf', ...self::IMAGE_TYPES];

    private const MAX_KILOBYTES = 5120;

    public static function image(): ImageRule
    {
        return FluentRule::image()->bail()->max(self::MAX_KILOBYTES)
            ->mimes(...self::IMAGE_TYPES)->extensions(...self::IMAGE_TYPES)
            ->dimensions(Rule::dimensions()->maxWidth(8000)->maxHeight(8000));
    }

    public static function attachment(): FileRule
    {
        return FluentRule::file()->bail()->max(self::MAX_KILOBYTES)
            ->mimes(...self::ATTACHMENT_TYPES)->extensions(...self::ATTACHMENT_TYPES);
    }
}
