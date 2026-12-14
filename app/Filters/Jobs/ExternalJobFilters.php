<?php

namespace App\Filters\Jobs;

use App\Filters\JsonFlag;
use App\Models\JobCategories\JobType;
use App\Models\Jobs\PartnerVacancy;
use App\Models\Jobs\UztVacancy;
use Illuminate\Database\Eloquent\Builder;

final class ExternalJobFilters
{
    private const FLAGS = [
        'no_experience', 'experience_required', 'driving_license_required', 'access_to_own_car',
        'internship', 'relocation', 'visa_sponsorship', 'business_travel_required',
    ];

    private const VALUES = ['work_mode', 'schedule_type', 'contract_type', 'experience_level', 'education_level', 'salary_type'];

    private const LISTS = ['skills', 'certifications', 'languages', 'benefits'];

    private const SUPPORTED = [
        'q', 'search', 'location', 'country_code', 'country_id', 'country', 'region_id', 'city_id', 'city', 'radius_km',
        'category_id', 'category_ids', 'category_key', 'subcategory_id', 'subcategory_ids', 'subcategory_code',
        'profession_id', 'profession_ids', 'profession_code', 'specialization_id', 'type', 'employment_type',
        'salary_currency', 'salary_period', 'salary_min', 'salary_max', 'min_openings', 'max_weekly_hours', 'workload_percent',
        'sort', 'page', 'has_salary', 'only_new', 'published_within', ...self::FLAGS, ...self::VALUES, ...self::LISTS,
    ];

    public static function supported(array $filters): bool
    {
        // A feed's employer name provides no proof of ownership or verification of a portal account.
        return ! array_diff(array_keys(array_filter($filters)), self::SUPPORTED);
    }

    /**
     * @template T of PartnerVacancy|UztVacancy
     *
     * @param  Builder<T>  $query
     */
    public static function apply(Builder $query, array $filters): void
    {
        ExternalTaxonomy::apply($query, $filters);
        $type = $filters['employment_type'] ?? $filters['type'] ?? null;
        if ($type !== null) {
            // MariaDB can use incompatible collations for JSON and the catalogue column.
            // Bind the selected public slug, keeping an empty set for an unavailable type.
            $slugs = JobType::query()->visibleForDiscovery()->whereKey($type)->pluck('slug')->all();
            $query->whereIn('facts->employment_type', $slugs);
        }
        foreach (self::VALUES as $name) {
            if (isset($filters[$name])) {
                $query->where('facts->'.$name, $filters[$name]);
            }
        }
        foreach (self::FLAGS as $name) {
            if (! empty($filters[$name])) {
                JsonFlag::enabled($query, 'facts->'.$name);
            }
        }
        if (isset($filters['specialization_id'])) {
            $query->where('facts->specialization_id', (int) $filters['specialization_id']);
        }
        foreach (self::LISTS as $field) {
            foreach ($filters[$field] ?? [] as $id) {
                $value = in_array($field, ['skills', 'certifications'], true) ? (int) $id : (string) $id;
                $query->whereJsonContains('facts->'.$field, $value);
            }
        }
        if (isset($filters['min_openings'])) {
            $query->where('facts->openings', '>=', (int) $filters['min_openings']);
        }
        if (isset($filters['max_weekly_hours'])) {
            $query->where('facts->weekly_hours', '<=', (int) $filters['max_weekly_hours']);
        }
        if (isset($filters['workload_percent'])) {
            $load = (int) $filters['workload_percent'];
            $query->where('facts->scope_min_percent', '<=', $load)->where('facts->scope_max_percent', '>=', $load);
        }
    }
}
