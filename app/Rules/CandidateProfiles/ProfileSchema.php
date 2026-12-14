<?php

namespace App\Rules\CandidateProfiles;

use App\Models\JobCategories\Category;
use App\Models\JobCategories\JobType;
use App\Models\Skills\Skill;
use App\Queries\JobCategories\NativeReferences;
use App\Rules\CareerFiles;
use App\Rules\Education\EducationEntry;
use App\Rules\EntryFields;
use App\Rules\Fields;
use App\Rules\Resumes\ResumeFields;
use App\Rules\ValidCurrencyAmount;
use App\Rules\ValidPhoneNumber;
use App\Services\Certifications\CertificationEntry;
use App\Services\Settings\CandidatePrivacy;
use App\Support\CandidateProfiles\WorkAchievements;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\Rules\StringRule;

final class ProfileSchema
{
    public const PROFILE_CATALOGS = [
        'preferences.category_ids' => Category::class,
        'preferences.job_type_ids' => JobType::class,
    ];

    public const ENTRY_CATALOGS = ['skill_ids' => Skill::class];

    public const OCCUPATION = [
        'category_key' => ['categories', 'code'],
        'subcategory_code' => ['subcategories', 'code'],
        'profession_code' => ['professions', 'code'],
    ];

    public const PROFESSIONAL_REFERENCES = [
        ...self::OCCUPATION,
        'specialization_id' => ['positions', 'id'],
        'additional_profession_codes' => ['professions', 'code'],
        'experience_level_code' => ['experience_levels', 'code'],
        'industry_ids' => ['industries', 'id'],
    ];

    public const ENTRY_REFERENCES = [
        'certificate' => ['certification_id' => ['certifications', 'id']],
        'work' => [...self::OCCUPATION, 'position_code' => ['positions', 'code'], 'specialization_id' => ['positions', 'id']],
        'education' => ['education_level_code' => ['education_levels', 'code']],
        'language' => [
            'proficiency' => ['language_levels', 'code'],
            'speaking' => ['language_levels', 'code'],
            'writing' => ['language_levels', 'code'],
            'reading' => ['language_levels', 'code'],
            'listening' => ['language_levels', 'code'],
        ],
    ];

    public const PROFILE_NARRATIVE_LIMITS = ['about' => 5000, 'achievements' => 4000, 'recommendations' => 4000];

    public const ENTRY_NARRATIVE_LIMITS = [
        'work' => ['description' => 5000, 'duties' => 5000, 'achievements' => WorkAchievements::MAX_LENGTH],
        'education' => ['description' => 5000],
        'portfolio' => ['description' => 5000],
    ];

    public static function profileRules(int $headlineMax): array
    {
        $rules = [
            'first_name' => Fields::text(100)->nullable(),
            'last_name' => Fields::text(100)->nullable(),
            'avatar' => FluentRule::field()->missing(),
            'headline' => Fields::text($headlineMax)->nullable(),
            ...self::narrativeRules(self::PROFILE_NARRATIVE_LIMITS),
            'contact_email' => Fields::email(254)->rfcCompliant()->nullable(),
            ...EntryFields::location(),
            'locale' => FluentRule::regex(ResumeFields::LOCALE_PATTERN)->nullable(),
            'phone' => FluentRule::string()->nullable()->rule(new ValidPhoneNumber),
            'specialization' => Fields::text(150)->nullable(),
            'profession' => Fields::text(150)->nullable(),
            'category_key' => Fields::text(80)->nullable(),
            'subcategory_code' => Fields::text(80)->nullable(),
            'profession_code' => Fields::text(80)->nullable(),
            'specialization_id' => Fields::id()->nullable(),
            'additional_profession_codes' => FluentRule::list()->nullable(),
            'additional_profession_codes.*' => Fields::text(80)->required()->distinct(),
            'experience_level_code' => Fields::text(80)->nullable(),
            'industry_ids' => FluentRule::list()->nullable(),
            'industry_ids.*' => Fields::id()->required()->distinct(),
            'qualification' => Fields::text(100)->nullable(),
            'experience_years' => FluentRule::numeric()->nullable()->min(0)->max(100),
            'other_links' => FluentRule::array()->nullable(),
            'other_links.*' => self::url(),
        ];

        foreach (array_diff(CandidatePrivacy::CONTACTS, ['phone', 'other_links']) as $contact) {
            $hosts = match ($contact) {
                'linkedin' => ['linkedin.com', '.linkedin.com'],
                'github' => ['github.com', 'www.github.com'],
                'gitlab' => ['gitlab.com', 'www.gitlab.com'],
                'behance' => ['behance.net', 'www.behance.net'],
                'dribbble' => ['dribbble.com', 'www.dribbble.com'],
                default => [],
            };
            $rules[$contact] = self::url(...$hosts)->nullable();
        }

        foreach (['additional_professions', 'technologies', 'industries'] as $field) {
            $rules += self::textChoices($field);
        }

        $preferences = [
            'radius_km' => FluentRule::integer()->nullable()->min(0)->max(1000),
            'minimum_salary' => FluentRule::field()->nullable()->rule(new ValidCurrencyAmount('preferences.currency')),
            'desired_salary' => FluentRule::field()->nullable()->rule(new ValidCurrencyAmount('preferences.currency')),
            'currency' => FluentRule::string()->nullable()->exactly(3)->alpha(ascii: true),
            'salary_period' => FluentRule::field()->nullable()->in(['hour', 'month', 'year']),
            'schedule' => Fields::text(200)->nullable(),
            'travel' => FluentRule::boolean()->nullable(),
            'relocate' => FluentRule::boolean()->nullable(),
            'available_from' => FluentRule::date()->nullable()->format('Y-m-d'),
            ...self::catalogIds('category_ids'),
            ...self::catalogIds('job_type_ids'),
        ];
        foreach (['desired_positions', 'industries', 'countries', 'cities', 'work_formats'] as $field) {
            $preferences += self::textChoices($field);
        }

        return [...$rules, 'preferences' => FluentRule::array(self::fieldNames($preferences))->children($preferences)];
    }

