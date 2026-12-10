<?php

namespace App\Queries\Jobs;

use App\Filters\CandidateMatching\PreferenceRanking;
use App\Filters\Jobs\JobSearchFilters;
use App\Models\CandidateProfiles\Profile;
use App\Models\Jobs\JobListing;
use App\Models\SavedSearches\SavedSearch;
use App\Models\Users\User;
use App\Rules\Geography\ValidLocationHierarchy;
use App\Services\Favorites\FavoriteJobs;
use App\Services\SavedSearches\SavedJobSearches;
use App\Services\Settings\CandidatePrivacy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

final class JobDiscovery
{
    public static function query(User $user): Builder
    {
        return JobListing::query()->available()->withCardDetails()->with(['company', 'category', 'jobType'])
            ->addSelect(['is_favorite' => FavoriteJobs::forUser($user)->selectRaw('1')
                ->whereColumn('job_id', 'job_listings.id')]);
    }

    /** @return Collection<int, JobListing> */
    public static function cardStates(User $user, array $jobIds): Collection
    {
        return JobListing::query()->available()->whereKey($jobIds)->select('job_listings.id')
            ->addSelect(['is_favorite' => FavoriteJobs::forUser($user)->selectRaw('1')->whereColumn('job_id', 'job_listings.id')])
            ->with(['applications' => fn ($applications) => $applications
                ->where('applications.user_id', $user->id)
                ->join('job_listings as state_job', 'state_job.id', '=', 'applications.job_id')
                ->leftJoin('recruitment_cases as state_case', fn ($case) => $case
                    ->on('state_case.application_id', '=', 'applications.id')
                    ->on('state_case.company_id', '=', 'state_job.company_id'))
                ->select('applications.id', 'applications.job_id', 'applications.status', 'applications.withdrawn_at', 'state_case.public_status')])
            ->orderBy('job_listings.id')->get();
    }

    public static function search(User $user, array $filters, array $location): Builder
    {
        return JobSearchFilters::order(JobSearchFilters::apply(self::query($user), $filters, $location), $filters);
    }

    public static function recommendations(User $user, ?array $profile = null, ?array $skills = null, ?bool $enabled = null): Builder
    {
        $query = self::query($user);
        if (! ($enabled ?? CandidatePrivacy::read($user)['recommendations_enabled'])) {
            return $query->whereRaw('0 = 1');
        }

        $profile ??= Profile::query()->where('user_id', $user->id)->value('data') ?? [];
        $skills ??= $user->skills()->pluck('skills.id')->all();
        $query = app(PreferenceRanking::class)->apply($query, $profile, $skills);

        return $query->whereDoesntHave('applications', fn (Builder $q) => $q->where('user_id', $user->id))
            ->withCount(['skills as matching_skills' => fn (Builder $q) => $q->whereIn('skills.id', $skills)])
            ->orderByDesc('matching_skills')
            ->orderByRaw('COALESCE(job_listings.published_at, job_listings.created_at) DESC');
    }

    /** @param  Collection<int, SavedSearch>|null  $searches */
    public static function savedMatches(User $user, ?Collection $searches = null): Builder
    {
        $searches ??= SavedJobSearches::forMatching($user);
        $places = ValidLocationHierarchy::checkSearches($searches->pluck('filters')->all());
        $searches = $searches->filter(fn ($search, int $key) => $places[$key]['errors'] === []);
        $query = self::query($user);
        if ($searches->isEmpty()) {
            return $query->whereRaw('0 = 1');
        }

        return $query->where(function (Builder $matches) use ($searches, $places) {
            foreach ($searches as $key => $search) {
                $matches->orWhere(fn (Builder $item) => JobSearchFilters::apply(
                    $item->whereRaw('COALESCE(job_listings.published_at, job_listings.created_at) >= ?', [$search->created_at]),
                    $search->filters, $places[$key],
                ));
            }
        })->orderByRaw('COALESCE(job_listings.published_at, job_listings.created_at) DESC')->orderByDesc('job_listings.id');
    }
}
