<?php

namespace App\Rules\Candidates;

use App\Enums\Candidates\CandidateSearchMode;
use App\Enums\Candidates\SkillProficiency;
use App\Enums\JobCategories\ReferenceKind;
use App\Enums\Jobs\SalaryPeriod;
use App\Filters\Geography\LocationFilters;
use App\Models\JobCategories\JobType;
use App\Models\JobCategories\ReferenceEntry;
use App\Queries\JobCategories\NativeReferences;
use App\Rules\CandidateProfiles\ValidLanguageLevel;
use App\Rules\Fields;
use App\Rules\JobCategories\OccupationPath;
use App\Rules\ValidCurrencyAmount;
use App\Rules\ValidCurrencyCode;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\RuleSet;

final class CandidateSearchFilters
{
    public static function rules(): array
    {
        $catalogCode = static function (string $kind) {
            $rule = Rule::exists(ReferenceEntry::class, 'code')->where('kind', $kind)->where('active', true);
            if (in_array($kind, [ReferenceKind::Professions->value, ReferenceKind::Subcategories->value], true)) {
                $rule->where(fn ($query) => $query->whereIn('id', ReferenceEntry::query()
                    ->where('kind', $kind)->withoutInactiveAncestors()->select('id')));
            }

            return FluentRule::string()->nullable()->max(80)->bail()->rule($rule);
        };

        return [
            ...LocationFilters::rules(),
            'skills' => FluentRule::list()->nullable()->children(['*' => FluentRule::integer()->min(1)]),
            'skill_level' => FluentRule::enum(SkillProficiency::class)->nullable(),
            'search_mode' => FluentRule::enum(CandidateSearchMode::class)->nullable(),
            'search' => FluentRule::string()
                ->nullable()
                ->max(255)
                ->bail()
                ->rule(new ValidCandidateSearchExpression),
            'headline' => Fields::text(150)->nullable(),
            'specialization' => Fields::text(150)->nullable(),
            'specialization_id' => Fields::id()->nullable(),
            'profession' => FluentRule::string()
                ->nullable()
                ->max(100),
            'category_key' => $catalogCode(ReferenceKind::Categories->value),
            'subcategory_code' => $catalogCode(ReferenceKind::Subcategories->value),
            'profession_code' => $catalogCode(ReferenceKind::Professions->value),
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
            'certification_id' => Fields::id()->nullable()->bail()->rule(
                Rule::exists(ReferenceEntry::class, 'id')->where('kind', 'certifications')->where('active', true)
            ),
            'certificate' => FluentRule::string()
                ->nullable()
                ->max(150),
            'work_format' => FluentRule::string()
                ->nullable()
                ->max(150),
            'work_format_code' => $catalogCode('work_formats'),
            'employment_type_id' => Fields::id()->nullable()->bail()->rule(NativeReferences::exists(JobType::class)),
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

    /** @return array<string, mixed> */
    public static function validated(array $selection): array
    {
        $filters = RuleSet::from(self::rules())->validate($selection);
        self::resolve($filters);

        return self::normalized($filters);
    }

    public static function resolve(array $filters): array
    {
        if (isset($filters['experience'], $filters['experience_max']) && $filters['experience'] > $filters['experience_max']) {
            throw ValidationException::withMessages(['experience_max' => __('candidate_search.experience_order')]);
        }

        OccupationPath::codes($filters);

        return LocationFilters::resolve($filters);
    }

    /** Normalize only validated fields. Location resolution returns a separate structure. */
    public static function normalized(array $filters): array
    {
        foreach (['specialization_id', 'certification_id'] as $field) {
            if (isset($filters[$field])) {
                $filters[$field] = (int) $filters[$field];
            }
        }

        return $filters;
    }
}
