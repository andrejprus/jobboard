<?php

namespace App\Rules\Companies;

use App\Enums\Companies\CompanyContactKind;
use App\Enums\Companies\CompanyContactMethod;
use App\Enums\Companies\CompanyLanguageUsage;
use App\Enums\Companies\CompanyLocationType;
use App\Enums\Companies\CompanyProfileVisibility;
use App\Enums\Companies\CompanyType;
use App\Enums\Companies\HiringStageDurationUnit;
use App\Enums\Companies\SalaryPaymentFrequency;
use App\Enums\Companies\SalaryReviewFrequency;
use App\Enums\Companies\SalaryTransparency;
use App\Enums\Interviews\InterviewFormat;
use App\Enums\Interviews\InterviewType;
use App\Enums\Jobs\ApplicationMethod;
use App\Enums\Jobs\JobScheduleType;
use App\Enums\Jobs\JobWorkMode;
use App\Enums\Jobs\SalaryPeriod;
use App\Enums\Jobs\SalaryTaxType;
use App\Models\AtsPipeline\RecruitmentStageDefinition;
use App\Models\Companies\Company;
use App\Models\Companies\CompanyOffice;
use App\Models\Companies\CompanyProfile;
use App\Models\CompanyTeams\CompanyMember;
use App\Models\Geography\Country;
use App\Models\Geography\Region;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Localization\ManagedLocale;
use App\Rules\Fields;
use App\Support\Icons\LucideIconCatalog;
use Closure;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

final class CompanyManagementRules
{
    public const array CATALOG_KINDS = [
        'industries', 'business_models', 'benefits', 'culture_attributes', 'workplace_facilities',
        'technologies', 'technology_specializations', 'languages', 'contract_types',
    ];

    public const array COLLECTIONS = [
        'offices', 'departments', 'contacts', 'company_social_links', 'catalog_selections', 'hiring_stages', 'certifications',
    ];

    public const array CAREER_FLAGS = [
        'internships_available', 'apprenticeships_available', 'graduate_program_available', 'junior_positions_available',
        'career_change_support', 'mentorship_available', 'internal_training_available', 'management_training_available',
        'certification_support_available', 'internal_promotion_available', 'international_transfer_available',
    ];

    public const array WORKPLACE_FLAGS = [
        'international_remote_work_available', 'overtime_available', 'four_day_workweek_available',
    ];

