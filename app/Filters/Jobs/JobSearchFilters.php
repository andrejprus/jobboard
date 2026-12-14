<?php

namespace App\Filters\Jobs;

use App\Enums\JobCategories\ReferenceKind;
use App\Enums\Jobs\JobDateFilter;
use App\Enums\Jobs\JobSearchSort;
use App\Enums\Jobs\JobWorkMode;
use App\Enums\Jobs\SalaryPeriod;
use App\Filters\BooleanSearch;
use App\Filters\Geography\LocationFilters;
use App\Filters\JsonFlag;
use App\Models\Geography\City;
use App\Models\Geography\Country;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\JobFormDetails;
use App\Models\Jobs\JobListing;
use App\Rules\Jobs\JobTaxonomyFilters;
use App\Support\MinorUnits;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @phpstan-type SearchLocation array{city: ?City, country: ?Country}
 * @phpstan-type RadiusResults array{job_ids: list<int>, city_ids: list<int|string>}
 */
final class JobSearchFilters
{
    /** Search by the stated amount, without time conversion or inferring the unit. */
    public const AS_REPORTED = 'reported';

    /**
     * The picker includes the parents of selected branches. Only the remaining
     * roots are selected in full. Keep this as a subquery, including in saved searches.
     *
     * @param  list<int>  $categories
     * @param  list<int>  $branches
     * @return Builder<Category>
     */
    public static function wholeCategories(array $categories, array $branches): Builder
    {
        return Category::query()->whereKey($categories)
            ->whereDoesntHave('referenceEntry.children', static fn (Builder $children) => $children->whereKey($branches))
            ->select('id');
    }

