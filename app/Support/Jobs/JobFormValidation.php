<?php

namespace App\Support\Jobs;

use App\Models\Company;
use App\Models\Country;
use App\Rules\ValidLocationHierarchy;
use App\Models\JobListing;
use App\Models\User;
use App\Support\Cabinets\NativeReferences;
use App\Validation\BatchedIds;
use SanderMuller\FluentValidation\RuleSet;
use App\Support\Companies\CompanyAccess;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class JobFormValidation
{
    public const CAREER_LEVELS = ['entry', 'junior', 'mid', 'senior', 'lead', 'manager', 'executive'];

    public const PRIORITIES = ['low', 'normal', 'high', 'urgent'];

    public const SALARY_PERIODS = ['hourly', 'daily', 'weekly', 'monthly', 'yearly'];

    public const SALARY_BASES = ['gross', 'net', 'unknown'];

    public const WORK_FORMATS = ['onsite', 'hybrid', 'remote'];

    public const CONTACT_VISIBILITIES = ['hidden', 'internal', 'public'];

    private const FIELDS = [
        'title', 'category_id', 'subcategory_id', 'job_type_id', 'language', 'work_format', 'career_level',
        'department_id', 'recruiter_id', 'priority', 'openings', 'summary', 'description',
        'responsibilities', 'requirements', 'preferred_qualifications', 'benefits', 'hiring_process',
        'education_level', 'salary', 'location', 'required_skill_ids', 'preferred_skill_ids', 'languages',
        'experience_min', 'experience_max', 'certificates', 'conditions', 'application', 'contact', 'screening_questions',
    ];

    public static function draft(array $form): array
    {
        $form = self::validate($form, false);
        $errors = [];
        self::location($form, $errors, complete: false);
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $form;
    }

    public static function publication(array $form, Company $company, User $actor, ?JobListing $job, bool $publish): array
    {
        $form = self::validate($form, true, $publish);
        $errors = [];
        self::references($form, $company, $actor, $job, $errors);
        self::ranges($form, $errors);
        self::screening($form['screening_questions'] ?? [], $errors);
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $form;
    }

    private static function validate(array $form, bool $required, bool $publish = false): array
    {
        $form = self::trimAndNormalize($form);
        $rules = \App\Validation\JobFormRules::schema(self::FIELDS, $required, $publish);
        $validated = RuleSet::from($rules)->validate(['form' => $form], attributes: self::labels())['form'];
        if (isset($validated['description'])) {
            $document = JobDescription::document($validated['description']);
            $length = mb_strlen(trim(JobDescription::plain($document)));
            if ($length > 30000 || ($required && $length < 50)) {
                $key = $required ? 'jobboard_validation.description_range' : 'jobboard_validation.description_max';
                throw ValidationException::withMessages(['form.description' => __($key)]);
            }
            $validated['description'] = $document;
        }

        return $validated;
    }

    private static function trimAndNormalize(array $form): array
    {
        if (($form['work_format'] ?? null) === 'office') {
            $form['work_format'] = 'onsite';
        }

        foreach (['language', 'education_level', 'conditions.contract_type'] as $key) {
            $value = Arr::get($form, $key);
            if (is_string($value)) {
                Arr::set($form, $key, mb_strtolower(trim($value)));
            }
        }
        foreach (['salary.currency', 'location.country'] as $key) {
            $value = Arr::get($form, $key);
            if (is_string($value)) {
                Arr::set($form, $key, strtoupper(trim($value)));
            }
        }
        if (is_array($form['location']['remote_countries'] ?? null)) {
            $form['location']['remote_countries'] = array_map(fn ($value) => is_string($value) ? strtoupper(trim($value)) : $value, $form['location']['remote_countries']);
        }
        if (is_array($form['languages'] ?? null)) {
            foreach ($form['languages'] as &$language) {
                if (is_string($language['language'] ?? null)) {
                    $language['language'] = strtolower(trim($language['language']));
                }
                if (is_string($language['level'] ?? null)) {
                    $value = trim($language['level']);
                    $language['level'] = strtolower($value) === 'native' ? 'native' : strtoupper($value);
                }
            }
        }
        foreach (['min', 'max'] as $key) {
            $value = $form['salary'][$key] ?? null;
            if (is_float($value) || is_int($value)) {
                $form['salary'][$key] = (string) $value;
            }
        }

        return $form;
    }

    private static function references(array $form, Company $company, User $actor, ?JobListing $job, array &$errors): void
    {
        foreach (['language' => 'languages', 'work_format' => 'work_formats', 'education_level' => 'education_levels'] as $field => $kind) {
            if (isset($form[$field]) && ! self::referenceCode($kind, $form[$field])) {
                $errors['form.'.$field] = __('jobboard_validation.active_option');
            }
        }
        $contract = $form['conditions']['contract_type'] ?? null;
        if ($contract !== null && ! self::referenceCode('contract_types', $contract)) {
            $errors['form.conditions.contract_type'] = __('jobboard_validation.active_contract');
        }
        if (isset($form['subcategory_id'])) {
            $parent = DB::table('reference_entries')->where(['kind' => 'categories', 'native_id' => $form['category_id'], 'active' => true])->value('id');
            if ($parent === null || ! DB::table('reference_entries')->where(['kind' => 'subcategories', 'id' => $form['subcategory_id'], 'parent_id' => $parent])->exists()) {
                $errors['form.subcategory_id'] = __('jobboard_validation.subcategory');
            }
        }
        if (isset($form['department_id']) && ! DB::table('job_form_departments')->where(['id' => $form['department_id'], 'company_id' => $company->id])->exists()) {
            $errors['form.department_id'] = __('jobboard_validation.company_department');
        }
        if (isset($form['recruiter_id'])) {
            $recruiter = User::find($form['recruiter_id']);
            if (! $recruiter || ! CompanyAccess::hasAbility($recruiter, $company, CompanyAccess::APPLICATIONS_MANAGE)
                || (CompanyAccess::isAssignedOnly($actor, $company) && $job !== null
                    && ! CompanyAccess::allows($recruiter, $company, CompanyAccess::APPLICATIONS_MANAGE, $job->id))) {
                $errors['form.recruiter_id'] = __('jobboard_validation.company_recruiter');
            }
        }
        $languages = $form['languages'] ?? [];
        if ($languages !== []) {
            $codes = array_map(strtolower(...), [...array_column($languages, 'language'), ...array_column($languages, 'level')]);
            $available = DB::table('reference_entries')->where('active', true)
                ->whereIn('kind', ['languages', 'language_levels'])
                ->whereIn(DB::raw('LOWER(code)'), array_unique($codes))->get(['kind', 'code'])
                ->mapWithKeys(fn ($row) => [$row->kind.':'.strtolower($row->code) => true])->all();
            foreach ($languages as $index => $language) {
                if (! isset($available['languages:'.strtolower($language['language'])])) {
                    $errors['form.languages.'.$index.'.language'] = __('jobboard_validation.active_language');
                }
                if (! isset($available['language_levels:'.strtolower($language['level'])])) {
                    $errors['form.languages.'.$index.'.level'] = __('jobboard_validation.active_language_level');
                }
            }
        }

        $ids = [];
        foreach (['required_skill_ids', 'preferred_skill_ids'] as $field) {
            foreach ($form[$field] ?? [] as $index => $id) {
                $ids["form.{$field}.{$index}"] = $id;
            }
        }
        foreach (BatchedIds::missing($ids, NativeReferences::active(DB::table('skills'), 'skills', 'skills')) as $field) {
            $errors[$field] = __('validation.exists', ['attribute' => str_replace('_', ' ', $field)]);
        }

        self::location($form, $errors);
    }

    private static function location(array $form, array &$errors, bool $complete = true): void
    {
        $place = $form['location'] ?? [];
        ['country' => $country, 'region' => $region, 'city' => $city, 'errors' => $hierarchy] =
            ValidLocationHierarchy::check($place['country'] ?? null, $place['region_id'] ?? null, $place['city_id'] ?? null);
        foreach ($hierarchy as $field => $message) {
            $errors['form.location.'.$field] = $message;
        }

        if ($complete && $form['work_format'] !== 'remote' && $hierarchy === []) {
            if ($country === null) {
                $errors['form.location.country'] = __('geography.invalid_country');
            } elseif ($region === null && $country->regions()->where('is_active', true)->exists()) {
                $errors['form.location.region_id'] = __('geography.region_required');
            } elseif ($city === null && ($region?->cities() ?? $country->directCities())->where('is_active', true)->exists()) {
                $errors['form.location.city_id'] = __('geography.city_required');
            } elseif ($city === null && empty($place['city_name'])) {
                $errors['form.location.city_name'] = __('geography.city_required');
            }
        }

        $remote = $place['remote_countries'] ?? [];
        if ($remote !== []) {
            $active = Country::query()->where('is_active', true)->whereIn('code', $remote)->pluck('code')->all();
            foreach ($remote as $index => $code) {
                if (! in_array($code, $active, true)) {
                    $errors['form.location.remote_countries.'.$index] = __('geography.invalid_country');
                }
            }
        }
    }

    private static function ranges(array $form, array &$errors): void
    {
        $salary = $form['salary'] ?? [];
        if (isset($salary['min'], $salary['max']) && (float) $salary['min'] > (float) $salary['max']) {
            $errors['form.salary.max'] = __('jobboard_validation.salary_max');
        }
        if (isset($salary['min']) || isset($salary['max'])) {
            if (empty($salary['currency'])) {
                $errors['form.salary.currency'] = __('jobboard_validation.salary_currency');
            }
            if (empty($salary['period'])) {
                $errors['form.salary.period'] = __('jobboard_validation.salary_period');
            }
        }
        if (! empty($salary['currency']) && ! self::referenceCode('currencies', $salary['currency'])) {
            $errors['form.salary.currency'] = __('jobboard_validation.currency');
        }
        if (isset($form['experience_min'], $form['experience_max']) && (float) $form['experience_min'] > (float) $form['experience_max']) {
            $errors['form.experience_max'] = __('jobboard_validation.experience_max');
        }
        if (isset($form['location']['latitude']) xor isset($form['location']['longitude'])) {
            $key = isset($form['location']['latitude']) ? 'longitude' : 'latitude';
            $errors['form.location.'.$key] = __('jobboard_validation.coordinate_pair');
        }
        if (isset($form['conditions']['starts_on'], $form['conditions']['application_deadline'])
            && $form['conditions']['starts_on'] < $form['conditions']['application_deadline']) {
            $errors['form.conditions.starts_on'] = __('jobboard_validation.deadline_order');
        }
        if (($form['application']['method'] ?? 'internal') === 'external' && empty($form['application']['external_url'])) {
            $errors['form.application.external_url'] = __('jobboard_validation.external_application');
        }
        $skills = array_merge($form['required_skill_ids'] ?? [], $form['preferred_skill_ids'] ?? []);
        if (count($skills) > 50 || count($skills) !== count(array_unique($skills))) {
            $errors['form.preferred_skill_ids'] = __('jobboard_validation.skills_limit');
        }
    }

    private static function screening(array $questions, array &$errors): void
    {
        foreach ($questions as $index => $question) {
            $key = 'form.screening_questions.'.$index;
            if (in_array($question['type'], ['single', 'multiple'], true)) {
                $choices = array_map(fn ($choice) => mb_strtolower(trim($choice)), $question['choices'] ?? []);
                if (count($choices) < 2 || count(array_unique($choices)) !== count($choices)) {
                    $errors[$key.'.choices'] = __('jobboard_validation.screening_choices');
                }
            }
            if ($question['type'] === 'number' && isset($question['min'], $question['max']) && (float) $question['min'] > (float) $question['max']) {
                $errors[$key.'.max'] = __('jobboard_validation.screening_max');
            }
        }
    }

    public static function referenceCode(string $kind, string $code): ?object
    {
        if ($kind === 'countries') {
            return Country::query()->where(['code' => strtoupper($code), 'is_active' => true])->first();
        }

        return DB::table('reference_entries')->where(['kind' => $kind, 'active' => true])->whereRaw('LOWER(code) = ?', [mb_strtolower($code)])->first();
    }

    private static function labels(): array
    {
        $map = [];
        foreach (self::FIELDS as $field) {
            $map['form.'.$field] = str_replace('_', ' ', $field);
        }

        return [...$map, 'form.category_id' => 'category', 'form.job_type_id' => 'employment type', 'form.priority' => 'vacancy priority'];
    }
}