    public static function profile(?Company $company = null): array
    {
        $rules = [
            'short_name' => Fields::text(120)->nullable(),
            'tagline' => Fields::text(150)->nullable(),
            'company_type' => ['nullable', Rule::enum(CompanyType::class)],
            'ownership_type_id' => ['nullable', 'integer', self::reference('ownership_types')],
            'profile_visibility' => ['sometimes', 'required', Rule::enum(CompanyProfileVisibility::class)],
            'registration_country_id' => ['nullable', 'integer', Rule::exists(Country::class, 'id')->where('is_active', true)],
            'legal_form_id' => ['nullable', 'integer', self::reference('legal_forms')],
            'parent_company_id' => ['nullable', 'integer', Rule::exists(Company::class, 'id')],
            'registration_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'license_expiration_date' => ['nullable', 'date_format:Y-m-d'],
            'legal_postal_code' => ['nullable', 'string', 'max:20'],
            'work_modes' => ['nullable', 'array', 'list', 'max:3'],
            'work_modes.*' => ['required', 'distinct', Rule::enum(JobWorkMode::class)],
            'employment_types' => ['nullable', 'array', 'list', 'max:20', self::reference('employment_types', 'code')],
            'employment_types.*' => ['required', 'string', 'distinct'],
            'translations' => ['nullable', 'array', 'max:20'],
            'translations.*' => ['array:'.implode(',', CompanyProfile::TRANSLATION_FIELDS)],
            'privacy' => self::map(CompanyProfile::VISIBILITY_SECTIONS),
            'privacy.*' => ['boolean'],
        ];
        foreach (array_diff(CompanyProfile::LEGAL_FIELDS, array_keys($rules)) as $field) {
            $rules[$field] = Fields::text(255)->nullable();
        }
        foreach (CompanyProfile::MANAGEMENT_NARRATIVES as $field) {
            $rules[$field] = Fields::text(10000)->nullable();
        }
        foreach (CompanyProfile::TRANSLATION_FIELDS as $field) {
            $rules['translations.*.'.$field] = Fields::text(match ($field) {
                'tagline' => 150,
                'short_description' => 500,
                'description' => CompanyProfile::DESCRIPTION_LIMIT,
                default => 10000,
            })->nullable();
        }
        $groups = [
            'workplace' => [
                ...array_fill_keys(self::WORKPLACE_FLAGS, ['boolean']),
                'schedule_types' => ['nullable', 'array', 'list', 'max:10'],
                'standard_working_hours_per_week' => ['nullable', 'numeric', 'between:0,168'],
                'working_days' => ['nullable', 'array', 'list', 'max:7'],
                'working_day_start' => ['nullable', 'date_format:H:i'],
                'working_day_end' => ['nullable', 'date_format:H:i', 'different:workplace.working_day_start'],
                'remote_work_countries' => ['nullable', 'array', 'list', 'max:50', Rule::exists(Country::class, 'id')->where('is_active', true)],
                'remote_work_regions' => ['nullable', 'array', 'list', 'max:80', Rule::exists(Region::class, 'id')->where('is_active', true)],
                'minimum_office_days' => ['nullable', 'integer', 'between:0,7'],
                'maximum_remote_days' => ['nullable', 'integer', 'between:0,7'],
                ...array_fill_keys(['work_from_abroad_policy', 'home_office_policy', 'overtime_policy', 'paid_breaks_policy', 'flexible_working_hours'], ['nullable', 'string', 'max:2000']),
            ],
            'career' => [
                ...array_fill_keys(self::CAREER_FLAGS, ['boolean']),
                'professional_development_budget' => ['nullable', 'integer', 'between:0,1000000000'],
                'professional_development_currency' => ['nullable', 'string', self::reference('currencies', 'code')],
                'professional_development_period' => ['nullable', Rule::enum(SalaryPeriod::class)],
            ],
            'compensation' => [
                'salary_transparency_policy' => ['nullable', Rule::enum(SalaryTransparency::class)],
                'salary_review_frequency' => ['nullable', Rule::enum(SalaryReviewFrequency::class)],
                'salary_payment_frequency' => ['nullable', Rule::enum(SalaryPaymentFrequency::class)],
                ...array_fill_keys(['annual_bonus_available', 'performance_bonus_available', 'profit_sharing_available', 'equity_available'], ['boolean']),
                'overtime_compensation_policy' => ['nullable', 'string', 'max:2000'],
            ],
        ];
        if ($company !== null) {
            $companyId = $company->getKey();
            $groups['settings'] = [
                'default_locale' => ['nullable', 'string', Rule::exists(ManagedLocale::class, 'code')->where('active', true)],
                'default_currency' => ['nullable', 'string', self::reference('currencies', 'code')],
                'default_timezone' => ['nullable', 'timezone:all'],
                'default_job_location' => ['nullable', 'integer', Rule::exists(CompanyOffice::class, 'id')->where('company_id', $companyId)->where('is_active', true)],
                'default_employment_type' => ['nullable', 'integer', self::reference('employment_types')],
                'default_contract_type' => ['nullable', 'string', self::reference('contract_types', 'code')],
                'default_work_mode' => ['nullable', Rule::enum(JobWorkMode::class)],
                'default_salary_period' => ['nullable', Rule::enum(SalaryPeriod::class)],
                'default_salary_tax_type' => ['nullable', Rule::enum(SalaryTaxType::class)],
                'default_application_method' => ['nullable', Rule::enum(ApplicationMethod::class)],
                'default_recruitment_pipeline' => ['nullable', 'integer', Rule::exists(RecruitmentStageDefinition::class, 'id')->where('company_id', $companyId)],
                'default_recruiter' => ['nullable', 'integer', Rule::exists(CompanyMember::class, 'id')->where('company_id', $companyId)->where('active', true)],
                'default_interview_duration' => ['nullable', 'integer', 'between:5,480'],
                'default_job_publication_duration' => ['nullable', 'integer', 'between:1,365'],
                ...array_fill_keys(['notification_preferences', 'application_notification_preferences', 'candidate_message_preferences'], self::map(['email', 'platform'])),
            ];
            foreach (['notification_preferences', 'application_notification_preferences', 'candidate_message_preferences'] as $name) {
                $rules['settings.'.$name.'.*'] = ['boolean'];
            }
        }
        foreach ($groups as $group => $fields) {
            $rules[$group] = self::map(array_keys($fields));
            foreach ($fields as $field => $rule) {
                $rules[$group.'.'.$field] = $rule;
            }
        }
        $rules['workplace.schedule_types.*'] = ['required', 'distinct', Rule::enum(JobScheduleType::class)];
        $rules['workplace.remote_work_countries.*'] = ['required', 'integer', 'distinct', 'min:1'];
        $rules['workplace.remote_work_regions.*'] = ['required', 'integer', 'distinct', 'min:1'];
        $rules['workplace.working_days.*'] = ['required', 'integer', 'between:1,7', 'distinct'];

        return $rules;
    }

