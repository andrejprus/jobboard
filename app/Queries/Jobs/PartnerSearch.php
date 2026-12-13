<?php

namespace App\Queries\Jobs;

use App\Enums\Jobs\JobSearchSort;
use App\Enums\Jobs\PartnerFeed;
use App\Filters\BooleanSearch;
use App\Filters\Jobs\JobSearchFilters;
use App\Models\Jobs\PartnerVacancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

final class PartnerSearch
{
    /** @param array<string,mixed> $filters
     * @return LengthAwarePaginator<int,PartnerVacancy>|null */
    public function page(array $filters, int $page, int $size = 10): ?LengthAwarePaginator
    {
        $feed = PartnerFeed::tryFrom(strtoupper($filters['country_code'] ?? ''));
        if (! $feed || array_diff(array_keys(array_filter($filters)), ['country_code', 'q', 'search', 'location', 'sort',
            'page', 'only_new', 'published_within', 'salary_currency', 'salary_period', 'salary_min', 'salary_max', 'has_salary'])) {
            return null;
        }
        $query = PartnerVacancy::query()->available($feed);
        if ($text = trim($filters['q'] ?? $filters['search'] ?? '')) {
            BooleanSearch::apply($query, $text, static function (Builder $q, string $term) {
                BooleanSearch::whereContainsAny($q, ['number', 'title', 'employer', 'location', 'category'], [$term]);
            });
        }
        if (! empty($filters['location'])) {
            BooleanSearch::whereContains($query, 'location', $filters['location']);
        }
        if (! empty($filters['only_new']) || ! empty($filters['published_within'])) {
            $days = min((int) ($filters['published_within'] ?? 30), ! empty($filters['only_new']) ? 7 : 30);
            $query->where('published_on', '>=', now()->parse($feed->today())->subDays($days)->toDateString());
        }
        $sort = JobSearchSort::tryFrom($filters['sort'] ?? '') ?? JobSearchSort::Relevance;
        if ($sort->sortsSalary() || ! empty($filters['has_salary']) || isset($filters['salary_currency'])
            || isset($filters['salary_min']) || isset($filters['salary_max']) || isset($filters['salary_period'])) {
            if ($feed !== PartnerFeed::Nva || ($filters['salary_currency'] ?? 'EUR') !== 'EUR'
                || ($filters['salary_period'] ?? JobSearchFilters::AS_REPORTED) !== JobSearchFilters::AS_REPORTED) {
                return null;
            }
            $query->whereNotNull('pay_min');
            if (isset($filters['salary_min'])) {
                $query->where(fn (Builder $pay) => $pay->where('pay_max', '>=', $filters['salary_min'])
                    ->orWhere(fn (Builder $open) => $open->whereNull('pay_max')->where('pay_min', '>=', $filters['salary_min'])));
            }
            if (isset($filters['salary_max'])) {
                $query->where('pay_min', '<=', $filters['salary_max']);
            }
            if ($sort->sortsSalary()) {
                $query->orderBy('pay_min', $sort === JobSearchSort::SalaryAsc ? 'asc' : 'desc');
            }
        }

        return $query->orderBy('published_on', $sort === JobSearchSort::Oldest ? 'asc' : 'desc')
            ->orderByDesc('id')->paginate($size, page: $page);
    }
}
