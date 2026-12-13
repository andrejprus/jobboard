<?php

namespace App\Queries\Jobs;

use App\Enums\Jobs\JobSearchSort;
use App\Enums\Jobs\SalaryPeriod;
use App\Filters\BooleanSearch;
use App\Filters\Jobs\ExternalTaxonomy;
use App\Filters\Jobs\JobSearchFilters;
use App\Models\Geography\Country;
use App\Models\Jobs\UztVacancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

final class UztSearch
{
    /** Unsupported requirements cannot be inferred from open data. */
    private const SUPPORTED = ['q', 'search', 'location', 'country_code', 'country_id', 'region_id', 'city_id', 'category_id', 'category_ids', 'category_key',
        'subcategory_id', 'subcategory_ids', 'subcategory_code', 'profession_id', 'profession_ids', 'profession_code',
        'salary_currency', 'salary_period', 'salary_min', 'salary_max', 'sort', 'page', 'has_salary', 'only_new', 'published_within'];

    public function __construct(private readonly UztGeography $geography) {}

    /** @param array<string,mixed> $filters
     * @return LengthAwarePaginator<int,UztVacancy>|null */
    public function page(array $filters, int $page, int $size = 10): ?LengthAwarePaginator
    {
        $query = $this->query($filters);
        if (! $query) {
            return null;
        }
        $sort = JobSearchSort::tryFrom($filters['sort'] ?? '') ?? JobSearchSort::Relevance;
        if ($sort->sortsSalary()) {
            $query->orderBy('pay', $sort === JobSearchSort::SalaryAsc ? 'asc' : 'desc');
        }

        return $query->orderBy('published_on', $sort === JobSearchSort::Oldest ? 'asc' : 'desc')
            ->orderByDesc('id')->paginate($size, page: $page);
    }

    /** @return Builder<UztVacancy>|null */
    public function query(array $filters): ?Builder
    {
        if (array_diff(array_keys(array_filter($filters)), self::SUPPORTED) ||
            strtoupper($filters['country_code'] ?? 'LT') !== 'LT' ||
            (isset($filters['country_id']) && ! Country::query()->whereKey($filters['country_id'])->where('code', 'LT')->where('is_active', true)->exists())) {
            return null;
        }
        $query = UztVacancy::query()->available();
        if (isset($filters['country_code']) || isset($filters['region_id']) || isset($filters['city_id'])) {
            $this->geography->constrain($query, isset($filters['region_id']) ? (int) $filters['region_id'] : null,
                isset($filters['city_id']) ? (int) $filters['city_id'] : null);
        }
        ExternalTaxonomy::apply($query, $filters);
        $text = trim($filters['q'] ?? $filters['search'] ?? '');
        if ($text !== '') {
            BooleanSearch::apply($query, $text, static function (Builder $q, string $term) {
                if (preg_match('/^C\s*\+?\s*E$/iD', $term)) {
                    $q->whereLike('lpk', '8332%');

                    return;
                }
                BooleanSearch::whereContainsAny($q, ['title', 'employer', 'municipality', 'summary', 'lpk', 'number'], [$term]);
                ExternalTaxonomy::orWhereProfessionContains($q, $term);
            });
        }
        if (! empty($filters['location'])) {
            BooleanSearch::whereContains($query, 'municipality', $filters['location']);
        }
        $sort = JobSearchSort::tryFrom($filters['sort'] ?? '') ?? JobSearchSort::Relevance;
        if ($sort->sortsSalary() || ! empty($filters['has_salary']) || isset($filters['salary_currency'])
            || isset($filters['salary_period']) || isset($filters['salary_min']) || isset($filters['salary_max'])) {
            $query->whereNotNull('pay');
            // Only prelim_darbo_uzmokestis has a documented time unit (monthly gross).
            $period = $filters['salary_period'] ?? JobSearchFilters::AS_REPORTED;
            if ($period === SalaryPeriod::Monthly->value) {
                $query->where('pay_basis', 'prelim');
            } elseif ($period !== JobSearchFilters::AS_REPORTED) {
                return null;
            }
            if (isset($filters['salary_currency'])) {
                $query->where('currency', $filters['salary_currency']);
            }
            if (isset($filters['salary_min'])) {
                $query->where('pay', '>=', $filters['salary_min']);
            }
            if (isset($filters['salary_max'])) {
                $query->where('pay', '<=', $filters['salary_max']);
            }
        }
        if (! empty($filters['only_new']) || ! empty($filters['published_within'])) {
            $days = min((int) ($filters['published_within'] ?? 30), ! empty($filters['only_new']) ? 7 : 30);
            $query->where('published_on', '>=', now(UztVacancy::ZONE)->subDays($days)->toDateString());
        }

        return $query;
    }
}
