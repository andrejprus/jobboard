<?php

namespace App\Http\Requests\Jobs;

use App\Enums\JobCategories\ReferenceKind;
use App\Enums\Jobs\JobDateFilter;
use App\Enums\Jobs\JobScheduleType;
use App\Enums\Jobs\JobSearchSort;
use App\Enums\Jobs\JobWorkMode;
use App\Enums\Jobs\SalaryPeriod;
use App\Filters\Geography\LocationFilters;
use App\Filters\Jobs\JobSearchFilters;
use App\Models\Geography\City;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\JobType;
use App\Models\JobCategories\ReferenceEntry;
use App\Queries\JobCategories\NativeReferences;
use App\Rules\Fields;
use App\Rules\JobCategories\OccupationPath;
use App\Rules\Jobs\JobFormValidation;
use App\Rules\Jobs\JobTaxonomyFilters;
use App\Rules\ValidCurrencyAmount;
use App\Rules\ValidCurrencyCode;
use App\Support\MinorUnits;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

class JobDiscoveryRequest extends FormRequest
{
    use HasFluentRules;
    use ValidatesJobLocations;

    protected function prepareForValidation(): void
    {
        if ($this->input('category_ids') || $this->input('subcategory_ids')) {
            // A legacy ID can be one of several choices. Validate the complete tree
            // in JobTaxonomyFilters after resolving any legacy aliases individually.
            foreach (['category_key' => 'category_id', 'subcategory_code' => 'subcategory_id', 'profession_code' => 'profession_id'] as $code => $id) {
                if ($this->filled($code)) {
                    $this->merge(OccupationPath::resolve($this->only([$id, $code]), infer: false));
                }
            }

            return;
        }

        $this->merge(OccupationPath::resolve($this->only(['category_id', 'category_key', 'subcategory_id', 'subcategory_code', 'profession_id', 'profession_code']), infer: false));
    }

    public function rules(): array
    {
        $entry = static fn (string $kind, string $column = 'code') => Rule::exists(ReferenceEntry::class, $column)
            ->where('kind', $kind)->where('active', true)
            ->when(in_array($kind, [ReferenceKind::Subcategories->value, ReferenceKind::Professions->value], true),
                fn ($rule) => $rule->where(fn ($query) => $query->whereIn('id', ReferenceEntry::query()
                    ->where('kind', $kind)->withoutInactiveAncestors()->select('id'))));

        return [
            ...LocationFilters::rules(),
            'search' => Fields::text(255)->nullable(),
            'q' => Fields::text(150)->nullable(),
            'category_id' => Fields::id()->nullable()->rule(NativeReferences::exists(Category::class)),
            'subcategory_id' => Fields::id()->nullable()->rule($entry('subcategories', 'id')),
            'profession_id' => Fields::id()->nullable()->rule($entry('professions', 'id')),
            'specialization_id' => Fields::id()->nullable(),
            'category_ids' => FluentRule::list()->nullable(),
            'category_ids.*' => Fields::id()->required()->distinct(),
            'subcategory_ids' => FluentRule::list()->nullable(),
            'subcategory_ids.*' => Fields::id()->required()->distinct(),
            'profession_ids' => FluentRule::list()->nullable(),
            'profession_ids.*' => Fields::id()->required()->distinct(),
            'type' => Fields::id()->nullable(),
            'employment_type' => Fields::id()->nullable()->rule(NativeReferences::exists(JobType::class)),
            'work_mode' => FluentRule::enum(JobWorkMode::class)->nullable(),
            'schedule_type' => FluentRule::enum(JobScheduleType::class)->nullable(),
            'contract_type' => Fields::text(80)->nullable()->rule($entry('contract_types')),
            'country' => Fields::text(100)->nullable(),
            'city' => Fields::text(100)->nullable(),
            'location' => Fields::text(150)->nullable(),
            'radius_km' => FluentRule::integer()->nullable()->between(1, 500),
            'company_id' => Fields::id()->nullable(),
            'salary_currency' => Fields::text(3)->bail()->nullable()->rule(new ValidCurrencyCode)->rule(fn ($attribute, $value, $fail) => (
                MinorUnits::scale($value) === null || ! JobFormValidation::referenceCode('currencies', mb_strtolower($value))
            ) ? $fail('validation.exists')->translate() : null),
            'salary_period' => FluentRule::string()->nullable()->in([...SalaryPeriod::values(), JobSearchFilters::AS_REPORTED]),
            'salary_min' => Fields::amount()->bail()->nullable()->rule(new ValidCurrencyAmount('salary_currency')),
            'salary_max' => Fields::amount()->bail()->nullable()->rule(new ValidCurrencyAmount('salary_currency')),
            'experience_level' => Fields::text(80)->nullable()->rule($entry('experience_levels')),
            'education_level' => Fields::text(80)->nullable()->rule($entry('education_levels')),
            'skills' => FluentRule::list()->nullable(),
            'skills.*' => Fields::id()->required()->distinct(),
            'certifications' => FluentRule::list()->nullable(),
            'certifications.*' => Fields::id()->required()->distinct(),
            'languages' => FluentRule::list()->nullable(),
            'languages.*' => Fields::text(20)->required()->distinct(),
            'benefits' => FluentRule::list()->nullable(),
            'benefits.*' => Fields::text(80)->required()->distinct(),
            'published_within' => FluentRule::integer()->nullable()->enum(JobDateFilter::class),
            'has_salary' => FluentRule::boolean()->nullable(),
            'verified_company' => FluentRule::boolean()->nullable(),
            'salary_type' => FluentRule::string()->nullable()->in(['fixed', 'variable', 'mixed']),
            'min_openings' => FluentRule::integer()->positive()->nullable(),
            'max_weekly_hours' => FluentRule::integer()->between(1, 168)->nullable(),
            'workload_percent' => FluentRule::integer()->between(1, 100)->nullable(),
            'experience_required' => FluentRule::boolean()->nullable(),
            'driving_license_required' => FluentRule::boolean()->nullable(),
            'access_to_own_car' => FluentRule::boolean()->nullable(),
            'no_experience' => FluentRule::boolean()->nullable(),
            'internship' => FluentRule::boolean()->nullable(),
            'relocation' => FluentRule::boolean()->nullable(),
            'visa_sponsorship' => FluentRule::boolean()->nullable(),
            'business_travel_required' => FluentRule::boolean()->nullable(),
            'only_new' => FluentRule::boolean()->nullable(),
            'sort' => FluentRule::enum(JobSearchSort::class)->nullable(),
        ];
    }

