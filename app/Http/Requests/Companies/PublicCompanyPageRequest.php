<?php

namespace App\Http\Requests\Companies;

use App\Data\Companies\PublicCompanyFilters;
use App\Enums\Companies\CompanySize;
use App\Enums\Companies\CompanyType;
use App\Enums\Companies\SalaryTransparency;
use App\Enums\Jobs\JobScheduleType;
use App\Enums\Jobs\JobWorkMode;
use App\Enums\Jobs\SalaryPeriod;
use App\Enums\Jobs\SalaryTaxType;
use App\Http\Requests\Support\PublicPageRequest;
use App\Models\Geography\City;
use App\Models\Geography\Country;
use App\Models\Geography\Region;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\JobType;
use App\Models\JobCategories\ReferenceEntry;
use App\Rules\Companies\CompanyFields;
use App\Rules\JobCategories\OccupationPath;
use App\Rules\Fields;
use App\Support\MinorUnits;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Validator;
use SanderMuller\FluentValidation\FluentRule;

class PublicCompanyPageRequest extends PublicPageRequest
{
    private const FLAGS = [
        'verified', 'has_jobs', 'headquarters_only', 'has_branches', 'international_offices',
        'public_salary', ...PublicCompanyFilters::CAREER_FLAGS,
    ];

    protected function prepareForValidation(): void
    {
        if ($this->routeIs('web.public.companies')) {
            parent::prepareForValidation();
        }
        $country = CompanyFields::country($this->input('country_code'));
        if ($country !== null) {
            $this->merge(['country_code' => $country]);
        }
        foreach ([...array_keys(PublicCompanyFilters::REFERENCE_LISTS), 'city_ids', 'language_codes'] as $name) {
            $value = $this->input($name);
            if (is_string($value) && strlen($value) <= 500) {
                $this->merge([$name => explode(',', $value)]);
            }
        }
        foreach (self::FLAGS as $name) {
            if ($this->input($name) === '1') {
                $this->merge([$name => true]);
            }
        }
    }

