<?php

namespace App\Queries\Jobs;

use App\Models\Jobs\JobListing;
use App\Queries\Companies\CompanyCatalog;
use App\Queries\JobCategories\NativeReferences;
use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Support\Facades\DB;

final readonly class PublicHomeQuery
{
    public function __construct(private JobQuery $jobs, private CompanyCatalog $companies) {}

    public function read(string $locale): array
    {
        $available = JobListing::query()->available();
        $fallback = DB::table('managed_languages')->where('is_default', true)->value('code');
        $categories = NativeReferences::active(DB::table('categories'), 'categories', 'categories')
            ->joinSub((clone $available)->selectRaw('category_id, COUNT(*) AS jobs_count')->groupBy('category_id'), 'counts', 'counts.category_id', '=', 'categories.id')
            ->leftJoin('reference_entries as registry', fn ($join) => $join->on('registry.native_id', '=', 'categories.id')->where('registry.kind', 'categories'))
            ->orderByDesc('counts.jobs_count')->orderBy('categories.id')->limit(6)
            ->get(['categories.id', 'categories.name', 'registry.labels', 'counts.jobs_count'])
            ->map(static fn (object $row): array => [
                'id' => (int) $row->id,
                'name' => ReferenceCatalog::label($row, $locale, $fallback),
                'jobs_count' => (int) $row->jobs_count,
            ]);

        $cities = (clone $available)->toBase()->whereNotNull('city')->where('city', '<>', '')
            ->whereNotNull('country')->where('country', '<>', '')
            ->selectRaw('city AS name, country, COUNT(*) AS jobs_count')->groupBy('city', 'country')
            ->orderByDesc('jobs_count')->orderBy('city')->orderBy('country')->limit(8)->get();

        $totals = (clone $available)->toBase()
            ->selectRaw('COUNT(*) AS total_jobs, COUNT(DISTINCT company_id) AS total_hiring_companies')
            ->first();

        return [
            'total_jobs' => (int) $totals->total_jobs,
            'total_hiring_companies' => (int) $totals->total_hiring_companies,
            'latest_jobs' => $this->jobs->latestPublic(),
            'categories' => $categories,
            'companies' => $this->companies->hiring(),
            'cities' => $cities,
        ];
    }
}
