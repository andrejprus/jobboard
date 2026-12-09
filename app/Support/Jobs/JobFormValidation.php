<?php

namespace App\Support\Jobs;

use App\Models\Company;
use App\Models\Country;
use App\Rules\ValidLocationHierarchy;
use App\Models\JobListing;
use App\Models\User;
use App\Support\Cabinets\NativeReferences;
use App\Support\Companies\CompanyAccess;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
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
        $presence = $required ? 'required' : 'nullable';
        $currency = ['nullable', 'regex:/^[A-Z]{3}$/'];
        $country = ['nullable', 'regex:/^[A-Z]{2}$/'];
        $position = ['nullable', 'integer', 'min:1'];
        $amount = ['nullable', 'regex:/^(?:0|[1-9]\d{0,8})(?:\.\d{1,2})?$/'];
        $bool = ['sometimes', 'boolean'];
        $url = function (string $attribute, mixed $value, \Closure $fail): void {
            if (! JobDescription::safeUrl($value)) {
                $fail('Use a valid HTTP or HTTPS address.');
            }
        };
        $rules = [
            'form' => ['present', 'array:'.implode(',', self::FIELDS)],
            'form.title' => [$presence, 'string', 'max:150', ...($required ? ['min:3'] : [])],
            'form.category_id' => [$presence, 'integer', 'min:1'],
            'form.subcategory_id' => $position,
            'form.job_type_id' => [$presence, 'integer', 'min:1'],
            'form.language' => [$presence, 'regex:/^[a-z]{2,3}(?:-[a-z0-9]{2,8})?$/'],
            'form.work_format' => [$presence, Rule::in(self::WORK_FORMATS)],
            'form.career_level' => [$presence, Rule::in(self::CAREER_LEVELS)],
            'form.department_id' => $position,
            'form.recruiter_id' => $position,
            'form.priority' => [$presence, Rule::in(self::PRIORITIES)],
            'form.openings' => [$presence, 'integer', 'between:1,1000'],
            'form.summary' => ['nullable', 'string', 'max:500'],
            'form.description' => [$presence, 'array'],
            'form.hiring_process' => ['nullable', 'string', 'max:5000'],
            'form.education_level' => ['nullable', 'string', 'max:80'],
            'form.salary' => ['nullable', 'array:min,max,currency,period,basis,negotiable,visible'],
            'form.salary.min' => $amount,
            'form.salary.max' => $amount,
            'form.salary.currency' => $currency,
            'form.salary.period' => ['nullable', Rule::in(self::SALARY_PERIODS)],
            'form.salary.basis' => ['nullable', Rule::in(self::SALARY_BASES)],
            'form.salary.negotiable' => $bool,
            'form.salary.visible' => $bool,
            'form.location' => ['nullable', 'array:country,region_id,city_id,city_name,postal_code,latitude,longitude,remote_countries,relocation,visa_sponsorship'],
            'form.location.country' => $country,
            'form.location.region_id' => $position,
            'form.location.city_id' => $position,
            'form.location.city_name' => ['nullable', 'string', 'max:120'],
            'form.location.postal_code' => ['nullable', 'string', 'max:20'],
            'form.location.latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'form.location.longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'form.location.remote_countries' => ['nullable', 'array', 'list', 'max:100'],
            'form.location.remote_countries.*' => ['required', 'distinct', 'regex:/^[A-Z]{2}$/'],
            'form.location.relocation' => $bool,
            'form.location.visa_sponsorship' => $bool,
            'form.required_skill_ids' => ['nullable', 'array', 'list', 'max:50'],
            'form.required_skill_ids.*' => ['required', 'integer', 'distinct', 'min:1'],
            'form.preferred_skill_ids' => ['nullable', 'array', 'list', 'max:50'],
            'form.preferred_skill_ids.*' => ['required', 'integer', 'distinct', 'min:1'],
            'form.languages' => ['nullable', 'array', 'list', 'max:20'],
            'form.languages.*' => ['array:language,level,required'],
            'form.languages.*.language' => [$presence, 'distinct', 'regex:/^[a-z]{2,3}(?:-[a-z0-9]{2,8})?$/'],
            'form.languages.*.level' => [$presence, Rule::in(['A1', 'A2', 'B1', 'B2', 'C1', 'C2', 'native'])],
            'form.languages.*.required' => $bool,
            'form.experience_min' => ['nullable', 'numeric', 'between:0,60'],
            'form.experience_max' => ['nullable', 'numeric', 'between:0,60'],
            'form.conditions' => ['nullable', 'array:weekly_hours,schedule,contract_type,starts_on,application_deadline,probation_months,travel_percent'],
            'form.conditions.weekly_hours' => ['nullable', 'numeric', 'between:1,168'],
            'form.conditions.schedule' => ['nullable', 'string', 'max:150'],
            'form.conditions.contract_type' => ['nullable', 'string', 'max:80'],
            'form.conditions.starts_on' => ['nullable', 'date_format:Y-m-d', ...($publish ? ['after_or_equal:today'] : [])],
            'form.conditions.application_deadline' => ['nullable', 'date_format:Y-m-d', ...($publish ? ['after_or_equal:today'] : [])],
            'form.conditions.probation_months' => ['nullable', 'integer', 'between:0,24'],
            'form.conditions.travel_percent' => ['nullable', 'integer', 'between:0,100'],
            'form.application' => ['nullable', 'array:method,external_url,resume_required,cover_letter_required'],
            'form.application.method' => ['nullable', Rule::in(['internal', 'external'])],
            'form.application.external_url' => ['nullable', 'string', 'max:2048', $url],
            'form.application.resume_required' => $bool,
            'form.application.cover_letter_required' => $bool,
            'form.contact' => ['nullable', 'array:visibility,name,email,phone'],
            'form.contact.visibility' => ['nullable', Rule::in(self::CONTACT_VISIBILITIES)],
            'form.contact.name' => ['nullable', 'string', 'max:150'],
            'form.contact.email' => ['nullable', 'email', 'max:254'],
            'form.contact.phone' => ['nullable', 'regex:/^\+?[\d\s().-]{5,35}$/'],
            'form.screening_questions' => ['nullable', 'array', 'list', 'max:10'],
            'form.screening_questions.*' => ['array:id,label,type,required,choices,min,max,max_length'],
            'form.screening_questions.*.id' => ['nullable', 'distinct', 'regex:/^[A-Za-z0-9_-]{1,48}$/'],
            'form.screening_questions.*.label' => [$presence, 'string', 'max:500', 'distinct', ...($required ? ['min:3'] : [])],
            'form.screening_questions.*.type' => [$presence, Rule::in(ScreeningQuestions::TYPES)],
            'form.screening_questions.*.required' => $bool,
            'form.screening_questions.*.choices' => ['nullable', 'array', 'list', 'max:30'],
            'form.screening_questions.*.choices.*' => [$presence, 'string', 'max:150'],
            'form.screening_questions.*.min' => ['nullable', 'numeric', 'between:-1000000000,1000000000'],
            'form.screening_questions.*.max' => ['nullable', 'numeric', 'between:-1000000000,1000000000'],
            'form.screening_questions.*.max_length' => ['nullable', 'integer', 'between:1,2000'],
        ];
        foreach (['responsibilities', 'requirements', 'preferred_qualifications', 'benefits', 'certificates'] as $name) {
            $rules['form.'.$name] = ['nullable', 'array', 'list', 'max:50'];
            $rules['form.'.$name.'.*'] = [$presence, 'string', 'max:500'];
        }
        if ($required) {
            $rules['form.category_id'][] = NativeReferences::exists('categories', 'categories');
            $rules['form.job_type_id'][] = NativeReferences::exists('job_types', 'employment_types');
            $rules['form.subcategory_id'][] = self::referenceId('subcategories');
            $rules['form.required_skill_ids.*'][] = NativeReferences::exists('skills', 'skills');
            $rules['form.preferred_skill_ids.*'][] = NativeReferences::exists('skills', 'skills');
        }

        $validated = Validator::make(['form' => $form], $rules, [], self::labels())->validate()['form'];
        if (isset($validated['description'])) {
            $document = JobDescription::document($validated['description']);
            $length = mb_strlen(trim(JobDescription::plain($document)));
            if ($length > 30000 || ($required && $length < 50)) {
                throw ValidationException::withMessages(['form.description' => 'The plain-text description must have '.($required ? 'between 50 and ' : 'at most ').'30,000 characters.']);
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
                $errors['form.'.$field] = 'Choose an active option.';
            }
        }
        $contract = $form['conditions']['contract_type'] ?? null;
        if ($contract !== null && ! self::referenceCode('contract_types', $contract)) {
            $errors['form.conditions.contract_type'] = 'Choose an active contract type.';
        }
        if (isset($form['subcategory_id'])) {
            $parent = DB::table('reference_entries')->where(['kind' => 'categories', 'native_id' => $form['category_id'], 'active' => true])->value('id');
            if ($parent === null || ! DB::table('reference_entries')->where(['kind' => 'subcategories', 'id' => $form['subcategory_id'], 'parent_id' => $parent])->exists()) {
                $errors['form.subcategory_id'] = 'Choose a subcategory within the selected category.';
            }
        }
        if (isset($form['department_id']) && ! DB::table('job_form_departments')->where(['id' => $form['department_id'], 'company_id' => $company->id])->exists()) {
            $errors['form.department_id'] = 'Choose a department in this company.';
        }
        if (isset($form['recruiter_id'])) {
            $recruiter = User::find($form['recruiter_id']);
            if (! $recruiter || ! CompanyAccess::hasAbility($recruiter, $company, CompanyAccess::APPLICATIONS_MANAGE)
                || (CompanyAccess::isAssignedOnly($actor, $company) && $job !== null
                    && ! CompanyAccess::allows($recruiter, $company, CompanyAccess::APPLICATIONS_MANAGE, $job->id))) {
                $errors['form.recruiter_id'] = 'Choose an eligible recruiter in this company.';
            }
        }
        foreach ($form['languages'] ?? [] as $index => $language) {
            if (! self::referenceCode('languages', $language['language'])) {
                $errors['form.languages.'.$index.'.language'] = 'Choose an active language.';
            }
            if (! self::referenceCode('language_levels', $language['level'])) {
                $errors['form.languages.'.$index.'.level'] = 'Choose an active proficiency level.';
            }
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
            $errors['form.salary.max'] = 'The maximum must be at least the minimum salary.';
        }
        if (isset($salary['min']) || isset($salary['max'])) {
            if (empty($salary['currency'])) {
                $errors['form.salary.currency'] = 'Choose an active currency for this salary.';
            }
            if (empty($salary['period'])) {
                $errors['form.salary.period'] = 'Choose how often this salary is paid.';
            }
        }
        if (! empty($salary['currency']) && ! self::referenceCode('currencies', $salary['currency'])) {
            $errors['form.salary.currency'] = 'Choose an active currency.';
        }
        if (isset($form['experience_min'], $form['experience_max']) && (float) $form['experience_min'] > (float) $form['experience_max']) {
            $errors['form.experience_max'] = 'Maximum experience must be at least the minimum.';
        }
        if (isset($form['location']['latitude']) xor isset($form['location']['longitude'])) {
            $key = isset($form['location']['latitude']) ? 'longitude' : 'latitude';
            $errors['form.location.'.$key] = 'Enter both coordinates, or leave both empty.';
        }
        if (isset($form['conditions']['starts_on'], $form['conditions']['application_deadline'])
            && $form['conditions']['starts_on'] < $form['conditions']['application_deadline']) {
            $errors['form.conditions.starts_on'] = 'The start date must be on or after the application deadline.';
        }
        if (($form['application']['method'] ?? 'internal') === 'external' && empty($form['application']['external_url'])) {
            $errors['form.application.external_url'] = 'Enter the external application page.';
        }
        $skills = array_merge($form['required_skill_ids'] ?? [], $form['preferred_skill_ids'] ?? []);
        if (count($skills) > 50 || count($skills) !== count(array_unique($skills))) {
            $errors['form.preferred_skill_ids'] = 'Select up to 50 distinct skills across both lists.';
        }
    }

    private static function screening(array $questions, array &$errors): void
    {
        foreach ($questions as $index => $question) {
            $key = 'form.screening_questions.'.$index;
            if (in_array($question['type'], ['single', 'multiple'], true)) {
                $choices = array_map(fn ($choice) => mb_strtolower(trim($choice)), $question['choices'] ?? []);
                if (count($choices) < 2 || count(array_unique($choices)) !== count($choices)) {
                    $errors[$key.'.choices'] = 'Enter at least two distinct choices.';
                }
            }
            if ($question['type'] === 'number' && isset($question['min'], $question['max']) && (float) $question['min'] > (float) $question['max']) {
                $errors[$key.'.max'] = 'The maximum answer must be at least the minimum.';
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

    private static function referenceId(string $kind): Exists
    {
        return Rule::exists('reference_entries', 'id')->where('kind', $kind)->where('active', true);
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
