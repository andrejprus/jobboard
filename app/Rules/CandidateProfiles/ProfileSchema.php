<?php

namespace App\Rules\CandidateProfiles;

use App\Rules\CareerFiles;
use App\Rules\Education\EducationEntry;
use App\Rules\EntryFields;
use App\Rules\Fields;
use App\Rules\Resumes\ResumeFields;
use App\Rules\ValidPhoneNumber;
use App\Services\Certifications\CertificationEntry;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\Rules\ArrayRule;
use SanderMuller\FluentValidation\Rules\StringRule;

final class ProfileSchema
{
    public const CONTACTS = ['phone', 'website', 'portfolio', 'github', 'gitlab', 'linkedin', 'behance', 'dribbble', 'other_links'];

    public const ENTRY_TYPES = ['work', 'education', 'certificate', 'language', 'skill', 'portfolio'];

    public const PROFILE_CATALOGS = [
        'preferences.category_ids' => ['categories', 'categories'],
        'preferences.job_type_ids' => ['job_types', 'employment_types'],
    ];

    public const ENTRY_CATALOGS = ['skill_ids' => ['skills', 'skills']];

    public static function profileRules(): array
    {
        $rules = [
            'first_name' => Fields::text(100)->nullable(),
            'last_name' => Fields::text(100)->nullable(),
            'avatar' => self::url()->nullable(),
            'headline' => Fields::text(150)->nullable(),
            'about' => Fields::text(5000)->nullable(),
            'contact_email' => Fields::email(254)->rfcCompliant()->nullable(),
            ...EntryFields::location(),
            'locale' => FluentRule::regex(ResumeFields::LOCALE_PATTERN)->nullable(),
            'timezone' => FluentRule::timezone()->nullable(),
            'phone' => FluentRule::string()->nullable()->rule(new ValidPhoneNumber),
            'specialization' => Fields::text(150)->nullable(),
            'profession' => Fields::text(150)->nullable(),
            'qualification' => Fields::text(100)->nullable(),
            'experience_years' => FluentRule::numeric()->nullable()->min(0)->max(100),
            'achievements' => Fields::text(4000)->nullable(),
            'recommendations' => Fields::text(4000)->nullable(),
            'other_links' => FluentRule::array()->nullable()->max(10)->each(self::url()),
        ];

        foreach (array_diff(self::CONTACTS, ['phone', 'other_links']) as $contact) {
            $hosts = match ($contact) {
                'linkedin' => ['linkedin.com', 'www.linkedin.com'],
                'github' => ['github.com', 'www.github.com'],
                'gitlab' => ['gitlab.com', 'www.gitlab.com'],
                default => [],
            };
            $rules[$contact] = self::url(...$hosts)->nullable();
        }

        foreach (['additional_professions', 'technologies', 'industries'] as $field) {
            $rules[$field] = self::textChoices(30);
        }

        $preferences = [
            'radius_km' => FluentRule::integer()->nullable()->min(0)->max(1000),
            'minimum_salary' => FluentRule::numeric()->nullable()->min(0)->max(1000000000),
            'desired_salary' => FluentRule::numeric()->nullable()->min(0)->max(1000000000),
            'currency' => FluentRule::string()->nullable()->exactly(3)->alpha(ascii: true),
            'salary_period' => FluentRule::field()->nullable()->in(['hour', 'month', 'year']),
            'schedule' => Fields::text(200)->nullable(),
            'travel' => FluentRule::boolean()->nullable(),
            'relocate' => FluentRule::boolean()->nullable(),
            'available_from' => FluentRule::date()->nullable()->format('Y-m-d'),
            'category_ids' => self::catalogIds(30),
            'job_type_ids' => self::catalogIds(30),
        ];
        foreach (['desired_positions', 'industries', 'countries', 'cities', 'work_formats'] as $field) {
            $preferences[$field] = self::textChoices(30);
        }

        return [...$rules, 'preferences' => FluentRule::array(array_keys($preferences))->children($preferences)];
    }

    public static function entryRules(string $type): array
    {
        return match ($type) {
            'work' => [
                'position' => Fields::text(150)->required(),
                'company' => Fields::text(150)->required(),
                'job_type_id' => FluentRule::integer()->nullable()->rule(ProfileTaxonomy::activeNative('job_types', 'employment_types')),
                'current' => FluentRule::boolean()->nullable(),
                'description' => Fields::text(5000)->nullable(),
                'duties' => Fields::text(5000)->nullable(),
                'achievements' => Fields::text(5000)->nullable(),
                'technologies' => self::textChoices(30),
                ...EntryFields::location(),
                ...EntryFields::period(),
                'starts_at' => FluentRule::date()->required()->format('Y-m-d'),
                'skill_ids' => self::catalogIds(50),
            ],
            'education' => EducationEntry::rules(),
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
                'skill_id' => FluentRule::integer()->required()->rule(ProfileTaxonomy::activeNative('skills', 'skills')),
                'proficiency' => Fields::text(100)->nullable(),
                'years' => FluentRule::numeric()->nullable()->min(0)->max(100),
                'last_used_at' => FluentRule::date()->nullable()->format('Y-m-d')->rule('before_or_equal:today'),
                'proof_url' => self::url()->nullable(),
                'certificate_id' => Fields::id()->nullable(),
                'portfolio_id' => Fields::id()->nullable(),
            ],
            'portfolio' => [
                'title' => Fields::text(150)->required(),
                'description' => Fields::text(5000)->nullable(),
                'project_url' => self::url()->nullable(),
                'repository_url' => self::url()->nullable(),
                'completed_at' => FluentRule::date()->nullable()->format('Y-m-d')->rule('before_or_equal:today'),
                'visibility' => FluentRule::field()->required()->in(['private', 'employers', 'public']),
                'image' => ValidImageFile::rule()->nullable(),
                'attachments' => FluentRule::array()->nullable()->max(8)->each(CareerFiles::attachment()),
                'remove_image' => FluentRule::boolean()->sometimes(),
                'remove_asset_ids' => FluentRule::array()->nullable()->max(8)->each(FluentRule::uuid()->required()->distinct()),
                'skill_ids' => self::catalogIds(50),
            ],
            default => throw new \UnhandledMatchError,
        };
    }

    private static function url(string ...$hosts): StringRule
    {
        $rule = Fields::safeUrl(2000);

        return $hosts === [] ? $rule : $rule->rule(new ProfileLinkHost($hosts));
    }

    private static function textChoices(int $max): ArrayRule
    {
        return FluentRule::array()->nullable()->max($max)->each(Fields::text(150)->required());
    }

    private static function catalogIds(int $max): ArrayRule
    {
        return FluentRule::array()->nullable()->max($max)->each(FluentRule::integer()->distinct());
    }
}
