<?php

namespace App\Http\Requests\Jobs;

use App\Enums\CandidateProfiles\LanguageProficiency;
use App\Enums\Jobs\MatchingSalaryPeriod;
use App\Rules\Fields;
use App\Rules\ValidCurrencyAmount;
use App\Rules\ValidCurrencyCode;
use App\Support\Jobs\ScreeningQuestions;
use Illuminate\Validation\Rules\Enum;
use SanderMuller\FluentValidation\FluentRule;

final class JobMatchingRules
{
    public static function rules(): array
    {
        return [
            'screening_questions' => FluentRule::list()->nullable()->max(ScreeningQuestions::MAX_QUESTIONS)
                ->each(Fields::text(500)->required()->min(3)->distinct()),
            'matching_requirements' => FluentRule::array([
                'minimum_experience_years', 'maximum_salary', 'salary_currency', 'salary_period', 'work_format',
                'education_level', 'language', 'language_level',
            ])->nullable()->children([
                'minimum_experience_years' => FluentRule::numeric()->nullable()->between(0, 100),
                'maximum_salary' => FluentRule::field()->nullable()->rule(new ValidCurrencyAmount('matching_requirements.salary_currency')),
                'salary_currency' => FluentRule::field()->requiredWith('matching_requirements.maximum_salary')
                    ->nullable()->rule(new ValidCurrencyCode(allowLowercase: true)),
                'salary_period' => FluentRule::field()->requiredWith('matching_requirements.maximum_salary')
                    ->nullable()->enum(MatchingSalaryPeriod::class, fn (Enum $rule) => $rule->only([
                        MatchingSalaryPeriod::Hour, MatchingSalaryPeriod::Month, MatchingSalaryPeriod::Year,
                    ])),
                'work_format' => Fields::text(150)->nullable(),
                'education_level' => Fields::text(150)->nullable(),
                'language' => Fields::text(100)->requiredWith('matching_requirements.language_level')->nullable(),
                'language_level' => FluentRule::field()->requiredWith('matching_requirements.language')
                    ->nullable()->enum(LanguageProficiency::class),
            ]),
        ];
    }
}
