<?php

namespace App\Queries\Jobs;

use App\Enums\JobCategories\ReferenceKind;
use App\Enums\Jobs\JobSearchSort;
use App\Enums\Jobs\SalaryPeriod;
use App\Filters\BooleanSearch;
use App\Filters\Jobs\JobSearchFilters;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\UztVacancy;
use App\Rules\Jobs\JobTaxonomyFilters;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

final class UztSearch
{
    /** Unsupported requirements cannot be inferred from open data. */
    private const SUPPORTED = ['q', 'search', 'location', 'country_code', 'region_id', 'city_id', 'category_id', 'category_ids', 'category_key',
        'subcategory_id', 'subcategory_ids', 'subcategory_code', 'profession_id', 'profession_ids', 'profession_code',
        'salary_currency', 'salary_period', 'salary_min', 'salary_max', 'sort', 'page', 'has_salary', 'only_new', 'published_within'];

    public function __construct(private readonly UztGeography $geography) {}

    /** @param array<string,mixed> $filters
     * @return LengthAwarePaginator<int,UztVacancy>|null */
    public function page(array $filters, int $page, int $size = 10): ?LengthAwarePaginator
    {
        if (array_diff(array_keys(array_filter($filters)), self::SUPPORTED) ||
            strtoupper($filters['country_code'] ?? 'LT') !== 'LT') {
            return null;
        }
        $query = UztVacancy::query()->available();
        if (isset($filters['country_code']) || isset($filters['region_id']) || isset($filters['city_id'])) {
            $this->geography->constrain($query, isset($filters['region_id']) ? (int) $filters['region_id'] : null,
                isset($filters['city_id']) ? (int) $filters['city_id'] : null);
        }
        $categories = JobTaxonomyFilters::ids($filters, 'category_id');
        $branches = JobTaxonomyFilters::ids($filters, 'subcategory_id');
        $roles = JobTaxonomyFilters::ids($filters, 'profession_id');
        if ($categories || $branches || $roles) {
            $query->whereHas('profession', static function (Builder $profession) use ($categories, $branches, $roles) {
                $profession->where('active', true)->withoutInactiveAncestors();
                if ($roles) {
                    $profession->whereKey($roles);
                }
                if ($categories || $branches) {
                    self::matchPaths($profession, $categories, $branches);
                }
            });
        }
        if ($text = trim($filters['q'] ?? $filters['search'] ?? '')) {
            BooleanSearch::apply($query, $text, static function (Builder $q, string $term) {
                if (preg_match('/^C\s*\+?\s*E$/iD', $term)) {
                    $q->whereLike('lpk', '8332%');

                    return;
                }
                BooleanSearch::whereContainsAny($q, ['title', 'employer', 'municipality', 'summary', 'lpk', 'number'], [$term]);
                $q->orWhereHas('profession', static function (Builder $role) use ($term) {
                    /** @var Builder<ReferenceEntry> $role */
                    $role->where('active', true)->withoutInactiveAncestors();
                    BooleanSearch::whereContains($role, 'search_terms', $term);
                });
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
            if ($sort->sortsSalary()) {
                $query->orderBy('pay', $sort === JobSearchSort::SalaryAsc ? 'asc' : 'desc');
            }
        }
        if (! empty($filters['only_new']) || ! empty($filters['published_within'])) {
            $days = min((int) ($filters['published_within'] ?? 30), ! empty($filters['only_new']) ? 7 : 30);
            $query->where('published_on', '>=', now(UztVacancy::ZONE)->subDays($days)->toDateString());
        }
        $query->orderBy('published_on', $sort === JobSearchSort::Oldest ? 'asc' : 'desc')->orderByDesc('id');

        return $query->paginate($size, page: $page);
    }

    /**
     * The feed has a profession, but no employer-chosen branch. Match any
     * enabled path, including professions attached directly to a whole category.
     *
     * @param  Builder<ReferenceEntry>  $profession
     * @param  list<int>  $categories
     * @param  list<int>  $branches
     */
    private static function matchPaths(Builder $profession, array $categories, array $branches): void
    {
        $whole = $branches === [] ? $categories : [];
        if ($branches && count($categories) > 1) {
            $whole = JobSearchFilters::wholeCategories($categories, $branches);
        }
        $path = static function (Builder $entries) use ($whole, $branches): void {
            $entries->where($entries->getModel()->qualifyColumn('active'), true)
                ->where(static function (Builder $choices) use ($whole, $branches): void {
                    $choices->whereKey($branches);
                    if ($whole !== []) {
                        $root = static fn (Builder $roots) => $roots
                            ->where($roots->getModel()->qualifyColumn('kind'), ReferenceKind::Categories)
                            ->where($roots->getModel()->qualifyColumn('active'), true)
                            ->whereIn($roots->getModel()->qualifyColumn('native_id'), $whole);
                        $choices->orWhere($root)->orWhereHas('parent', $root);
                    }
                });
        };
        $profession->where(static fn (Builder $paths) => $paths->whereHas('parent', $path)->orWhereHas('secondaryBranches', $path));
    }
}
