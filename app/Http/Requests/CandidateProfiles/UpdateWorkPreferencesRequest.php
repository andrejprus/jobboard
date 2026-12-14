<?php

namespace App\Http\Requests\CandidateProfiles;

use App\Enums\CandidateProfiles\JobSearchStatus;
use App\Enums\CandidateProfiles\RemoteWorkPreference;
use App\Enums\Jobs\SalaryPeriod;
use App\Enums\Jobs\SalaryTaxType;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\JobType;
use App\Rules\CandidateProfiles\ProfileTaxonomy;
use App\Rules\Fields;
use App\Rules\ValidCurrencyAmount;
use App\Rules\ValidCurrencyCode;
use App\Services\CandidateProfiles\WorkPreferences;
use App\Support\MinorUnits;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class UpdateWorkPreferencesRequest extends FormRequest
{
    use HasFluentRules;

    private const CATALOGS = [
        'desired_categories' => Category::class,
        'preferred_employment_types' => JobType::class,
    ];

    private const REFERENCES = [
        'desired_profession_codes' => ['professions', 'code'],
        'desired_subcategory_codes' => ['subcategories', 'code'],
        'preferred_industries' => ['industries', 'id'],
        'preferred_work_modes' => ['work_formats', 'code'],
        'preferred_contract_types' => ['contract_types', 'code'],
        'expected_salary_currency' => ['currencies', 'code'],
    ];

    public function authorize(): bool
    {
        return $this->user()?->can('profile.own') ?? false;
    }

    protected function prepareForValidation(): void
    {
        foreach (['preferred_countries', 'preferred_work_modes', 'preferred_contract_types'] as $field) {
            $values = $this->input($field);
            if (is_array($values)) {
                $normalize = $field === 'preferred_countries' ? strtoupper(...) : mb_strtolower(...);
                $this->merge([$field => array_map(fn ($value) => is_string($value) ? $normalize(trim($value)) : $value, $values)]);
            }
        }

        foreach (['expected_salary_min', 'expected_salary_max'] as $field) {
            $value = $this->input($field);
            if (is_int($value) || is_float($value)) {
                $this->merge([$field => MinorUnits::decimalText($value)]);
            }
        }

        $currency = $this->input('expected_salary_currency');
        if (is_string($currency)) {
            $this->merge(['expected_salary_currency' => strtolower(trim($currency))]);
        }
    }

    public function rules(): array
    {
        $choice = fn () => Fields::id()->required()->distinct();
        $code = fn () => Fields::text(80)->required()->distinct();

        return [
            'desired_job_title' => Fields::text(150)->nullable(),
            'desired_categories' => FluentRule::list()->sometimes(),
            'desired_categories.*' => $choice(),
            'desired_subcategory_codes' => FluentRule::list()->sometimes(),
            'desired_subcategory_codes.*' => $code(),
            'desired_profession_codes' => FluentRule::list()->sometimes(),
            'desired_profession_codes.*' => $code(),
            'preferred_industries' => FluentRule::list()->sometimes(),
            'preferred_industries.*' => $choice(),
            'preferred_countries' => FluentRule::list()->sometimes(),
            'preferred_countries.*' => Fields::countryCode()->required()->distinct(),
            'preferred_regions' => FluentRule::list()->sometimes(),
            'preferred_regions.*' => $choice(),
            'preferred_cities' => FluentRule::list()->sometimes(),
            'preferred_cities.*' => $choice(),
            'search_radius' => FluentRule::integer()->nullable()->between(0, 1000),
            'search_origin' => FluentRule::array(['latitude', 'longitude'])->nullable()
                ->requiredArrayKeys('latitude', 'longitude')->children([
                    'latitude' => FluentRule::numeric()->requiredWith('search_origin')->between(-90, 90),
                    'longitude' => FluentRule::numeric()->requiredWith('search_origin')->between(-180, 180),
                ]),
            'preferred_employment_types' => FluentRule::list()->sometimes(),
            'preferred_employment_types.*' => $choice(),
            'preferred_work_modes' => FluentRule::list()->sometimes(),
            'preferred_work_modes.*' => $code(),
            'preferred_contract_types' => FluentRule::list()->sometimes(),
            'preferred_contract_types.*' => $code(),
            'preferred_schedule' => Fields::text(150)->nullable(),
            'expected_salary_min' => Fields::amount()->bail()->nullable()->rule(new ValidCurrencyAmount('expected_salary_currency')),
            'expected_salary_max' => Fields::amount()->bail()->nullable()->rule(new ValidCurrencyAmount('expected_salary_currency')),
            'expected_salary_currency' => FluentRule::string()->nullable()->bail()->rule(new ValidCurrencyCode(allowLowercase: true)),
            'expected_salary_period' => FluentRule::enum(SalaryPeriod::class)->nullable(),
            'expected_salary_tax_type' => FluentRule::enum(SalaryTaxType::class, fn ($rule) => $rule->except([SalaryTaxType::Unknown]))->nullable(),
            'availability_date' => FluentRule::date()->nullable()->format('Y-m-d'),
            'notice_period' => FluentRule::integer()->nullable()->between(0, 365),
            'willing_to_relocate' => FluentRule::boolean()->nullable(),
            'willing_to_travel' => FluentRule::boolean()->nullable(),
            'remote_work_preference' => FluentRule::enum(RemoteWorkPreference::class)->nullable(),
            'job_search_status' => FluentRule::enum(JobSearchStatus::class)->nullable(),
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $data = $validator->getData();
            if (array_intersect_key($data, self::CATALOGS + self::REFERENCES) === []) {
                return;
            }

            $stored = WorkPreferences::resolve($this->user()->careerProfile()->value('data') ?? []);
            if (is_string($stored['expected_salary_currency'])) {
                $stored['expected_salary_currency'] = strtolower($stored['expected_salary_currency']);
            }
            $errors = ProfileTaxonomy::catalogErrors($data, self::CATALOGS, $validator, $stored)
                + ProfileTaxonomy::referenceErrors($data, self::REFERENCES, $stored, $validator);
            foreach ($errors as $key => $message) {
                $validator->errors()->add($key, $message);
            }
        }];
    }
}
