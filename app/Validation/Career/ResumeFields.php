<?php

namespace App\Validation\Career;

use App\Models\Candidate\Resume;
use App\Validation\Fields;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\Rules\FieldRule;
use SanderMuller\FluentValidation\Rules\StringRule;

final class ResumeFields
{
    public const LOCALE_PATTERN = '/^[a-zA-Z]{2,3}([_-][a-zA-Z]{2,4})?$/';

    public static function title(): StringRule
    {
        return Fields::text(150);
    }

    public static function language(): StringRule
    {
        return Fields::text(16)->regex(self::LOCALE_PATTERN);
    }

    public static function visibility(): FieldRule
    {
        return FluentRule::field()->in(Resume::ACCEPTED_VISIBILITIES);
    }
}
