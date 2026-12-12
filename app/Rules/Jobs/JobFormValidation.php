<?php

namespace App\Rules\Jobs;

use App\Enums\CandidateProfiles\LanguageProficiency;
use App\Enums\Jobs\ApplicationMethod;
use App\Enums\Jobs\JobWorkMode;
use App\Enums\Jobs\ProbationPeriodUnit;
use App\Enums\Jobs\ScreeningQuestionType;
use App\Filters\BooleanSearch;
use App\Models\Companies\Company;
use App\Models\Geography\Country;
use App\Models\JobCategories\ReferenceEntry;
use App\Rules\JobCategories\OccupationPath;
use App\Models\Jobs\JobFormDepartment;
use App\Models\Jobs\JobFormDetails;
use App\Models\Jobs\JobListing;
use App\Models\Skills\Skill;
use App\Models\Users\User;
use App\Rules\BatchedIds;
use App\Rules\Geography\ValidLocationHierarchy;
use App\Rules\ValidSalaryRange;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\ContentManagement\RichTextDocument;
use App\Support\Jobs\ApplicationDeadline;
use App\Support\MinorUnits;
use Carbon\CarbonInterface;
use CommerceGuys\Addressing\AddressFormat\AddressFormatRepository;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use SanderMuller\FluentValidation\RuleSet;

final class JobFormValidation
{
    public const DESCRIPTION_MAX_LENGTH = 30_000;

    private const FIELDS = [
        'title', 'category_id', 'subcategory_id', 'profession_id', 'specialization_id', 'additional_category_ids',
        'job_type_id', 'language', 'work_mode', 'work_format', 'career_level',
        'department_id', 'company_office_id', 'recruiter_id', 'priority', 'openings', 'summary', 'description',
        'responsibilities', 'requirements', 'preferred_qualifications', 'benefits', 'benefit_codes', 'hiring_process', 'hiring_process_document',
        'education_level', 'salary', 'location', 'additional_locations', 'required_skill_ids', 'preferred_skill_ids', 'languages',
        'experience_min', 'experience_max', 'certificates', 'required_certification_ids', 'preferred_certification_ids',
        'conditions', 'application', 'contact', 'screening_questions', 'expires_on',
    ];

    public static function draft(array $form): array
    {
        $form = RuleSet::from(self::draftRules())->validate(['form' => self::normalize($form)])['form'];
        self::assertSkillLists($form);

        return self::prepareValidatedDraft($form);
    }

    public static function draftRules(): array
    {
        return JobFormRules::schema(self::FIELDS, complete: false);
    }

    public static function prepareValidatedDraft(array $form): array
    {
        unset($form['work_mode']);
        $form = JobOccupationRules::normalize(self::documents($form, complete: false));
        $errors = [];
        self::location($form, $errors, complete: false);
        self::additionalLocations($form, $errors);
        JobOccupationRules::validate($form, $errors);
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $form;
    }

    public static function companyOfficeIsAvailable(array $form, Company $company, ?int $previousOffice): bool
    {
        return ! isset($form['company_office_id']) || (int) $form['company_office_id'] === $previousOffice
            || $company->offices()->where('is_active', true)->whereKey($form['company_office_id'])->exists();
    }

    /** @return array{form: array, countryName: ?string} */
    public static function publication(array $form, Company $company, User $actor, ?JobListing $job, bool $publish, CarbonInterface $now): array
    {
        $previous = $job === null ? [] : JobFormDetails::forJob($job)->data ?? [];
        $dates = ['expires_on', 'conditions.starts_on', 'conditions.application_deadline'];
        if (! $publish) {
            $expiresOn = $job?->expires_at?->toDateString();
            $previous['expires_on'] = array_key_exists('expires_on', $previous) ? $previous['expires_on'] : $expiresOn;
            $previous['conditions']['application_deadline'] ??= $expiresOn;
            $dates = $job?->isAvailable()
                ? array_filter($dates, fn (string $field) => Arr::get($form, $field) !== Arr::get($previous, $field))
                : [];
        }
        $rules = JobFormRules::schema(self::FIELDS, complete: true, futureDates: $dates);
        $valid = RuleSet::from($rules)->validate(['form' => self::normalize($form)])['form'];
        unset($valid['work_mode']);
        self::assertSkillLists($valid);
        $form = JobOccupationRules::normalize(self::documents($valid, complete: true));
        $errors = [];
        self::references($form, $company, $actor, $job, $previous, $errors);
        JobOccupationRules::validate($form, $errors);
        $country = self::location($form, $errors);
        self::additionalLocations($form, $errors);
        $checkCurrentTime = in_array('conditions.application_deadline', $dates, true);
        $deadlineChanged = Arr::get($form, 'conditions.application_deadline') !== Arr::get($previous, 'conditions.application_deadline');
        $earliestDeadline = $checkCurrentTime ? $now : ($deadlineChanged ? $job?->published_at : null);
        self::ranges($form, $errors, $earliestDeadline, editingOpenJob: $checkCurrentTime && ! $publish);
        self::screening($form['screening_questions'] ?? [], $errors);
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return ['form' => $form, 'countryName' => $country?->name];
    }

