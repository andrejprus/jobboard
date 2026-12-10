<?php

namespace App\Filters\Jobs;

use App\Enums\Jobs\JobDateFilter;
use App\Enums\Jobs\JobSearchSort;
use App\Enums\Jobs\JobWorkMode;
use App\Enums\Jobs\SalaryPeriod;
use App\Filters\BooleanSearch;
use App\Filters\Geography\LocationFilters;
use App\Models\Jobs\JobListing;
use App\Support\MinorUnits;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Subquery;
use Illuminate\Support\Facades\DB;

final class JobSearchFilters
{
    private const PUBLISHED = 'COALESCE(job_listings.published_at, job_listings.created_at)';

    public static function apply(Builder $query, array $filters, array $location): Builder
    {
        $query->filter([
            'search' => $filters['q'] ?? $filters['search'] ?? null,
            'category_id' => $filters['category_id'] ?? null,
            'type' => $filters['employment_type'] ?? $filters['type'] ?? null,
        ], publicIndex: true);

        foreach (['country', 'city', 'company_id'] as $field) {
            if (isset($filters[$field])) {
                $query->where('job_listings.'.$field, $filters[$field]);
            }
        }
        if (isset($filters['location'])) {
            BooleanSearch::whereContains($query, 'job_listings.location', $filters['location']);
        }

        if (isset($filters['radius_km'])) {
            self::withinRadius($query, $location, (int) $filters['radius_km']);
        } else {
            LocationFilters::jobsAt($query, $location);
        }
        if (isset($filters['profession_id'])) {
            self::profession($query, (int) $filters['profession_id']);
        }

        $publicationWindow = $filters['published_within'] ?? null;
        $publishedWithin = is_numeric($publicationWindow) ? JobDateFilter::tryFrom((int) $publicationWindow) : null;
        if ($publishedWithin !== null || ($filters['only_new'] ?? false)) {
            $days = min(
                $publishedWithin->value ?? JobDateFilter::Month->value,
                ($filters['only_new'] ?? false) ? JobListing::NEW_DAYS : JobDateFilter::Month->value,
            );
            $query->whereRaw(self::PUBLISHED.' >= ?', [now()->subDays($days)]);
        }

        if ($filters['verified_company'] ?? false) {
            $query->whereHas('company', fn (Builder $company) => $company->whereNotNull('verified_at'));
        }
        if ($filters['internship'] ?? false) {
            $query->whereHas('jobType', fn (Builder $type) => $type
                ->where(function (Builder $codes): void {
                    $codes->whereIn('job_types.slug', ['internship', 'intern'])
                        ->orWhereExists(fn (Subquery $registry) => $registry->selectRaw('1')->from('reference_entries')
                            ->whereColumn('native_id', 'job_types.id')->where('kind', 'employment_types')
                            ->where('active', true)->whereIn('code', ['internship', 'intern']));
                }));
        }
        if (! empty($filters['skills'])) {
            $query->whereHas('skills', fn (Builder $skills) => $skills->whereKey($filters['skills']), '=', count($filters['skills']));
        }

        $workMode = $filters['work_mode'] ?? null;
        $details = array_filter([
            'subcategory_id' => isset($filters['subcategory_id']) ? (int) $filters['subcategory_id'] : null,
            'work_format' => is_string($workMode) ? (JobWorkMode::tryFrom($workMode)?->referenceCode() ?? $workMode) : null,
            'career_level' => $filters['experience_level'] ?? null,
            'education_level' => $filters['education_level'] ?? null,
            'experience_min' => ($filters['no_experience'] ?? false) ? 0 : null,
            'location->relocation' => ($filters['relocation'] ?? false) ? true : null,
            'location->visa_sponsorship' => ($filters['visa_sponsorship'] ?? false) ? true : null,
        ], fn ($value) => $value !== null);
        $salary = self::sort($filters)->sortsSalary() || ($filters['has_salary'] ?? false)
            || isset($filters['salary_currency']) || isset($filters['salary_period']);

        if ($details !== [] || $salary || ! empty($filters['languages']) || ! empty($filters['benefits'])) {
            $query->whereHas('jobFormDetails', function (Builder $form) use ($details, $salary, $filters): void {
                foreach ($details as $path => $value) {
                    $column = 'data->'.$path;
                    if (is_int($value) || is_bool($value)) {
                        $form->whereIn($column, [(int) $value, (string) (int) $value]);
                    } else {
                        $form->where($column, $value);
                    }
                }
                foreach ($filters['languages'] ?? [] as $language) {
                    $form->whereRaw("EXISTS (SELECT 1 FROM json_each(data, '$.languages') WHERE json_extract(value, '$.language') = ?)", [$language]);
                }
                foreach ($filters['benefits'] ?? [] as $benefit) {
                    $form->whereRaw("EXISTS (SELECT 1 FROM json_each(data, '$.benefit_codes') WHERE value = ?)", [$benefit]);
                }
                if ($salary) {
                    self::salary($form, $filters);
                }
            });
        }

        return $query;
    }

