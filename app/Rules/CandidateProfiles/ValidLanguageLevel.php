<?php

namespace App\Rules\CandidateProfiles;

use App\Enums\CandidateProfiles\LanguageProficiency;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\Rules\FieldRule;

final class ValidLanguageLevel
{
    public static function rule(): FieldRule
    {
        return FluentRule::enum(LanguageProficiency::class);
    }
}