    private static function documents(array $validated, bool $complete): array
    {
        if (isset($validated['description'])) {
            $document = RichTextDocument::document($validated['description'], 'form.description');
            $length = mb_strlen(trim(RichTextDocument::plain($document)));
            if ($length > self::DESCRIPTION_MAX_LENGTH || ($complete && $length < 50)) {
                $key = $complete ? 'jobboard_validation.description_range' : 'jobboard_validation.description_max';
                throw ValidationException::withMessages(['form.description' => __($key)]);
            }
            $validated['description'] = $document;
        }
        if (isset($validated['hiring_process_document'])) {
            $document = RichTextDocument::document($validated['hiring_process_document'], 'form.hiring_process_document', 5000);
            $plain = trim(RichTextDocument::plain($document));
            $validated['hiring_process_document'] = $plain === '' ? null : $document;
            $validated['hiring_process'] = $plain === '' ? null : $plain;
        }

        return $validated;
    }

    public static function normalize(array $form): array
    {
        $form = OccupationPath::resolve($form, 'form.');
        $mode = $form['work_mode'] ?? null;
        if (is_string($mode) && ($mode = JobWorkMode::tryFrom($mode)) !== null) {
            $form['work_format'] = $mode->referenceCode();
        } elseif (($form['work_format'] ?? null) === JobWorkMode::Office->value) {
            $form['work_format'] = JobWorkMode::Office->referenceCode();
        }

        foreach (['language', 'education_level', 'career_level', 'conditions.contract_type'] as $key) {
            $value = Arr::get($form, $key);
            if (is_string($value)) {
                Arr::set($form, $key, mb_strtolower(trim($value)));
            }
        }
        if (is_array($form['benefit_codes'] ?? null)) {
            $form['benefit_codes'] = array_map(fn ($value) => is_string($value) ? strtolower(trim($value)) : $value, $form['benefit_codes']);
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
        if (is_array($form['additional_locations'] ?? null)) {
            foreach ($form['additional_locations'] as &$place) {
                if (is_array($place) && is_string($place['country'] ?? null)) {
                    $place['country'] = strtoupper(trim($place['country']));
                }
            }
        }
        if (is_array($form['languages'] ?? null)) {
            foreach ($form['languages'] as &$language) {
                if (is_string($language['language'] ?? null)) {
                    $language['language'] = strtolower(trim($language['language']));
                }
                if (is_string($language['level'] ?? null)) {
                    $value = trim($language['level']);
                    $language['level'] = strtolower($value) === LanguageProficiency::Native->value ? LanguageProficiency::Native->value : strtoupper($value);
                }
            }
        }
        foreach (['min', 'max'] as $key) {
            $value = $form['salary'][$key] ?? null;
            if (is_float($value) || is_int($value)) {
                $form['salary'][$key] = MinorUnits::decimalText($value);
            }
        }
        foreach (['experience_min', 'experience_max'] as $key) {
            $value = $form[$key] ?? null;
            if (is_string($value) && ($years = filter_var($value, FILTER_VALIDATE_INT)) !== false) {
                $form[$key] = $years;
            }
        }

        return $form;
    }

    private static function references(array $form, Company $company, User $actor, ?JobListing $job, array $previous, array &$errors): void
    {
        if (isset($form['career_level']) && $form['career_level'] !== ($previous['career_level'] ?? null)
            && ! self::referenceCode('experience_levels', $form['career_level'])) {
            $errors['form.career_level'] = __('jobboard_validation.active_option');
        }
        $benefits = $form['benefit_codes'] ?? [];
        if ($benefits !== []) {
            $activeBenefits = ReferenceEntry::query()->where(['kind' => 'benefits', 'active' => true])
                ->whereIn('code', $benefits)->pluck('code')->all();
            $allowedBenefits = [...$activeBenefits, ...($previous['benefit_codes'] ?? [])];
            foreach ($benefits as $index => $code) {
                if (! in_array($code, $allowedBenefits, true)) {
                    $errors['form.benefit_codes.'.$index] = __('jobboard_validation.active_option');
                }
            }
        }
        if (isset($form['work_format']) && $form['work_format'] !== ($previous['work_format'] ?? null)
            && ! self::referenceCode('work_formats', $form['work_format'])) {
            $errors['form.work_format'] = __('jobboard_validation.active_option');
        }
        foreach (['language' => 'languages', 'education_level' => 'education_levels'] as $field => $kind) {
            if (isset($form[$field]) && ! self::referenceCode($kind, $form[$field])) {
                $errors['form.'.$field] = __('jobboard_validation.active_option');
            }
        }
        $contract = $form['conditions']['contract_type'] ?? null;
        if ($contract !== null && ! self::referenceCode('contract_types', $contract)) {
            $errors['form.conditions.contract_type'] = __('jobboard_validation.active_contract');
        }
        if (! self::companyOfficeIsAvailable($form, $company, $job?->company_office_id)) {
            $errors['form.company_office_id'] = __('jobboard_validation.active_option');
        }
        if (isset($form['department_id']) && ! JobFormDepartment::query()->where('company_id', $company->id)->whereKey($form['department_id'])->exists()) {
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
            $available = ReferenceEntry::query()->where('active', true)
                ->whereIn('kind', ['languages', 'language_levels'])
                ->where(static function (Builder $entries) use ($codes): void {
                    foreach (array_unique($codes) as $code) {
                        BooleanSearch::whereCaseInsensitiveEquals($entries, 'code', $code, 'or');
                    }
                })->get(['kind', 'code'])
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
        foreach (BatchedIds::missing($ids, Skill::query()->visibleForDiscovery()) as $field) {
            $attribute = substr($field, 0, strrpos($field, '.'));
            $errors[$field] = __('validation.exists', ['attribute' => __('validation.attributes')[$attribute]]);
        }
    }

    private static function location(array &$form, array &$errors, bool $complete = true): ?Country
    {
        $place = $form['location'] ?? [];
        ['country' => $country, 'region' => $region, 'city' => $city, 'errors' => $hierarchy] =
            ValidLocationHierarchy::check($place['country'] ?? null, $place['region_id'] ?? null, $place['city_id'] ?? null);
        foreach ($hierarchy as $field => $message) {
            $errors['form.location.'.$field] = $message;
        }
        if ($city !== null) {
            $form['location']['city_name'] = $city->name;
        }

        if ($complete && $form['work_format'] !== JobWorkMode::Remote->referenceCode() && $hierarchy === []) {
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

        if (isset($place['postal_code'])) {
            if ($country !== null) {
                $pattern = (new AddressFormatRepository)->get($country->code)->getPostalCodePattern();
                if ($pattern !== null && preg_match('~\A(?:'.str_replace('~', '\\~', $pattern).')\z~iu', trim($place['postal_code'])) !== 1) {
                    $errors['form.location.postal_code'] = __('jobboard_validation.postal_format');
                }
            } elseif ($complete && $hierarchy === []) {
                $errors['form.location.country'] = __('jobboard_validation.postal_country');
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

        return $country;
    }

    private static function additionalLocations(array &$form, array &$errors): void
    {
        $places = $form['additional_locations'] ?? [];
        $filters = array_map(fn (array $place) => ['country_code' => $place['country'] ?? null, ...$place], $places);
        foreach (ValidLocationHierarchy::checkSearches($filters) as $index => $result) {
            $prefix = 'form.additional_locations.'.$index.'.';
            foreach ($result['errors'] as $field => $message) {
                $errors[$prefix.$field] = $message;
            }
            $city = $result['city'];
            $form['additional_locations'][$index]['city_name'] = $city?->name;
            if ($city !== null && $city->id === (int) ($form['location']['city_id'] ?? 0)) {
                $errors[$prefix.'city_id'] = __('validation.distinct', ['attribute' => __('validation.attributes.city_id')]);
            }
        }
    }

    private static function ranges(array $form, array &$errors, ?CarbonInterface $earliestDeadline, bool $editingOpenJob): void
    {
        $salary = $form['salary'] ?? [];
        if (isset($salary['min'], $salary['max']) && ! ValidSalaryRange::allows($salary['min'], $salary['max'])) {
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
        if (isset($form['experience_min'], $form['experience_max']) && $form['experience_min'] > $form['experience_max']) {
            $errors['form.experience_max'] = __('jobboard_validation.experience_max');
        }
        if (isset($form['location']['latitude']) xor isset($form['location']['longitude'])) {
            $key = isset($form['location']['latitude']) ? 'longitude' : 'latitude';
            $errors['form.location.'.$key] = __('jobboard_validation.coordinate_pair');
        }
        $conditions = $form['conditions'] ?? [];
        if (isset($conditions['application_deadline']) && ($deadline = ApplicationDeadline::instant($conditions['application_deadline'])) !== null) {
            if ($earliestDeadline !== null && $deadline->lessThan($earliestDeadline)) {
                $errors['form.conditions.application_deadline'] = $editingOpenJob
                    ? __('jobboard_validation.application_deadline_in_past')
                    : __('jobboard_validation.application_deadline_before_publication');
            }
            if (isset($conditions['starts_on']) && $deadline->greaterThan(ApplicationDeadline::endOfDay($conditions['starts_on']))) {
                $errors['form.conditions.starts_on'] = __('jobboard_validation.deadline_order');
            }
            if (isset($form['expires_on']) && $deadline->greaterThan(ApplicationDeadline::endOfDay($form['expires_on']))) {
                $errors['form.expires_on'] = __('jobboard_validation.expiry_after_deadline');
            }
        }
        $unit = isset($conditions['probation_period_unit']) ? ProbationPeriodUnit::from($conditions['probation_period_unit']) : null;
        $period = $conditions['probation_period'] ?? null;
        if ($period !== null && $unit === null) {
            $errors['form.conditions.probation_period_unit'] = __('jobboard_validation.probation_unit');
        } elseif ($unit !== null && $period === null) {
            $errors['form.conditions.probation_period'] = __('jobboard_validation.probation_duration');
        } elseif ($unit !== null && $period > $unit->maximum()) {
            $errors['form.conditions.probation_period'] = __('jobboard_validation.probation_limit');
        }
        if (isset($conditions['business_travel_required']) && ! $conditions['business_travel_required'] && ($conditions['travel_percent'] ?? 0) > 0) {
            $errors['form.conditions.travel_percent'] = __('jobboard_validation.travel_disabled');
        }
        if (($form['application']['method'] ?? null) === ApplicationMethod::External->value && empty($form['application']['external_url'])) {
            $errors['form.application.external_url'] = __('jobboard_validation.external_application');
        }
    }

    public static function assertSkillLists(array $form, string $prefix = 'form.'): void
    {
        $skills = [...($form['required_skill_ids'] ?? []), ...($form['preferred_skill_ids'] ?? [])];
        if (count($skills) > 50 || count($skills) !== count(array_unique($skills))) {
            throw ValidationException::withMessages([$prefix.'preferred_skill_ids' => __('jobboard_validation.skills_limit')]);
        }
    }

    private static function screening(array $questions, array &$errors): void
    {
        foreach ($questions as $index => $question) {
            $key = 'form.screening_questions.'.$index;
            $type = ScreeningQuestionType::from($question['type']);
            if ($type->hasChoices()) {
                $choices = array_map(fn ($choice) => mb_strtolower(trim($choice)), $question['choices'] ?? []);
                if (count($choices) < 2 || count(array_unique($choices)) !== count($choices)) {
                    $errors[$key.'.choices'] = __('jobboard_validation.screening_choices');
                }
            }
            if ($type === ScreeningQuestionType::Number && isset($question['min'], $question['max']) && (float) $question['min'] > (float) $question['max']) {
                $errors[$key.'.max'] = __('jobboard_validation.screening_max');
            }
        }
    }

    public static function referenceCode(string $kind, string $code): ?ReferenceEntry
    {
        $entries = ReferenceEntry::query()->where(['kind' => $kind, 'active' => true]);

        return BooleanSearch::whereCaseInsensitiveEquals($entries, 'code', mb_strtolower($code))->first();
    }
}
