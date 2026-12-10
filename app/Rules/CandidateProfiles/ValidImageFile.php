<?php

namespace App\Rules\CandidateProfiles;

use Illuminate\Validation\Rule;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\Rules\ImageRule;

final class ValidImageFile
{
    private const TYPES = ['jpg', 'jpeg', 'png', 'webp'];

    public static function rule(int $maxKilobytes = 5120): ImageRule
    {
        return FluentRule::image()->bail()->max($maxKilobytes)
            ->mimes(...self::TYPES)->extensions(...self::TYPES)
            ->dimensions(Rule::dimensions()->maxWidth(8000)->maxHeight(8000));
    }
}