    /**
     * @param  Builder<JobListing>  $query
     * @param  array<int, list<string>>|null  $professions
     * @param  RadiusResults|null  $radiusResults
     * @return Builder<JobListing>
     */
    public static function apply(Builder $query, array $filters, array $location, ?array $professions = null, ?array $radiusResults = null): Builder
    {
        $query->filter([
            'search' => $filters['q'] ?? $filters['search'] ?? null,
            'type' => $filters['employment_type'] ?? $filters['type'] ?? null,
        ], publicIndex: true);

        $categories = JobTaxonomyFilters::ids($filters, 'category_id');
        if ($categories) {
            $query->inJobCategories($categories);
        }

        foreach (['country', 'city', 'company_id'] as $field) {
            if (isset($filters[$field])) {
                $query->where($query->getModel()->qualifyColumn($field), $filters[$field]);
            }
        }
        if (isset($filters['location'])) {
            BooleanSearch::whereContains($query, $query->getModel()->qualifyColumn('location'), $filters['location']);
        }

        if (isset($filters['radius_km'])) {
            $radiusResults ??= self::radiusMatches([['location' => $location, 'radius' => (int) $filters['radius_km']]])[0];
            self::withinRadius($query, $location, $radiusResults);
        } else {
            LocationFilters::jobsAt($query, $location);
        }
        $roles = JobTaxonomyFilters::ids($filters, 'profession_id');
        $branches = JobTaxonomyFilters::ids($filters, 'subcategory_id');
        if ($roles) {
            $professions ??= self::professionTitles(ReferenceEntry::query()->whereKey($roles));
            self::matchProfessionTitles($query, array_intersect_key($professions, array_flip($roles)));
        }
        if ($branches) {
            $query->where(static function (Builder $matches) use ($branches, $roles, $categories): void {
                $matches->whereHas('jobFormDetails', static fn (Builder $form) => $form->whereIn('subcategory_id', $branches));
                if (count($categories) > 1) {
                    $matches->orWhere(static fn (Builder $jobs) => $jobs->inJobCategories(self::wholeCategories($categories, $branches)));
                }
                if (count($roles) === 1 && count($categories) === 1 && count($branches) === 1) {
                    // Older advertisements may only have a free title and their original category.
                    $matches->orWhere(static fn (Builder $legacy) => $legacy
                        ->where($legacy->getModel()->qualifyColumn('category_id'), $categories[0])
                        ->whereDoesntHave('jobFormDetails', static fn (Builder $form) => $form
                            ->whereNotNull('profession_id')->orWhereNotNull('subcategory_id')));
                }
            });
        }
        if (isset($filters['specialization_id'])) {
            $query->whereHas('jobFormDetails', static fn (Builder $details) => $details
                ->where('specialization_id', (int) $filters['specialization_id'])
                ->whereHas('specialization', static fn (Builder $roles) => $roles->where('active', true)
                    ->withoutInactiveAncestors()->specializesColumn($details->getModel()->qualifyColumn('profession_id'))));
        }

        $publicationWindow = $filters['published_within'] ?? null;
        $publishedWithin = is_numeric($publicationWindow) ? JobDateFilter::tryFrom((int) $publicationWindow) : null;
        if ($publishedWithin !== null || ($filters['only_new'] ?? false)) {
            $days = min(
                $publishedWithin->value ?? JobDateFilter::Month->value,
                ($filters['only_new'] ?? false) ? JobListing::NEW_DAYS : JobDateFilter::Month->value,
            );
            $query->publishedSince(now()->subDays($days));
        }

        if ($filters['verified_company'] ?? false) {
            $query->whereHas('company', fn (Builder $company) => $company->whereNotNull('verified_at'));
        }
        if ($filters['internship'] ?? false) {
            $query->whereHas('jobType', fn (Builder $type) => $type
                ->where(function (Builder $codes): void {
                    $codes->whereIn('slug', ['internship', 'intern'])
                        ->orWhereHas('referenceEntry', fn (Builder $entry) => $entry->where('active', true)
                            ->whereIn('code', ['internship', 'intern']));
                }));
        }
        if (! empty($filters['skills'])) {
            $query->whereHas('skills', fn (Builder $skills) => $skills->whereKey($filters['skills']), '=', count($filters['skills']));
        }

        if (isset($filters['min_openings'])) {
            $query->whereHas('recruitmentDetail', static fn (Builder $row) => $row->where('openings', '>=', (int) $filters['min_openings']));
        }
        if (isset($filters['max_weekly_hours'])) {
            $query->whereHas('jobFormDetails', static fn (Builder $row) => $row
                ->whereNotNull('data->conditions->weekly_hours')->where('data->conditions->weekly_hours', '>', 0)
                ->where('data->conditions->weekly_hours', '<=', (int) $filters['max_weekly_hours']));
        }
        if (! empty($filters['experience_required'])) {
            $query->whereHas('jobFormDetails', static fn (Builder $row) => $row->where('data->experience_min', '>', 0));
        }
        if (! empty($filters['driving_license_required'])) {
            $query->whereHas('jobFormDetails.requiredCertifications', static fn (Builder $rows) => $rows
                ->withoutInactiveAncestors()->whereLike('code', 'driving-licence-%'));
        }
        // The native form does not establish a percentage, access to a private car or the pay structure.
        if (isset($filters['workload_percent']) || isset($filters['salary_type']) || ! empty($filters['access_to_own_car'])) {
            $query->whereKey([]);
        }

        $workMode = $filters['work_mode'] ?? null;
        $details = array_filter([
            'work_format' => is_string($workMode) ? (JobWorkMode::tryFrom($workMode)?->referenceCode() ?? $workMode) : null,
            'conditions->schedule_type' => $filters['schedule_type'] ?? null,
            'conditions->contract_type' => $filters['contract_type'] ?? null,
            'conditions->business_travel_required' => ($filters['business_travel_required'] ?? false) ? true : null,
            'career_level' => $filters['experience_level'] ?? null,
            'education_level' => $filters['education_level'] ?? null,
            'experience_min' => ($filters['no_experience'] ?? false) ? 0 : null,
            'location->relocation' => ($filters['relocation'] ?? false) ? true : null,
            'location->visa_sponsorship' => ($filters['visa_sponsorship'] ?? false) ? true : null,
        ], fn ($value) => $value !== null);
        $salary = self::sort($filters)->sortsSalary() || ($filters['has_salary'] ?? false)
            || isset($filters['salary_currency']) || isset($filters['salary_period']);

        $certifications = $filters['certifications'] ?? [];
        if ($details !== [] || $salary || $certifications || ! empty($filters['languages']) || ! empty($filters['benefits'])) {
            $query->whereHas('jobFormDetails', function (Builder $form) use ($details, $salary, $filters, $certifications): void {
                foreach ($details as $path => $value) {
                    $column = 'data->'.$path;
                    if (is_bool($value)) {
                        JsonFlag::enabled($form, $column, $value);
                    } elseif (is_int($value)) {
                        $form->whereIn($column, [(int) $value, (string) (int) $value]);
                    } else {
                        $form->where($column, $value);
                    }
                }
                if ($certifications) {
                    $form->whereHas('visibleCertifications', static fn (Builder $entries) => $entries
                        ->whereKey($certifications)->withoutInactiveAncestors(), '=', count($certifications));
                }
                foreach ($filters['languages'] ?? [] as $language) {
                    if ($form->getModel()->getConnection()->getDriverName() === 'sqlite') {
                        // SQLite extracts a compact array but cannot compare just one key of an object with whereJsonContains.
                        BooleanSearch::whereContains($form, 'data->languages', '"language":'.json_encode($language, JSON_THROW_ON_ERROR));
                    } else {
                        $form->whereJsonContains('data->languages', [['language' => $language]]);
                    }
                }
                foreach ($filters['benefits'] ?? [] as $benefit) {
                    $form->whereJsonContains('data->benefit_codes', $benefit);
                }
                if ($salary) {
                    self::salary($form, $filters);
                }
            });
        }

        return $query;
    }