    public function rules(): array
    {
        $salary = ['required_with:salary_min,salary_max'];
        $employeeMax = $this->filled('employees_min') ? ['gte:employees_min'] : [];
        $foundedTo = $this->filled('founded_from') ? ['gte:founded_from'] : [];

        $rules = [
            ...parent::rules(),
            'include' => FluentRule::field()->missing(),
            'q' => Fields::text(100)->nullable(),
            'id' => Fields::id()->nullable(),
            'country_code' => Fields::countryCode()->nullable()->rule(Rule::exists(Country::class, 'code')->where('is_active', true)),
            'region_id' => Fields::id()->nullable()->rule(Rule::exists(Region::class, 'id')->where('is_active', true)),
            'city_ids' => ['sometimes', 'array', 'min:1', 'max:20', Rule::exists(City::class, 'id')->where('is_active', true)],
            'city_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
            'industry_id' => ['nullable', 'integer', 'min:1', $this->reference('industries')],
            'ownership_type_id' => ['nullable', 'integer', 'min:1', $this->reference('ownership_types')],
            'size' => Fields::text(100)->nullable(),
            'size_group' => ['nullable', Rule::enum(CompanySize::class)->only(array_values(array_filter(CompanySize::cases(), fn (CompanySize $size) => $size->employeeRange() !== null)))],
            'company_type' => ['nullable', Rule::enum(CompanyType::class)],
            'sort' => ['nullable', Rule::in(PublicCompanyFilters::SORTS)],
            'employees_min' => ['nullable', 'integer', 'between:1,100000000'],
            'employees_max' => ['nullable', 'integer', 'between:1,100000000', ...$employeeMax],
            'founded_from' => ['nullable', 'integer', 'between:1000,'.now()->year],
            'founded_to' => ['nullable', 'integer', 'between:1000,'.now()->year, ...$foundedTo],
            'jobs_min' => ['nullable', 'integer', 'between:1,10000'],
            'work_mode' => ['nullable', Rule::enum(JobWorkMode::class)],
            'job_work_mode' => ['nullable', Rule::enum(JobWorkMode::class)],
            'schedule_type' => ['nullable', Rule::enum(JobScheduleType::class)],
            'category_id' => Fields::id()->nullable()->rule(Rule::exists(Category::class, 'id')),
            'subcategory_id' => ['nullable', 'integer', 'min:1', $this->reference('subcategories')],
            'profession_id' => ['nullable', 'integer', 'min:1', $this->reference('professions')],
            'specialization_id' => ['nullable', 'integer', 'min:1', $this->reference('positions')],
            'job_type_id' => Fields::id()->nullable()->rule(Rule::exists(JobType::class, 'id')),
            'contract_type' => ['nullable', 'string', 'max:100', $this->reference('contract_types', 'code')],
            'language_codes' => ['sometimes', 'array', 'min:1', 'max:12', $this->reference('languages', 'code')],
            'language_codes.*' => ['required', 'string', 'max:12', 'distinct'],
            'salary_policy' => ['nullable', Rule::enum(SalaryTransparency::class)],
            'salary_currency' => [...$salary, 'nullable', 'string', 'size:3', $this->reference('currencies', 'code')],
            'salary_period' => [...$salary, 'nullable', Rule::enum(SalaryPeriod::class)],
            'salary_tax_type' => [...$salary, 'nullable', Rule::enum(SalaryTaxType::class)->except([SalaryTaxType::Unknown])],
            'salary_min' => Fields::amount()->nullable(),
            'salary_max' => Fields::amount()->nullable(),
        ];
        foreach (self::FLAGS as $flag) {
            $rules[$flag] = FluentRule::boolean()->nullable();
        }
        foreach (PublicCompanyFilters::REFERENCE_LISTS as $field => $kind) {
            $rules[$field] = ['sometimes', 'array', 'min:1', 'max:20', $this->reference($kind)];
            $rules[$field.'.*'] = ['required', 'integer', 'min:1', 'distinct'];
        }

        return $rules;
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $data = $validator->validated();
            OccupationPath::resolve($data, infer: false);
            if (isset($data['category_id']) && ! Category::query()->visibleForDiscovery()->whereKey($data['category_id'])->exists()) {
                $validator->errors()->add('category_id', __('jobboard_validation.active_option'));
            }
            $country = $data['country_code'] ?? null;
            $region = $data['region_id'] ?? null;
            $cities = $data['city_ids'] ?? [];
            if ($region !== null && $country !== null && ! Region::query()->whereKey($region)->whereRelation('country', 'code', $country)->exists()) {
                $validator->errors()->add('region_id', __('validation.exists', ['attribute' => $validator->getDisplayableAttribute('region_id')]));
            }
            if ($cities !== [] && ($region !== null || $country !== null)) {
                $choices = City::query()->whereKey($cities)
                    ->when($country !== null, fn ($query) => $query->whereRelation('country', 'code', $country))
                    ->when($region !== null, fn ($query) => $query->where('region_id', $region));
                if ($choices->count() !== count($cities)) {
                    $validator->errors()->add('city_ids', __('validation.exists', ['attribute' => $validator->getDisplayableAttribute('city_ids')]));
                }
            }

            $currency = $data['salary_currency'] ?? null;
            $minimum = MinorUnits::of($data['salary_min'] ?? null, $currency);
            $maximum = MinorUnits::of($data['salary_max'] ?? null, $currency);
            foreach (['salary_min' => $minimum, 'salary_max' => $maximum] as $field => $amount) {
                if (isset($data[$field]) && $amount === null) {
                    $validator->errors()->add($field, __('validation.numeric', ['attribute' => $validator->getDisplayableAttribute($field)]));
                }
            }
            if ($minimum !== null && $maximum !== null && $maximum < $minimum) {
                $validator->errors()->add('salary_max', __('validation.gte.numeric', [
                    'attribute' => $validator->getDisplayableAttribute('salary_max'), 'value' => $data['salary_min'],
                ]));
            }
        }];
    }

    private function reference(string $kind, string $key = 'id'): Exists
    {
        return Rule::exists(ReferenceEntry::class, $key)->where('kind', $kind)->where('active', true);
    }

    public function filters(): PublicCompanyFilters
    {
        return new PublicCompanyFilters(
            search: $this->validated('q'),
            id: $this->safe()->nullableInteger('id'),
            countryCode: $this->validated('country_code'),
            industryId: $this->safe()->nullableInteger('industry_id'),
            size: $this->validated('size'),
            verifiedOnly: $this->safe()->boolean('verified'),
            hiringOnly: $this->safe()->boolean('has_jobs'),
            criteria: $this->safe()->except(['q', 'id', 'country_code', 'industry_id', 'size', 'verified', 'has_jobs', 'page']),
        );
    }
}