    /** @param array{city: ?City} $location */
    protected function validateSearchOptions(Validator $validator, array $filters, array $location): void
    {
        $city = $location['city'];
        if (isset($filters['radius_km']) && ($city === null || $city->latitude === null || $city->longitude === null)) {
            $validator->errors()->add('radius_km', __('geography.invalid_city'));
        }

        $invalid = JobTaxonomyFilters::invalid([$filters])[0] ?? null;
        if ($invalid !== null) {
            $validator->addFailure($invalid, 'Exists');
        }
        $certifications = $filters['certifications'] ?? [];
        if ($certifications && ReferenceEntry::query()->where('kind', 'certifications')->where('active', true)
            ->withoutInactiveAncestors()->whereKey($certifications)->count() !== count($certifications)) {
            $validator->addFailure('certifications', 'Exists');
        }
        foreach (['languages', 'benefits'] as $kind) {
            if (! empty($filters[$kind]) && ReferenceEntry::query()->where(['kind' => $kind, 'active' => true])
                ->whereIn('code', $filters[$kind])->count() !== count($filters[$kind])) {
                $validator->addFailure($kind, 'Exists');
            }
        }

        $sort = isset($filters['sort']) ? JobSearchSort::tryFrom($filters['sort']) : null;
        $salary = isset($filters['salary_min']) || isset($filters['salary_max']) || $sort?->sortsSalary();

        if ($salary) {
            foreach (['salary_currency', 'salary_period'] as $field) {
                if (! isset($filters[$field])) {
                    $validator->addFailure($field, 'Required');
                }
            }
        }

        $currency = $filters['salary_currency'] ?? null;
        if (isset($filters['salary_min'], $filters['salary_max'])
            && MinorUnits::of($filters['salary_max'], $currency) < MinorUnits::of($filters['salary_min'], $currency)) {
            $validator->errors()->add('salary_max', __('jobboard_validation.salary_max'));
        }
    }
}
