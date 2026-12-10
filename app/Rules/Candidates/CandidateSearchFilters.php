<?php

namespace App\Rules\Candidates;

use App\Enums\Candidates\SkillProficiency;
use App\Enums\Candidates\CandidateSearchMode;
use App\Enums\Jobs\SalaryPeriod;
use App\Filters\Geography\LocationFilters;
use App\Queries\JobCategories\NativeReferences;
use App\Rules\CandidateProfiles\ValidLanguageLevel;
use App\Rules\Fields;
use App\Rules\ValidCurrencyAmount;
use App\Rules\ValidCurrencyCode;
use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Database\Query\Builder;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use SanderMuller\FluentValidation\FluentRule;

final class CandidateSearchFilters
{
    public static function rules(): array
    {
        $catalogCode = fn (string $kind) => FluentRule::string()->nullable()->max(80)->bail()
            ->rule(Rule::exists('reference_entries', 'code')->where('kind', $kind)->where('active', true)
                ->where(fn (Builder $query) => ReferenceCatalog::excludeInactiveAncestors($query, $kind)));

        return [
            ...LocationFilters::rules(),
            'skills' => FluentRule::list()->nullable()->max(50)->each(FluentRule::integer()->min(1)),
            'skill_level' => FluentRule::enum(SkillProficiency::class)->nullable(),
            'search_mode' => FluentRule::enum(CandidateSearchMode::class)->nullable(),
            'search' => FluentRule::string()
                ->nullable()
                ->max(255)
                ->bail()
                ->rule(new ValidCandidateSearchExpression),
            'headline' => Fields::text(150)->nullable(),
            'specialization' => Fields::text(150)->nullable(),
            'profession' => FluentRule::string()
                ->nullable()
                ->max(100),
            'profession_code' => $catalogCode('professions'),
            'country' => FluentRule::string()
                ->nullable()
                ->max(100),
            'city' => FluentRule::string()
                ->nullable()
                ->max(100),
            'qualification' => FluentRule::string()
                ->nullable()
                ->max(100),
            'experience' => FluentRule::numeric()
                ->nullable()
                ->min(0)
                ->max(100),
            'experience_level_code' => $catalogCode('experience_levels'),
            'experience_max' => FluentRule::numeric()->nullable()->min(0)->max(100),
            'relocate' => FluentRule::boolean()
                ->nullable(),
            'language' => FluentRule::string()
                ->nullable()
                ->max(100),
            'language_code' => $catalogCode('languages'),
            'language_level' => ValidLanguageLevel::rule()->nullable(),
            'education' => FluentRule::string()
                ->nullable()
                ->max(150),
            'education_level_code' => $catalogCode('education_levels'),
            'certificate' => FluentRule::string()
                ->nullable()
                ->max(150),
            'work_format' => FluentRule::string()
                ->nullable()
                ->max(150),
            'work_format_code' => $catalogCode('work_formats'),
            'employment_type_id' => Fields::id()->nullable()->bail()->rule(NativeReferences::exists('job_types', 'employment_types')),
            'updated_since' => FluentRule::date()->nullable()->format('Y-m-d'),
            'has_resume' => FluentRule::boolean()->nullable(),
            'has_portfolio' => FluentRule::boolean()->nullable(),
            'available_by' => FluentRule::field()
                ->nullable()
                ->rule('date_format:Y-m-d'),
            'salary_max' => FluentRule::field()->nullable()->rule(new ValidCurrencyAmount('currency')),
            'salary_period' => FluentRule::enum(SalaryPeriod::class)->nullable(),
            'currency' => FluentRule::field()
                ->requiredWith('salary_max')
                ->nullable()
                ->rule(new ValidCurrencyCode(allowLowercase: true)),
        ];
    }

    public static function resolve(array $filters): array
    {
        if (isset($filters['experience'], $filters['experience_max']) && $filters['experience'] > $filters['experience_max']) {
            throw ValidationException::withMessages(['experience_max' => __('candidate_search.experience_order')]);
        }

        return LocationFilters::resolve($filters);
    }
}
