<?php

namespace App\Rules\Education;

use App\Rules\EntryFields;
use App\Rules\Fields;
use App\Rules\Resumes\ResumeFields;
use SanderMuller\FluentValidation\FluentRule;

final class EducationEntry
{
    public static function rules(): array
    {
        return [
            'institution' => Fields::text(200)->required(),
            'specialty' => Fields::text(150)->nullable(),
            'education_level' => Fields::text(150)->nullable(),
            'description' => Fields::text(5000)->nullable(),
            'qualification' => Fields::text(150)->nullable(),
            'ongoing' => FluentRule::boolean()->nullable(),
            'locale' => FluentRule::regex(ResumeFields::LOCALE_PATTERN)->nullable(),
            ...EntryFields::location(),
            ...EntryFields::period(),
        ];
    }
}
