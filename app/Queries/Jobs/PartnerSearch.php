<?php

namespace App\Queries\Jobs;

use App\Enums\JobCategories\ReferenceKind;
use App\Enums\Jobs\JobSearchSort;
use App\Enums\Jobs\PartnerFeed;
use App\Filters\BooleanSearch;
use App\Filters\Jobs\ExternalJobFilters;
use App\Filters\Jobs\ExternalTaxonomy;
use App\Filters\Jobs\JobSearchFilters;
use App\Models\Geography\City;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\PartnerVacancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

final class PartnerSearch
{
    public function __construct(private readonly ExternalVacancyLabels $labels) {}

    /** @param array<string,mixed> $filters
     * @return LengthAwarePaginator<int,PartnerVacancy>|null */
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
            $query->orderBy('pay_min', $sort === JobSearchSort::SalaryAsc ? 'asc' : 'desc');
        }
        $result = $query->orderBy('published_on', $sort === JobSearchSort::Oldest ? 'asc' : 'desc')
            ->orderByDesc('id')->paginate($size, page: $page);

        $this->labels->apply($result->getCollection());

        return $result->total() ? $result : null;
    }

    /** @return Builder<PartnerVacancy>|null */
    public function query(array $filters, ?ExternalVacancyConditions $conditions = null): ?Builder
    {
        $feed = PartnerFeed::tryFrom(strtoupper($filters['country_code'] ?? ''));
        if ((! $feed && filled($filters['country_code'] ?? null)) || ! ExternalJobFilters::supported($filters)) {
            return null;
        }

        $sort = JobSearchSort::tryFrom($filters['sort'] ?? '') ?? JobSearchSort::Relevance;
        $salary = $sort->sortsSalary() || ! empty($filters['has_salary']) || isset($filters['salary_currency'])
            || isset($filters['salary_min']) || isset($filters['salary_max']) || isset($filters['salary_period']);
        if ($salary) {
            // Only NVA provides a monetary range. Its time unit is unspecified.
            if ($feed === PartnerFeed::JobStream || ($filters['salary_currency'] ?? 'EUR') !== 'EUR'
                || ($filters['salary_period'] ?? JobSearchFilters::AS_REPORTED) !== JobSearchFilters::AS_REPORTED) {
                return null;
            }
            $feed = PartnerFeed::Nva;
        }

        $query = PartnerVacancy::query()->available($feed);
        if ($salary) {
            $query->whereNotNull('pay_min');
            if (isset($filters['salary_min'])) {
                $query->where(fn (Builder $pay) => $pay->where('pay_max', '>=', $filters['salary_min'])
                    ->orWhere(fn (Builder $open) => $open->whereNull('pay_max')->where('pay_min', '>=', $filters['salary_min'])));
            }
            if (isset($filters['salary_max'])) {
                $query->where('pay_min', '<=', $filters['salary_max']);
            }
        }
        if (! empty($filters['only_new']) || ! empty($filters['published_within'])) {
            $days = min((int) ($filters['published_within'] ?? 30), ! empty($filters['only_new']) ? 7 : 30);
            $query->where(static function (Builder $recent) use ($feed, $days): void {
                foreach ($feed ? [$feed] : PartnerFeed::cases() as $source) {
                    $from = now()->parse($source->today())->subDays($days)->toDateString();
                    $recent->orWhere(static fn (Builder $rows) => $rows->where('feed', $source)->where('published_on', '>=', $from));
                }
            });
        }
        $this->geography($query, $filters);
        ExternalJobFilters::apply($query, $filters);
        $text = trim($filters['q'] ?? $filters['search'] ?? '');
        if ($text !== '') {
            $conditions ??= new ExternalVacancyConditions($this->labels, requestLanguages: null);
            BooleanSearch::apply($query, ExternalTaxonomy::expression($text), static function (Builder $q, string $term) use ($conditions): void {
                if (preg_match('/^C\s*\+?\s*E$/iD', $term)) {
                    $q->where(static fn (Builder $codes) => $codes->whereNotNull('facts->driving_licenses')
                        ->whereJsonContains('facts->driving_licenses', 'CE'));
                    // Same occupational shortcut as UŽT. A free-text "ce" would
                    // also match office, service and numerous translated labels.
                    $drivers = ReferenceEntry::query()->where('kind', ReferenceKind::Subcategories)
                        ->where('code', '8332')->where('active', true)->withoutInactiveAncestors()->select('id');
                    $q->orWhere(static function (Builder $legacy) use ($drivers): void {
                        $legacy->whereNull('facts->driving_licenses')->whereNull('facts->driving_license_required')
                            ->where(static function (Builder $titles) use ($drivers): void {
                                $titles->where(static fn (Builder $matches) => $matches->whereNotNull('subcategory_id')
                                    ->whereIn('subcategory_id', $drivers))
                                    ->orWhereLike('title', 'CE %')->orWhereLike('title', 'CE-%')->orWhereLike('title', '% CE');
                                BooleanSearch::whereContainsAny($titles, ['title'], [' CE ', ' CE-', '(CE)', 'C+E'], 'or');
                            });
                    });

                    return;
                }
                BooleanSearch::whereContainsAny($q, ['number', 'title'], [$term]);
                foreach (['employer', 'location', 'category'] as $field) {
                    // Keep NOT terms valid when a source omitted an optional field.
                    $q->orWhere(static function (Builder $present) use ($field, $term): void {
                        $present->whereNotNull($field);
                        BooleanSearch::whereContainsAny($present, [$field], [$term]);
                    });
                }
                ExternalTaxonomy::orWhereProfessionContains($q, $term);
                ExternalTaxonomy::orWhereConditionsMatch($q, $term, $conditions);
            });
        }

        return $query;
    }

    /** @param Builder<PartnerVacancy> $query */
    private function geography(Builder $query, array $filters): void
    {
        if (isset($filters['country_id'])) {
            $query->where('country_id', $filters['country_id'])->whereRelation('country', 'is_active', true);
        }
        if (isset($filters['country'])) {
            $query->whereHas('country', static fn (Builder $country) => $country->where('is_active', true)
                ->where(static fn (Builder $names) => $names->where('code', strtoupper($filters['country']))
                    ->orWhere('name', $filters['country'])->orWhere('native_name', $filters['country'])));
        }
        if (isset($filters['city'])) {
            $query->whereHas('city', static fn (Builder $city) => $city->where('is_active', true)
                ->where(static fn (Builder $names) => $names->where('name', $filters['city'])->orWhere('native_name', $filters['city'])));
        }
        if (isset($filters['location'])) {
            BooleanSearch::whereContainsAny($query, ['location'], [$filters['location']]);
        }
        if (isset($filters['radius_km'])) {
            $origin = City::query()->where('is_active', true)->find((int) ($filters['city_id'] ?? 0));
            $cities = $origin ? JobSearchFilters::nearbyCities($origin, (clone $query)->select('city_id'), (int) $filters['radius_km']) : [];
            $query->whereIn('city_id', $cities);

            return;
        }
        foreach (['region', 'city'] as $field) {
            if (isset($filters[$field.'_id'])) {
                $query->where($field.'_id', $filters[$field.'_id'])->whereRelation($field, 'is_active', true);
            }
        }
    }
}