    /**
     * @param  Builder<JobListing>  $query
     * @return Builder<JobListing>
     */
    public static function order(Builder $query, array $filters): Builder
    {
        $sort = self::sort($filters);
        $term = trim($filters['q'] ?? $filters['search'] ?? '');
        if ($sort === JobSearchSort::Relevance && $term !== '') {
            $query->withExists([
                'ownListing as exact_title_match' => fn (Builder $listing) => $listing->where('title_sort_key', strtolower($term)),
                'ownListing as partial_title_match' => fn (Builder $listing) => BooleanSearch::whereContains(
                    $listing, $listing->getModel()->qualifyColumn('title'), $term,
                ),
            ])->orderByDesc('exact_title_match')->orderByDesc('partial_title_match');
        }
        if ($sort->sortsSalary()) {
            $descending = $sort === JobSearchSort::SalaryDesc;
            [$preferred, $alternative] = $descending
                ? ['salary_max_minor', 'salary_min_minor']
                : ['salary_min_minor', 'salary_max_minor'];
            $details = JobFormDetails::query()->whereColumn('job_id', $query->getModel()->getQualifiedKeyName());
            $amount = (clone $details)->select($preferred)->whereNotNull($preferred)
                ->unionAll($details->select($alternative)->whereNull($preferred));
            $query->orderBy($amount, $descending ? 'desc' : 'asc');
        }

        return $query->orderByPublication($sort === JobSearchSort::Oldest ? 'asc' : 'desc')->orderByDesc($query->getModel()->qualifyColumn('id'));
    }

    private static function sort(array $filters): JobSearchSort
    {
        $sort = $filters['sort'] ?? null;

        return (is_string($sort) ? JobSearchSort::tryFrom($sort) : null) ?? JobSearchSort::Relevance;
    }

    private static function salary(Builder $query, array $filters): void
    {
        $currency = $filters['salary_currency'] ?? null;
        $period = $filters['salary_period'] ?? null;
        $period = is_string($period) && $period !== self::AS_REPORTED ? (SalaryPeriod::tryFrom($period) ?? $period) : null;
        JsonFlag::enabled($query, 'data->salary->visible');
        $query->where(fn (Builder $available) => $available->whereNotNull('salary_min_minor')->orWhereNotNull('salary_max_minor'))
            ->when($currency !== null, fn (Builder $salary) => $salary->where('data->salary->currency', $currency))
            ->when($period !== null, fn (Builder $salary) => $salary->where('data->salary->period', $period));

        $minimum = MinorUnits::of($filters['salary_min'] ?? null, $currency);
        $maximum = MinorUnits::of($filters['salary_max'] ?? null, $currency);
        if ($minimum !== null) {
            $query->where(fn (Builder $salary) => $salary->where('salary_max_minor', '>=', $minimum)
                ->orWhere(fn (Builder $oneSided) => $oneSided->whereNull('salary_max_minor')->where('salary_min_minor', '>=', $minimum)));
        }
        if ($maximum !== null) {
            $query->where(fn (Builder $salary) => $salary->where('salary_min_minor', '<=', $maximum)
                ->orWhere(fn (Builder $oneSided) => $oneSided->whereNull('salary_min_minor')->where('salary_max_minor', '<=', $maximum)));
        }
    }

