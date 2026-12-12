<?php

namespace App\Queries\Candidates;

use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use App\Queries\Jobs\JobDiscovery;
use App\Queries\Jobs\JobFilterLabels;
use App\Services\Favorites\FavoriteJobs;
use App\Services\SavedSearches\SavedJobSearches;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

final class CandidateDiscovery
{
    public function __construct(private readonly JobFilterLabels $labels) {}

    public function jobs(User $user, array $filters, array $location, int $page): LengthAwarePaginator
    {
        return JobDiscovery::search($user, $filters, $location)->paginate(12, page: $page);
    }

    public function recommendations(User $user, int $page): LengthAwarePaginator
    {
        return $this->jobPage(JobDiscovery::recommendations($user), $page);
    }

    public function favorites(User $user, int $page): LengthAwarePaginator
    {
        return $this->jobPage(JobDiscovery::query($user)->whereIn((new JobListing)->qualifyColumn('id'), FavoriteJobs::forUser($user)->select('job_id')), $page);
    }

    public function searches(User $user, int $page): LengthAwarePaginator
    {
        $results = SavedJobSearches::forUser($user)->latest()->orderByDesc('id')->paginate(20, page: $page);
        $labels = $this->labels->resolve($results->getCollection()->pluck('filters')->all());
        foreach ($results->items() as $index => $search) {
            $search->setRelation('filterLabels', collect($labels[$index]));
        }

        return $results;
    }

    public function savedMatches(User $user, int $page): LengthAwarePaginator
    {
        return JobDiscovery::savedMatches($user)->paginate(12, page: $page);
    }

    private function jobPage(Builder $jobs, int $page): LengthAwarePaginator
    {
        return $jobs->latest()->orderByDesc('id')->paginate(12, page: $page);
    }
}
