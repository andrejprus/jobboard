<?php

namespace App\Http\Requests\Jobs;

use App\Enums\Jobs\JobDateFilter;
use App\Enums\Jobs\JobSearchSort;
use App\Enums\Jobs\JobWorkMode;
use App\Enums\Jobs\SalaryPeriod;
use App\Filters\Geography\LocationFilters;
use App\Models\Geography\City;
use App\Queries\JobCategories\NativeReferences;
use App\Rules\Fields;
use App\Rules\Jobs\JobFormValidation;
use App\Rules\ValidCurrencyAmount;
use App\Rules\ValidCurrencyCode;
use App\Services\JobCategories\ReferenceCatalog;
use App\Support\MinorUnits;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

class JobDiscoveryRequest extends FormRequest
{
    use HasFluentRules;
    use ValidatesJobLocations;

    public function rules(): array
    {
        $entry = static fn (string $kind, string $column = 'code') => Rule::exists('reference_entries', $column)
            ->where('kind', $kind)->where('active', true)
            ->where(fn ($query) => ReferenceCatalog::excludeInactiveAncestors($query, $kind));

        return [
            ...LocationFilters::rules(),
            'search' => Fields::text(255)->nullable(),
            'q' => Fields::text(150)->nullable(),
            'category_id' => Fields::id()->nullable()->rule(NativeReferences::exists('categories', 'categories')),
            'subcategory_id' => Fields::id()->nullable()->rule($entry('subcategories', 'id')),
            'profession_id' => Fields::id()->nullable()->rule($entry('professions', 'id')),
            'type' => Fields::id()->nullable(),
            'employment_type' => Fields::id()->nullable()->rule(NativeReferences::exists('job_types', 'employment_types')),
            'work_mode' => FluentRule::enum(JobWorkMode::class)->nullable(),
            'country' => Fields::text(100)->nullable(),
            'city' => Fields::text(100)->nullable(),
            'location' => Fields::text(150)->nullable(),
            'radius_km' => FluentRule::integer()->nullable()->between(1, 500),
            'company_id' => Fields::id()->nullable(),
            'salary_currency' => Fields::text(3)->bail()->nullable()->rule(new ValidCurrencyCode)->rule(fn ($attribute, $value, $fail) => (
                MinorUnits::scale($value) === null || ! JobFormValidation::referenceCode('currencies', mb_strtolower($value))
            ) ? $fail('validation.exists')->translate() : null),
            'salary_period' => FluentRule::enum(SalaryPeriod::class)->nullable(),
            'salary_min' => Fields::amount()->bail()->nullable()->rule(new ValidCurrencyAmount('salary_currency')),
            'salary_max' => Fields::amount()->bail()->nullable()->rule(new ValidCurrencyAmount('salary_currency')),
            'experience_level' => Fields::text(80)->nullable()->rule($entry('experience_levels')),
            'education_level' => Fields::text(80)->nullable()->rule($entry('education_levels')),
            'skills' => FluentRule::list()->nullable()->max(20)
                ->each(Fields::id()->required()->distinct()),
            'languages' => FluentRule::list()->nullable()->max(12)
                ->each(Fields::text(20)->required()->distinct()),
            'benefits' => FluentRule::list()->nullable()->max(20)
                ->each(Fields::text(80)->required()->distinct()),
            'published_within' => FluentRule::integer()->nullable()->enum(JobDateFilter::class),
            'has_salary' => FluentRule::boolean()->nullable(),
            'verified_company' => FluentRule::boolean()->nullable(),
            'no_experience' => FluentRule::boolean()->nullable(),
            'internship' => FluentRule::boolean()->nullable(),
            'relocation' => FluentRule::boolean()->nullable(),
            'visa_sponsorship' => FluentRule::boolean()->nullable(),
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

        if (isset($filters['category_id'], $filters['subcategory_id']) && ! DB::table('reference_entries as subcategory')
            ->join('reference_entries as category', 'category.id', '=', 'subcategory.parent_id')
            ->where('subcategory.id', $filters['subcategory_id'])->where('category.native_id', $filters['category_id'])
            ->where('category.kind', 'categories')->exists()) {
            $validator->errors()->add('subcategory_id', __('jobboard_validation.subcategory'));
        }

        if (! empty($filters['skills']) && NativeReferences::active(DB::table('skills'), 'skills', 'skills')
            ->whereIn('id', $filters['skills'])->count() !== count($filters['skills'])) {
            $validator->addFailure('skills', 'Exists');
        }
        foreach (['languages', 'benefits'] as $kind) {
            if (! empty($filters[$kind]) && DB::table('reference_entries')->where(['kind' => $kind, 'active' => true])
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
