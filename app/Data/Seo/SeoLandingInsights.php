<?php

namespace App\Data\Seo;

use App\Models\Jobs\JobListing;
use Illuminate\Database\Eloquent\Collection;

final readonly class SeoLandingInsights
{
    /**
     * @param  Collection<int, JobListing>  $jobs
     * @param  array<string, list<array{title: string, path: string}>>  $related
     * @param  list<array{label: string, count: int}>  $salaries
     */
    public function __construct(
        public Collection $jobs,
        public int $activeCount,
        public ?string $searchPath = null,
        public array $related = [],
        public array $salaries = [],
    ) {}
}