    public static function collections(array $icons = [], array $departments = []): array
    {
        $common = ['id' => ['nullable', 'integer', 'min:1', 'distinct'], 'is_public' => ['boolean']];
        $name = ['name' => ['required', 'string', 'max:180'], 'description' => ['nullable', 'string', 'max:3000']];
        $ordered = ['sort_order' => ['integer', 'between:0,9999']];
        $headcount = ['employees_count' => ['nullable', 'integer', 'between:0,100000000']];
        $collections = [
            'offices' => [50, [
                ...$name, ...$headcount,
                'location_type' => ['required', Rule::enum(CompanyLocationType::class)],
                'country_id' => ['nullable', 'integer', 'min:1'],
                'country_code' => ['nullable', 'string', 'size:2', 'alpha:ascii'],
                'region_id' => ['nullable', 'integer', 'min:1'],
                'city_id' => ['nullable', 'integer', 'min:1'],
                'street' => ['nullable', 'string', 'max:180'],
                ...array_fill_keys(['building_number', 'office_number', 'postal_code'], ['nullable', 'string', 'max:20']),
                'latitude' => ['nullable', 'required_with:offices.*.longitude', 'numeric', 'between:-90,90'],
                'longitude' => ['nullable', 'required_with:offices.*.latitude', 'numeric', 'between:-180,180'],
                'timezone' => ['nullable', 'timezone:all'],
                'phone' => ['nullable', 'string', 'max:100'],
                'email' => ['nullable', 'email', 'max:255'],
                'opening_hours' => ['nullable', 'string', 'max:255'],
                'accessibility_description' => ['nullable', 'string', 'max:3000'],
                'facility_ids' => ['nullable', 'array', 'list', 'max:30', self::reference('workplace_facilities')],
                'facility_ids.*' => ['integer', 'min:1'],
                'is_headquarters' => ['boolean'],
                'is_active' => ['boolean'],
            ]],
            'departments' => [80, [
                ...$name, ...$ordered, ...$headcount,
                'name' => ['required', 'string', 'max:120', 'distinct:ignore_case'],
                ...array_fill_keys(['parent_id', 'manager_id', 'location_id'], ['nullable', 'integer', 'min:1']),
                'icon' => Fields::text(100)->nullable()->rule(static function (string $attribute, mixed $value, Closure $fail) use ($icons, $departments): void {
                    $index = explode('.', $attribute)[1] ?? '';
                    $id = $departments[$index]['id'] ?? null;
                    $previous = is_numeric($id) ? ($icons[(int) $id] ?? null) : null;
                    if (! is_string($value) || ! LucideIconCatalog::selectable($value, $previous)) {
                        $fail('icons.validation.invalid_code')->translate();
                    }
                }),
                'is_active' => ['boolean'],
            ]],
            'certifications' => [30, [
                'certification_type_id' => ['nullable', 'integer', self::reference('company_certification_types')],
                'title' => ['required', 'string', 'max:180'],
                'issuer' => ['required', 'string', 'max:180'],
                'credential_number' => ['nullable', 'string', 'max:100'],
                'issued_at' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
                'expires_at' => ['nullable', 'date_format:Y-m-d'],
                'does_not_expire' => ['boolean'],
                'credential_url' => Fields::safeUrl(2048)->nullable(),
                'document_id' => ['nullable', 'integer', 'min:1'],
                'description' => ['nullable', 'string', 'max:3000'],
            ]],
            'contacts' => [30, [
                'kind' => ['required', Rule::enum(CompanyContactKind::class)],
                'value' => ['required', 'string', 'max:255'],
                ...array_fill_keys(['contact_person', 'contact_position'], ['nullable', 'string', 'max:180']),
                'preferred_contact_method' => ['nullable', Rule::enum(CompanyContactMethod::class)],
                'contact_hours' => ['nullable', 'string', 'max:255'],
            ]],
            'company_social_links' => [30, [
                ...$ordered,
                'platform_id' => ['required', 'integer', self::reference('social_platforms')],
                'url' => Fields::safeUrl(2048)->required(),
                'label' => ['nullable', 'string', 'max:100'],
            ]],
            'catalog_selections' => [200, [
                'reference_id' => ['required', 'integer', 'distinct', 'min:1'],
                'kind' => ['required', Rule::in(self::CATALOG_KINDS)],
                'details' => self::map(['custom_description', 'amount', 'currency', 'frequency', 'eligibility', 'available_from', 'is_primary', 'usage_context', 'description']),
                'details.custom_description' => ['nullable', 'string', 'max:2000'],
                'details.amount' => ['nullable', 'integer', 'between:0,1000000000'],
                'details.currency' => ['nullable', 'string', self::reference('currencies', 'code')],
                'details.frequency' => ['nullable', Rule::enum(SalaryPeriod::class)],
                'details.eligibility' => ['nullable', 'string', 'max:1000'],
                'details.available_from' => ['nullable', 'date_format:Y-m-d'],
                'details.is_primary' => ['boolean'],
                'details.usage_context' => ['nullable', Rule::enum(CompanyLanguageUsage::class)],
                'details.description' => ['nullable', 'string', 'max:2000'],
            ]],
            'hiring_stages' => [40, [
                ...$name, ...$ordered,
                'parent_id' => ['nullable', 'integer', 'min:1'],
                'stage_type_id' => ['nullable', 'integer', self::reference('hiring_stage_templates')],
                'interview_type' => ['nullable', Rule::enum(InterviewType::class)],
                'interview_format' => ['nullable', Rule::enum(InterviewFormat::class)],
                'estimated_duration' => ['nullable', 'integer', 'between:1,9999', 'required_with:hiring_stages.*.duration_unit'],
                'duration_unit' => ['nullable', Rule::enum(HiringStageDurationUnit::class), 'required_with:hiring_stages.*.estimated_duration'],
                'is_optional' => ['boolean'],
                'translations' => ['nullable', 'array', 'max:20'],
                'translations.*' => ['array:name,description'],
                'translations.*.name' => ['nullable', 'string', 'max:180'],
                'translations.*.description' => ['nullable', 'string', 'max:3000'],
            ]],
        ];

        $rules = ['profile_revision' => ['integer', 'min:0']];
        foreach ($collections as $key => [$limit, $fields]) {
            $fields = [...$common, ...$fields];
            $attributes = array_filter(array_keys($fields), fn ($name) => ! str_contains($name, '.'));
            $rules[$key] = ['sometimes', 'array', 'list', 'max:'.$limit];
            $rules[$key.'.*'] = ['required', 'array:'.implode(',', $attributes)];
            foreach ($fields as $field => $definition) {
                $rules[$key.'.*.'.$field] = $definition;
            }
        }

        return $rules;
    }

    private static function map(array $keys): array
    {
        return ['nullable', 'array:'.implode(',', $keys)];
    }

    private static function reference(string $kind, string $key = 'id'): Exists
    {
        return Rule::exists(ReferenceEntry::class, $key)->where('kind', $kind)->where('active', true);
    }
}