    public static function order(Builder $query, array $filters): Builder
    {
        $sort = self::sort($filters);
        $term = trim($filters['q'] ?? $filters['search'] ?? '');
        if ($sort === JobSearchSort::Relevance && $term !== '') {
            $query->orderByRaw("CASE WHEN LOWER(job_listings.title) = LOWER(?) THEN 0
                WHEN job_listings.title LIKE ? ESCAPE '\\' THEN 1 ELSE 2 END",
                [$term, '%'.addcslashes($term, '%_\\').'%']);
        }
        if ($sort->sortsSalary()) {
            $descending = $sort === JobSearchSort::SalaryDesc;
            $amount = $descending ? 'COALESCE(salary_max_minor, salary_min_minor)' : 'COALESCE(salary_min_minor, salary_max_minor)';
            $query->orderBy(DB::table('job_form_details')->selectRaw($amount)->whereColumn('job_id', 'job_listings.id'), $descending ? 'desc' : 'asc');
        }

        return $query->orderByRaw(self::PUBLISHED.($sort === JobSearchSort::Oldest ? ' ASC' : ' DESC'))->orderByDesc('job_listings.id');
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
        $period = is_string($period) ? (SalaryPeriod::tryFrom($period) ?? $period) : null;
        $query->whereIn('data->salary->visible', [1, '1'])
            ->where(fn (Builder $available) => $available->whereNotNull('salary_min_minor')->orWhereNotNull('salary_max_minor'))
            ->when($currency !== null, fn (Builder $salary) => $salary->where('data->salary->currency', $currency))
            ->when($period !== null, fn (Builder $salary) => $salary->where('data->salary->period', $period));

        $minimum = MinorUnits::of($filters['salary_min'] ?? null, $currency);
        $maximum = MinorUnits::of($filters['salary_max'] ?? null, $currency);
        if ($minimum !== null) {
            $query->whereRaw('COALESCE(salary_max_minor, salary_min_minor) >= ?', [$minimum]);
        }
        if ($maximum !== null) {
            $query->whereRaw('COALESCE(salary_min_minor, salary_max_minor) <= ?', [$maximum]);
        }
    }

    private static function profession(Builder $query, int $id): void
    {
        $query->whereExists(fn (Subquery $entries) => $entries->selectRaw('1')->from('reference_entries as profession')
            ->where('profession.id', $id)->where('profession.kind', 'professions')->where('profession.active', true)
            ->whereExists(fn (Subquery $titles) => self::professionTitles($titles, 'profession.id')));
    }

    public static function professionTitles(Subquery $titles, string $professionColumn): Subquery
    {
        return $titles->selectRaw('1')->from('reference_entries as title')
            ->where(fn (Subquery $scope) => $scope->whereColumn('title.id', $professionColumn)
                ->orWhere(fn (Subquery $positions) => $positions->whereColumn('title.parent_id', $professionColumn)->where('title.kind', 'positions')))
            ->where('title.active', true)
            ->where(fn (Subquery $matches) => $matches
                ->whereRaw("title.name <> '' AND instr(LOWER(job_listings.title), LOWER(title.name)) > 0")
                ->orWhereRaw("EXISTS (SELECT 1 FROM json_each(title.labels)
                    WHERE value <> '' AND instr(LOWER(job_listings.title), LOWER(value)) > 0)"));
    }

    private static function withinRadius(Builder $query, array $location, int $radius): void
    {
        $center = $location['city'];
        if ($center?->latitude === null || $center?->longitude === null) {
            $query->whereRaw('1 = 0');

            return;
        }

        $latitude = "json_extract(job_form_details.data, '$.location.latitude')";
        $longitude = "json_extract(job_form_details.data, '$.location.longitude')";
        $lat = "CASE WHEN {$latitude} IS NOT NULL AND {$longitude} IS NOT NULL THEN {$latitude} ELSE city.latitude END";
        $lon = "CASE WHEN {$latitude} IS NOT NULL AND {$longitude} IS NOT NULL THEN {$longitude} ELSE city.longitude END";
        $distance = "12742.0176 * asin(sqrt(MIN(1.0, MAX(0.0, pow(sin(radians(({$lat} - ?) / 2.0)), 2)
            + cos(radians(?)) * cos(radians({$lat})) * pow(sin(radians(({$lon} - ?) / 2.0)), 2)))))";

        $query->whereHas('jobFormDetails', fn (Builder $form) => $form
            ->leftJoin('cities as city', fn ($join) => $join
                ->on('city.id', '=', DB::raw("json_extract(job_form_details.data, '$.location.city_id')"))
                ->where('city.is_active', true))
            ->where('job_form_details.data->location->country', $location['country']?->code)
            ->whereRaw("{$distance} <= ?", [$center->latitude, $center->latitude, $center->longitude, $radius]));
    }
}
