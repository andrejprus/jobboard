<?php

namespace App\Http\Requests\Candidate;

use App\Support\Candidates\Preferences\WorkPreferences;
use App\Support\Candidates\ProfileTaxonomy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

final class UpdateWorkPreferencesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('profile.own');
    }

    protected function prepareForValidation(): void
    {
        foreach (['preferred_countries', 'preferred_work_modes', 'preferred_contract_types'] as $field) {
            $values = $this->input($field);
            if (is_array($values)) {
                $this->merge([$field => array_map(fn ($value) => is_string($value) ? mb_strtolower(trim($value)) : $value, $values)]);
            }
        }

        if (is_array($this->input('preferred_countries'))) {
            $this->merge(['preferred_countries' => array_map(
                fn ($value) => is_string($value) ? strtoupper($value) : $value, $this->input('preferred_countries'),
            )]);
        }

        $currency = $this->input('expected_salary_currency');
        if (is_string($currency)) {
            $this->merge(['expected_salary_currency' => strtolower(trim($currency))]);
        }
    }

    public function rules(): array
    {
        $list = ['sometimes', 'array', 'list', 'max:20'];
        $amount = ['nullable', 'regex:/^(?:0|[1-9]\d{0,8})(?:\.\d{1,2})?$/'];
        $choice = ['required', 'integer', 'distinct', 'min:1'];
        $code = ['required', 'string', 'distinct', 'max:80'];

        return [
            'desired_job_title' => ['nullable', 'string', 'max:150'],
            'desired_categories' => $list,
            'desired_categories.*' => [...$choice, ProfileTaxonomy::activeNative('categories', 'categories')],
            'preferred_industries' => $list,
            'preferred_industries.*' => [...$choice, $this->reference('industries')],
            'preferred_countries' => $list,
            'preferred_countries.*' => ['required', 'string', 'distinct', 'size:2', 'alpha:ascii', $this->reference('countries', 'code')],
            'preferred_regions' => $list,
            'preferred_regions.*' => [...$choice, $this->reference('regions')],
            'preferred_cities' => $list,
            'preferred_cities.*' => [...$choice, $this->reference('cities')],
            'search_radius' => ['nullable', 'integer', 'between:0,1000'],
            'search_origin' => ['nullable', 'array:latitude,longitude', 'required_array_keys:latitude,longitude'],
            'search_origin.latitude' => ['required_with:search_origin', 'numeric', 'between:-90,90'],
            'search_origin.longitude' => ['required_with:search_origin', 'numeric', 'between:-180,180'],
            'preferred_employment_types' => $list,
            'preferred_employment_types.*' => [...$choice, ProfileTaxonomy::activeNative('job_types', 'employment_types')],
            'preferred_work_modes' => $list,
            'preferred_work_modes.*' => [...$code, $this->reference('work_formats', 'code')],
            'preferred_contract_types' => $list,
            'preferred_contract_types.*' => [...$code, $this->reference('contract_types', 'code')],
            'preferred_schedule' => ['nullable', 'string', 'max:150'],
            'expected_salary_min' => $amount,
            'expected_salary_max' => $amount,
            'expected_salary_currency' => ['nullable', 'string', 'size:3', 'alpha:ascii', $this->reference('currencies', 'code')],
            'expected_salary_period' => ['nullable', Rule::in(WorkPreferences::SALARY_PERIODS)],
            'expected_salary_tax_type' => ['nullable', Rule::in(['gross', 'net'])],
            'availability_date' => ['nullable', 'date_format:Y-m-d'],
            'notice_period' => ['nullable', 'integer', 'between:0,365'],
            'willing_to_relocate' => ['nullable', 'boolean'],
            'willing_to_travel' => ['nullable', 'boolean'],
            'remote_work_preference' => ['nullable', Rule::in(WorkPreferences::REMOTE_PREFERENCES)],
            'job_search_status' => ['nullable', Rule::in(WorkPreferences::SEARCH_STATUSES)],
        ];
    }

    private function reference(string $kind, string $field = 'id'): Exists
    {
        if (isset(\App\Support\Geography\GeographicReferences::KINDS[$kind])) {
            return Rule::exists($kind, $field)->where('is_active', true);
        }

        return Rule::exists('reference_entries', $field)->where('kind', $kind)->where('active', true);
    }
}
