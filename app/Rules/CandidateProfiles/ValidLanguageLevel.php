<?php

namespace App\Rules\CandidateProfiles;

use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\Rules\FieldRule;

final class ValidLanguageLevel
{
    private const LEVELS = ['A1', 'A2', 'B1', 'B2', 'C1', 'C2', 'native'];

    public static function rule(): FieldRule
    {
        return FluentRule::field()->in(self::LEVELS);
    }
}