    /**
     * @param  Builder<ReferenceEntry>  $entries
     * @return array<int, list<string>>
     */
    public static function professionTitles(Builder $entries): array
    {
        return $entries->where('kind', ReferenceKind::Professions)->where('active', true)->withoutInactiveAncestors()->withoutEagerLoads()
            ->select(['id', 'name', 'labels'])
            ->with(['children' => fn (HasMany $positions) => $positions->where('kind', ReferenceKind::Positions)
                ->where('active', true)->select(['id', 'parent_id', 'name', 'labels'])])
            ->get()->mapWithKeys(static function (ReferenceEntry $profession): array {
                $terms = [];
                foreach ([$profession, ...$profession->children] as $entry) {
                    $labels = json_decode((string) $entry->labels, true);
                    foreach ([$entry->name, ...array_values(is_array($labels) ? $labels : [])] as $title) {
                        if (is_string($title) && $title !== '') {
                            $terms[] = strtolower($title);
                        }
                    }
                }

                return [(int) $profession->getKey() => array_values(array_unique($terms))];
            })->all();
    }

    /**
     * @param  Builder<JobListing>  $jobs
     * @param  array<int, list<string>>  $professions
     */
    public static function matchProfessionTitles(Builder $jobs, array $professions, ?string $professionColumn = null): void
    {
        if ($professions === []) {
            $jobs->whereKey([]);

            return;
        }

        $title = $jobs->getModel()->qualifyColumn('title');
        $historical = array_filter($professions);
        $jobs->where(static function (Builder $matches) use ($professions, $historical, $professionColumn, $title): void {
            $matches->whereHas('jobFormDetails', static fn (Builder $form) => $form
                ->whereIn('profession_id', array_keys($professions))
                ->when($professionColumn !== null, fn (Builder $correlated) => $correlated->whereColumn('profession_id', $professionColumn)));
            if ($historical !== []) {
                $matches->orWhere(static fn (Builder $legacy) => $legacy
                    ->whereDoesntHave('jobFormDetails', static fn (Builder $form) => $form->whereNotNull('profession_id'))
                    ->where(static fn (Builder $titles) => self::matchLegacyProfessionTitles($titles, $historical, $professionColumn, $title)));
            }
        });
    }

    private static function matchLegacyProfessionTitles(Builder $matches, array $professions, ?string $professionColumn, string $title): void
    {
        foreach (array_chunk($professions, 32, true) as $group) {
            $matches->orWhere(static function (Builder $branches) use ($group, $professionColumn, $title): void {
                foreach ($group as $id => $terms) {
                    $branches->orWhere(static function (Builder $branch) use ($professionColumn, $id, $terms, $title): void {
                        if ($professionColumn !== null) {
                            $branch->where($professionColumn, $id);
                        }
                        $branch->where(static function (Builder $labels) use ($terms, $title): void {
                            foreach (array_chunk($terms, 32) as $batch) {
                                $labels->orWhere(static function (Builder $phrases) use ($batch, $title): void {
                                    foreach ($batch as $term) {
                                        BooleanSearch::whereContains($phrases, $title, $term, 'or');
                                    }
                                });
                            }
                        });
                    });
                }
            });
        }
    }

    /**
     * @param  Builder<JobListing>  $query
     * @param  SearchLocation  $location
     * @param  RadiusResults  $results
     */
    private static function withinRadius(Builder $query, array $location, array $results): void
    {
        if ($results['job_ids'] === [] && $results['city_ids'] === []) {
            $query->whereKey([]);

            return;
        }

        $query->whereHas('jobFormDetails', fn (Builder $form) => $form
            ->where('data->location->country', $location['country']?->code)
            ->where(fn (Builder $matches) => $matches->whereKey($results['job_ids'])
                ->orWhere(fn (Builder $fallback) => $fallback
                    ->whereIn('data->location->city_id', $results['city_ids'])
                    ->where(fn (Builder $missing) => $missing->whereNull('data->location->latitude')
                        ->orWhereNull('data->location->longitude')))));
    }

