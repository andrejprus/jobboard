<?php

namespace App\Http\Requests\CandidateProfiles;

use App\Rules\CandidateProfiles\ProfileTaxonomy;
use App\Rules\Fields;
use App\Rules\ValidCurrencyCode;
use App\Services\CandidateProfiles\WorkPreferences;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;
use SanderMuller\FluentValidation\Rules\ArrayRule;

final class UpdateWorkPreferencesRequest extends FormRequest
{
    use HasFluentRules;

    private const MAX_CHOICES = 20;

    private const CATALOGS = [
        'desired_categories' => ['categories', 'categories'],
        'preferred_employment_types' => ['job_types', 'employment_types'],
    ];

    public function authorize(): bool
    {
        return $this->user()?->can('profile.own') ?? false;
    }

    protected function prepareForValidation(): void
    {
        foreach (['preferred_countries', 'preferred_work_modes', 'preferred_contract_types'] as $field) {
            $values = $this->input($field);
            if (is_array($values) && count($values) <= self::MAX_CHOICES) {
                $normalize = $field === 'preferred_countries' ? strtoupper(...) : mb_strtolower(...);
                $this->merge([$field => array_map(fn ($value) => is_string($value) ? $normalize(trim($value)) : $value, $values)]);
            }
        }

        foreach (['expected_salary_min', 'expected_salary_max'] as $field) {
            $value = $this->input($field);
            if (is_int($value) || is_float($value)) {
                $this->merge([$field => (string) $value]);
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
            'desired_categories' => self::choices()->each($choice()),
            'preferred_industries' => self::choices()->each($choice()
                ->rule(Rule::exists('reference_entries', 'id')->where('kind', 'industries')->where('active', true))),
            'preferred_countries' => self::choices()->each(Fields::countryCode()->required()->distinct()),
            'preferred_regions' => self::choices()->each($choice()),
            'preferred_cities' => self::choices()->each($choice()),
            'search_radius' => FluentRule::integer()->nullable()->between(0, 1000),
            'search_origin' => FluentRule::array(['latitude', 'longitude'])->nullable()
                ->requiredArrayKeys('latitude', 'longitude')->children([
                    'latitude' => FluentRule::numeric()->requiredWith('search_origin')->between(-90, 90),
                    'longitude' => FluentRule::numeric()->requiredWith('search_origin')->between(-180, 180),
                ]),
            'preferred_employment_types' => self::choices()->each($choice()),
            'preferred_work_modes' => self::choices()->each($code()
                ->rule(Rule::exists('reference_entries', 'code')->where('kind', 'work_formats')->where('active', true))),
            'preferred_contract_types' => self::choices()->each($code()
                ->rule(Rule::exists('reference_entries', 'code')->where('kind', 'contract_types')->where('active', true))),
            'preferred_schedule' => Fields::text(150)->nullable(),
            'expected_salary_min' => Fields::amount()->nullable(),
            'expected_salary_max' => Fields::amount()->nullable(),
            'expected_salary_currency' => FluentRule::string()->nullable()->bail()->rule(new ValidCurrencyCode(allowLowercase: true))
                ->rule(Rule::exists('reference_entries', 'code')->where('kind', 'currencies')->where('active', true)),
            'expected_salary_period' => FluentRule::field()->nullable()->in(WorkPreferences::SALARY_PERIODS),
            'expected_salary_tax_type' => FluentRule::field()->nullable()->in(['gross', 'net']),
            'availability_date' => FluentRule::date()->nullable()->format('Y-m-d'),
            'notice_period' => FluentRule::integer()->nullable()->between(0, 365),
            'willing_to_relocate' => FluentRule::boolean()->nullable(),
            'willing_to_travel' => FluentRule::boolean()->nullable(),
            'remote_work_preference' => FluentRule::field()->nullable()->in(WorkPreferences::REMOTE_PREFERENCES),
            'job_search_status' => FluentRule::field()->nullable()->in(WorkPreferences::SEARCH_STATUSES),
        ];
    }

    public function after(): array
    {
        return [static function (Validator $validator): void {
            foreach (ProfileTaxonomy::catalogErrors($validator->getData(), self::CATALOGS, $validator) as $key => $message) {
                $validator->errors()->add($key, $message);
            }
        }];
    }

    private static function choices(): ArrayRule
    {
        return FluentRule::list()->sometimes()->max(self::MAX_CHOICES);
    }
}
