<?php

namespace App\Queries\Jobs;

use App\Enums\JobCategories\ReferenceKind;
use App\Enums\Jobs\JobScheduleType;
use App\Models\JobCategories\JobType;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\PartnerVacancy;
use App\Models\Jobs\UztVacancy;
use App\Services\Localization\ManagedLanguage;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

final readonly class ExternalVacancyLabels
{
    private const FIELDS = [
        'profession_id', 'specialization_id', 'subcategory_id', 'category_id', 'employment_type',
        'work_mode', 'contract_type', 'experience_level', 'education_level',
        'skills', 'certifications', 'languages', 'benefits',
    ];

    private const FLAGS = [
        'no_experience' => 'jobs.search.noExperience',
        'experience_required' => 'jobs.external.experienceRequired',
        'driving_license_required' => 'jobs.external.drivingLicenseRequired',
        'access_to_own_car' => 'jobs.external.ownCarRequired',
        'internship' => 'jobs.search.internship',
        'relocation' => 'jobForm.ui.relocation-assistance',
        'visa_sponsorship' => 'jobForm.ui.visa-sponsorship',
        'business_travel_required' => 'jobForm.fields.businessTravel',
    ];

    private const PAY_MODELS = [
        'fixed' => 'jobs.external.payFixed', 'variable' => 'jobs.external.payVariable', 'mixed' => 'jobs.external.payMixed',
    ];

    /** @return array<string,string|true> */
    public function namedConditions(string $term, ?array $messages = null): array
    {
        $needle = mb_strtolower($term);
        $matches = [];
        foreach (JobScheduleType::cases() as $schedule) {
            if ($needle === mb_strtolower(__('enums.job_schedule_type.'.$schedule->value.'.label'))) {
                $matches['schedule_type'] = $schedule->value;
            }
        }
        $messages ??= $this->languages->publishedPageEntries(app()->getLocale(), ['jobs', 'jobForm']);
        foreach (self::FLAGS as $flag => $key) {
            if ($needle === mb_strtolower($messages[$key] ?? '')) {
                $matches[$flag] = true;
            }
        }
        foreach (self::PAY_MODELS as $model => $key) {
            if ($needle === mb_strtolower($messages[$key] ?? '')) {
                $matches['salary_type'] = $model;
            }
        }

        return $matches;
    }

    private const QUANTITIES = [
        'weekly_hours' => 'jobs.detail.weeklyHours',
        'openings' => 'employer.ui.number-of-openings',
    ];

    public function __construct(private JobFilterLabels $filters, private ManagedLanguage $languages) {}

    /** @param Collection<array-key, covariant PartnerVacancy|UztVacancy> $rows */
    public function apply(Collection $rows): void
    {
        if ($rows->isEmpty()) {
            return;
        }

        $rows = $rows->values();
        $selections = $slugs = $professions = $requirements = [];
        foreach ($rows as $index => $row) {
            $facts = $row->facts ?? [];
            $requirements[$index] = $facts;
            if (is_string($facts['employment_type'] ?? null)) {
                $slugs[$facts['employment_type']] = true;
            }
            if (isset($row->profession_id) && ! isset($row->subcategory_id)) {
                $professions[$row->profession_id] = true;
            }
        }

        // Feeds use the job type slug. UŽT supplies the profession without its parent branch.
        $types = $slugs ? JobType::query()->whereIn('slug', array_keys($slugs))->pluck('id', 'slug')->all() : [];
        $branches = $professions ? ReferenceEntry::query()->where('kind', ReferenceKind::Professions)
            ->where('active', true)->withoutInactiveAncestors()->whereKey(array_keys($professions))
            ->pluck('parent_id', 'id')->all() : [];

        foreach ($rows as $index => $row) {
            $facts = $requirements[$index];
            $selections[] = [
                ...Arr::only($facts, self::FIELDS),
                'profession_id' => $row->profession_id ?? null,
                'subcategory_id' => $row->subcategory_id ?? $branches[$row->profession_id ?? 0] ?? null,
                'category_id' => $row->category_id ?? null,
                'employment_type' => is_string($facts['employment_type'] ?? null) ? $types[$facts['employment_type']] ?? null : null,
            ];
        }

        // Geography already appears in the source line. Only resolve the job filters.
        $resolved = $this->filters->resolve($selections, []);
        $messages = null;
        $locale = app()->getLocale();
        $text = function (string $key) use ($locale, &$messages): ?string {
            $messages ??= $this->languages->publishedPageEntries($locale, ['jobs', 'jobForm', 'employer']);

            return $messages[$key] ?? null;
        };

        foreach ($rows as $index => $row) {
            $facts = $requirements[$index];
            $labels = $this->labels($resolved[$index], $facts, $text, $locale);
            $row->setAttribute('filter_labels', $this->distinct($labels, [$row->title ?? null, $row->category ?? null]));
        }
    }

    /**
     * @param  list<array{field:string,value:string,label:string}>  $items
     * @param  Closure(string):?string  $text
     * @return list<string|null>
     */
    private function labels(array $items, array $facts, Closure $text, string $locale): array
    {
        $grouped = [];
        foreach ($items as $entry) {
            $grouped[$entry['field']][] = $entry['label'];
        }
        $labels = [];
        foreach (self::FIELDS as $field) {
            array_push($labels, ...($grouped[$field] ?? []));
        }
        if (is_string($facts['schedule_type'] ?? null) && ($schedule = JobScheduleType::tryFrom($facts['schedule_type']))) {
            $labels[] = __('enums.job_schedule_type.'.$schedule->value.'.label');
        }
        foreach (self::FLAGS as $field => $key) {
            if (($facts[$field] ?? false) === true) {
                $labels[] = $text($key);
            }
        }

        if (is_string($facts['salary_type'] ?? null) && isset(self::PAY_MODELS[$facts['salary_type']])) {
            $labels[] = $text(self::PAY_MODELS[$facts['salary_type']]);
        }
        foreach (self::QUANTITIES as $field => $key) {
            $value = $facts[$field] ?? null;
            if (is_numeric($value) && $value > 0 && ($name = $text($key))) {
                $labels[] = $name.' · '.Number::format((float) $value, locale: $locale);
            }
        }
        if (($scope = $this->scope($facts, $locale)) !== null) {
            $labels[] = trim(($text('jobs.external.scope') ?? '').' '.$scope);
        }

        return $labels;
    }

    private function scope(array $facts, string $locale): ?string
    {
        $percent = static fn (mixed $value) => is_numeric($value) && $value > 0 && $value <= 100
            ? Number::percentage((float) $value, maxPrecision: 2, locale: $locale) : null;
        $minimum = $percent($facts['scope_min_percent'] ?? null);
        $maximum = $percent($facts['scope_max_percent'] ?? null);

        return match (true) {
            $minimum === $maximum => $minimum,
            $minimum === null => '≤ '.$maximum,
            $maximum === null => '≥ '.$minimum,
            default => $minimum.'–'.$maximum,
        };
    }

    /** @return list<string> */
    private function distinct(array $labels, array $displayed): array
    {
        $seen = [];
        foreach ($displayed as $label) {
            $seen[mb_strtolower(Str::squish($label ?? ''))] = true;
        }

        $result = [];
        foreach ($labels as $label) {
            $label = trim($label ?? '');
            $key = mb_strtolower(Str::squish($label));
            if ($key !== '' && ! isset($seen[$key])) {
                $result[] = $label;
                $seen[$key] = true;
            }
        }

        return $result;
    }
}