    /**
     * @param  array<int, array{location: SearchLocation, radius: int}>  $ranges
     * @return array<int, RadiusResults>
     */
    public static function radiusMatches(array $ranges): array
    {
        $results = array_fill_keys(array_keys($ranges), ['job_ids' => [], 'city_ids' => []]);
        $centers = [];
        $byCountry = [];
        foreach ($ranges as $key => ['location' => $location, 'radius' => $radius]) {
            $city = $location['city'];
            $country = $location['country']?->code;
            $center = self::coordinates($city?->latitude, $city?->longitude);
            if ($center !== null && $country !== null && $radius >= 0) {
                $centers[$key] = [$center, $radius];
                $byCountry[$country][] = $key;
            }
        }
        if ($centers === []) {
            return $results;
        }

        $forms = JobFormDetails::query()->whereHas('job', fn (Builder $job) => $job->available())
            ->whereIn('data->location->country', array_keys($byCountry));
        $coordinates = (clone $forms)->whereNotNull('data->location->latitude')->whereNotNull('data->location->longitude')->select([
            'job_id', 'data->location->country as location_country',
            'data->location->latitude as location_latitude', 'data->location->longitude as location_longitude',
        ]);
        foreach ($coordinates->cursor() as $form) {
            $point = self::coordinates($form->getAttribute('location_latitude'), $form->getAttribute('location_longitude'));
            if ($point === null) {
                continue;
            }
            foreach ($byCountry[$form->getAttribute('location_country')] as $key) {
                [$center, $radius] = $centers[$key];
                if (self::withinDistance($center, $point, $radius)) {
                    $results[$key]['job_ids'][] = (int) $form->getKey();
                }
            }
        }

        $fallbackCities = City::query()->where('is_active', true)
            ->whereIn('id', $forms->where(fn (Builder $missing) => $missing->whereNull('data->location->latitude')
                ->orWhereNull('data->location->longitude'))->select('data->location->city_id'))
            ->whereNotNull('latitude')->whereNotNull('longitude')->select(['id', 'latitude', 'longitude']);
        foreach ($fallbackCities->cursor() as $city) {
            $point = self::coordinates($city->latitude, $city->longitude);
            if ($point === null) {
                continue;
            }
            foreach ($centers as $key => [$center, $radius]) {
                if (self::withinDistance($center, $point, $radius)) {
                    $results[$key]['city_ids'][] = (int) $city->getKey();
                    $results[$key]['city_ids'][] = (string) $city->getKey();
                }
            }
        }

        return $results;
    }

    /**
     * @template T of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<T>  $candidateIds
     * @return list<int>
     */
    public static function nearbyCities(City $origin, Builder $candidateIds, int $radius): array
    {
        $center = self::coordinates($origin->latitude, $origin->longitude);
        if ($center === null) {
            return [];
        }

        $cities = City::query()->where('country_id', $origin->country_id)->where('is_active', true)
            ->whereIn('id', $candidateIds)->whereNotNull('latitude')->whereNotNull('longitude')
            ->select(['id', 'latitude', 'longitude']);
        $ids = [];
        foreach ($cities->cursor() as $city) {
            $point = self::coordinates($city->latitude, $city->longitude);
            if ($point !== null && self::withinDistance($center, $point, $radius)) {
                $ids[] = (int) $city->getKey();
            }
        }

        return $ids;
    }

    /** @return array{float, float}|null */
    private static function coordinates(mixed $latitude, mixed $longitude): ?array
    {
        if (! is_numeric($latitude) || ! is_numeric($longitude) || abs((float) $latitude) > 90 || abs((float) $longitude) > 180) {
            return null;
        }

        return [(float) $latitude, (float) $longitude];
    }

    /**
     * @param  array{float, float}  $center
     * @param  array{float, float}  $point
     */
    private static function withinDistance(array $center, array $point, int $radius): bool
    {
        $latitude = deg2rad($point[0] - $center[0]);
        $longitude = deg2rad($point[1] - $center[1]);
        $arc = sin($latitude / 2) ** 2 + cos(deg2rad($center[0])) * cos(deg2rad($point[0])) * sin($longitude / 2) ** 2;

        return 12_742.0176 * asin(sqrt(min(1.0, max(0.0, $arc)))) <= $radius;
    }
}