    /** @return list<string> */
    public static function fieldNames(array $rules): array
    {
        return array_values(array_filter(array_keys($rules), static fn (string $key): bool => ! str_contains($key, '.')));
    }

    public static function entryRules(string $type): array
    {
        return match ($type) {
            'work' => [
                'position' => Fields::text(150)->required(),
                'category_key' => Fields::text(80)->nullable(),
                'subcategory_code' => Fields::text(80)->nullable(),
                'profession_code' => Fields::text(80)->nullable(),
                'specialization_id' => Fields::id()->nullable(),
                'position_code' => Fields::text(80)->nullable(),
                'company' => Fields::text(150)->required(),
                'job_type_id' => FluentRule::integer()->nullable()->rule(NativeReferences::exists(JobType::class)),
                'current' => FluentRule::boolean()->nullable(),
                ...self::narrativeRules(self::ENTRY_NARRATIVE_LIMITS['work']),
                'achievement_items' => FluentRule::list()->nullable(),
                'achievement_items.*' => Fields::text(WorkAchievements::MAX_ITEM_LENGTH)->required()->rule('not_regex:/\R/u'),
                ...self::textChoices('technologies'),
                ...EntryFields::location(),
                ...EntryFields::period(),
                'starts_at' => FluentRule::date()->required()->format('Y-m-d'),
                ...self::catalogIds('skill_ids'),
            ],
            'education' => [
                ...EducationEntry::rules(),
                'education_level_code' => Fields::text(80)->nullable(),
                ...self::narrativeRules(self::ENTRY_NARRATIVE_LIMITS['education']),
            ],
            'certificate' => CertificationEntry::rules(),
            'language' => [
                'language' => Fields::text(100)->requiredWithout('language_code')->nullable(),
                'language_code' => FluentRule::regex('/^[a-z]{2,3}(-[a-z]{2,4})?$/')->nullable(),
                'proficiency' => ValidLanguageLevel::rule()->required(),
                'speaking' => ValidLanguageLevel::rule()->nullable(),
                'writing' => ValidLanguageLevel::rule()->nullable(),
                'reading' => ValidLanguageLevel::rule()->nullable(),
                'listening' => ValidLanguageLevel::rule()->nullable(),
                'certified' => FluentRule::boolean()->nullable(),
                'certificate_id' => Fields::id()->nullable(),
            ],
            'skill' => [
                'skill_id' => FluentRule::integer()->required()->rule(NativeReferences::exists(Skill::class)),
                'proficiency' => Fields::text(100)->nullable(),
                'years' => FluentRule::numeric()->nullable()->min(0)->max(100),
                'last_used_at' => FluentRule::date()->nullable()->format('Y-m-d')->rule('before_or_equal:today'),
                'proof_url' => self::url()->nullable(),
                'certificate_id' => Fields::id()->nullable(),
                'portfolio_id' => Fields::id()->nullable(),
                'related_certifications' => FluentRule::list()->nullable(),
                'related_certifications.*' => Fields::id()->required()->distinct(),
                'related_portfolio_items' => FluentRule::list()->nullable(),
                'related_portfolio_items.*' => Fields::id()->required()->distinct(),
            ],
            'portfolio' => [
                'title' => Fields::text(150)->required(),
                ...self::narrativeRules(self::ENTRY_NARRATIVE_LIMITS['portfolio']),
                'project_url' => self::url()->nullable(),
                'repository_url' => self::url()->nullable(),
                'completed_at' => FluentRule::date()->nullable()->format('Y-m-d')->rule('before_or_equal:today'),
                'visibility' => FluentRule::field()->required()->in(['private', 'employers', 'public']),
                'image' => ValidImageFile::rule()->nullable(),
                'attachments' => FluentRule::array()->nullable(),
                'attachments.*' => CareerFiles::attachment(),
                'remove_image' => FluentRule::boolean()->sometimes(),
                'remove_asset_ids' => FluentRule::array()->nullable(),
                'remove_asset_ids.*' => FluentRule::uuid()->required()->distinct(),
                ...self::catalogIds('skill_ids'),
            ],
            default => throw new \UnhandledMatchError,
        };
    }

    /** @param array<string, int> $limits */
    private static function narrativeRules(array $limits): array
    {
        $rules = [];
        foreach ($limits as $field => $limit) {
            $rules[$field] = Fields::text($limit)->nullable();
            $rules[$field.'_document'] = FluentRule::array()->nullable();
        }

        return $rules;
    }

    private static function url(string ...$hosts): StringRule
    {
        $rule = Fields::safeUrl(2000);

        return $hosts === [] ? $rule : $rule->rule(new ProfileLinkHost($hosts));
    }

    private static function textChoices(string $field): array
    {
        return [
            $field => FluentRule::array()->nullable(),
            $field.'.*' => Fields::text(150)->required(),
        ];
    }

    private static function catalogIds(string $field): array
    {
        return [
            $field => FluentRule::array()->nullable(),
            $field.'.*' => FluentRule::integer()->distinct(),
        ];
    }
}
