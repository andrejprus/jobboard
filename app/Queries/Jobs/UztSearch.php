<?php

namespace App\Queries\Jobs;

use App\Enums\Jobs\JobSearchSort;
use App\Enums\Jobs\SalaryPeriod;
use App\Filters\BooleanSearch;
use App\Filters\Jobs\ExternalJobFilters;
use App\Filters\Jobs\ExternalTaxonomy;
use App\Filters\Jobs\JobSearchFilters;
use App\Models\Geography\City;
use App\Models\Geography\Country;
use App\Models\Jobs\UztVacancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

final class UztSearch
{
    public function __construct(private readonly UztGeography $geography, private readonly ExternalVacancyLabels $labels) {}

    /** @param array<string,mixed> $filters
     * @return LengthAwarePaginator<int,UztVacancy>|null */
    public function page(
        array $filters,
        int $page,
        int $size = 10,
        ?ExternalVacancyConditions $conditions = null,
    ): ?LengthAwarePaginator {
        $query = $this->query($filters, $conditions);
        if (! $query) {
            return null;
        }
        $sort = JobSearchSort::tryFrom($filters['sort'] ?? '') ?? JobSearchSort::Relevance;
        if ($sort->sortsSalary()) {
            $query->orderBy('pay', $sort === JobSearchSort::SalaryAsc ? 'asc' : 'desc');
        }

        $result = $query->orderBy('published_on', $sort === JobSearchSort::Oldest ? 'asc' : 'desc')
            ->orderByDesc('id')->paginate($size, page: $page);
        $this->labels->apply($result->getCollection());

        return $result;
    }

    /** @return Builder<UztVacancy>|null */
    public function query(array $filters, ?ExternalVacancyConditions $conditions = null): ?Builder
    {
        if (! ExternalJobFilters::supported($filters) ||
            strtoupper($filters['country_code'] ?? 'LT') !== 'LT' ||
            (isset($filters['country_id']) && ! Country::query()->whereKey($filters['country_id'])->where('code', 'LT')->where('is_active', true)->exists())) {
            return null;
        }
        $query = UztVacancy::query()->available();
        if (isset($filters['country']) && ! Country::query()->where('code', 'LT')->where('is_active', true)
            ->where(static fn (Builder $names) => $names->where('code', strtoupper($filters['country']))
                ->orWhere('name', $filters['country'])->orWhere('native_name', $filters['country']))->exists()) {
            return null;
        }
        $regionId = isset($filters['region_id']) ? (int) $filters['region_id'] : null;
        $cityId = isset($filters['city_id']) ? (int) $filters['city_id'] : null;
        if (isset($filters['city']) || isset($filters['radius_km'])) {
            $cities = City::query()->where('is_active', true)->whereRelation('country', 'code', 'LT');
            if (isset($filters['city'])) {
                $cities->where(static fn (Builder $names) => $names->where('name', $filters['city'])->orWhere('native_name', $filters['city']));
            }
            if (isset($filters['radius_km'])) {
                $origin = City::query()->where('is_active', true)->find((int) $cityId);
                $ids = $origin ? JobSearchFilters::nearbyCities($origin, $cities->select('id'), (int) $filters['radius_km']) : [];
                $this->geography->withinCities($query, $ids);
            } else {
                $this->geography->withinCities($query, $cities->when($cityId, fn (Builder $q) => $q->whereKey($cityId))->pluck('id')->all(), $regionId);
            }
        } elseif (isset($filters['country_code']) || $regionId || $cityId) {
            $this->geography->constrain($query, $regionId, $cityId);
        }
        ExternalJobFilters::apply($query, $filters);
        $text = trim($filters['q'] ?? $filters['search'] ?? '');
        if ($text !== '') {
            $conditions ??= new ExternalVacancyConditions($this->labels, requestLanguages: null);
            BooleanSearch::apply($query, ExternalTaxonomy::expression($text), static function (Builder $q, string $term) use ($conditions) {
                if (preg_match('/^C\s*\+?\s*E$/iD', $term)) {
                    $q->where(static fn (Builder $codes) => $codes->whereNotNull('facts->driving_licenses')
                        ->whereJsonContains('facts->driving_licenses', 'CE'));
                    $q->orWhere(static fn (Builder $driver) => $driver->whereNotNull('lpk')->whereLike('lpk', '8332%')->whereNull('facts->driving_licenses'));

                    return;
                }
                BooleanSearch::whereContainsAny($q, ['title', 'employer', 'municipality', 'summary', 'number'], [$term]);
                $q->orWhere(static function (Builder $present) use ($term): void {
                    $present->whereNotNull('lpk');
                    BooleanSearch::whereContainsAny($present, ['lpk'], [$term]);
                });
                ExternalTaxonomy::orWhereProfessionContains($q, $term);
                ExternalTaxonomy::orWhereConditionsMatch($q, $term, $conditions);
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
