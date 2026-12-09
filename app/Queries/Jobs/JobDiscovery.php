<?php

namespace App\Queries\Jobs;

use App\Filters\BooleanSearch;
use App\Filters\CandidateMatching\PreferenceRanking;
use App\Filters\Geography\LocationFilters;
use App\Models\CandidateProfiles\Profile;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use App\Services\Favorites\FavoriteJobs;
use App\Services\SavedSearches\SavedJobSearches;
use App\Services\Settings\CandidatePrivacy;
use Illuminate\Database\Eloquent\Builder;

final class JobDiscovery
{
    public static function query(User $user): Builder
    {
        return JobListing::query()->available()->with(['company', 'category', 'jobType', 'skills'])
            ->addSelect(['is_favorite' => FavoriteJobs::forUser($user)->selectRaw('1')
                ->whereColumn('job_id', 'job_listings.id')]);
    }

    public static function apply(Builder $query, array $filters, ?array $location = null): Builder
    {
        $query->filter($filters);
        if ($filters['location'] ?? false) {
            BooleanSearch::whereContains($query, 'job_listings.location', $filters['location']);
        }

        return $location === null ? LocationFilters::jobs($query, $filters) : LocationFilters::jobsAt($query, $location);
    }

    public static function recommendations(User $user): Builder
    {
        $query = self::query($user);
        if (! CandidatePrivacy::read($user)['recommendations_enabled']) {
            return $query->whereRaw('0 = 1');
        }

        $profile = Profile::query()->where('user_id', $user->id)->value('data') ?? [];
        $skills = $user->skills()->pluck('skills.id')->all();
        $query = (new PreferenceRanking)->apply($query, $profile, $skills);

        return $query->whereDoesntHave('applications', fn (Builder $q) => $q->where('user_id', $user->id))
            ->withCount(['skills as matching_skills' => fn (Builder $q) => $q->whereIn('skills.id', $skills)])
            ->orderByDesc('matching_skills');
    }

    public static function savedMatches(User $user): Builder
    {
        $searches = SavedJobSearches::forUser($user)->get();
        $query = self::query($user);
        if ($searches->isEmpty()) {
            return $query->whereRaw('0 = 1');
        }

        return $query->where(function (Builder $matches) use ($searches) {
            foreach ($searches as $search) {
                $matches->orWhere(fn (Builder $item) => self::apply($item->where('job_listings.created_at', '>=', $search->created_at), $search->filters));
            }
        });
    }
}
