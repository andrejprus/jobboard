<?php

namespace App\Queries\Jobs;

use App\Filters\CandidateMatching\PreferenceRanking;
use App\Filters\Jobs\JobSearchFilters;
use App\Models\CandidateProfiles\Profile;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\JobListing;
use App\Models\SavedSearches\SavedSearch;
use App\Models\Users\User;
use App\Rules\Geography\ValidLocationHierarchy;
use App\Rules\Jobs\JobTaxonomyFilters;
use App\Services\SavedSearches\SavedJobSearches;
use App\Services\Settings\CandidatePrivacy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

final class JobDiscovery
{
    /** @return Builder<JobListing> */
    public static function query(User $user): Builder
    {
        return JobListing::query()->availableForDiscovery()->withCardDetails()->with(['company', 'category', 'jobType'])
            ->withExists(['favorites as is_favorite' => fn (Builder $favorites) => $favorites->where('user_id', $user->id)]);
    }

    /** @return Collection<int, JobListing> */
    public static function cardStates(User $user, array $jobIds): Collection
    {
        return JobListing::query()->availableForDiscovery()->whereKey($jobIds)->select('id')
            ->withExists(['favorites as is_favorite' => fn (Builder $favorites) => $favorites->where('user_id', $user->id)])
            ->with(['applications' => fn ($applications) => $applications->where('user_id', $user->id)
                ->select('id', 'job_id', 'status', 'withdrawn_at')
                ->withAggregate('recruitmentCase as public_status', 'public_status')])
            ->orderBy('id')->get();
    }

    /** @return Builder<JobListing> */
    public static function search(User $user, array $filters, array $location): Builder
    {
        return JobSearchFilters::order(JobSearchFilters::apply(self::query($user), $filters, $location), $filters);
    }

    /** @return Builder<JobListing> */
    public static function recommendations(User $user, ?array $profile = null, ?array $skills = null, ?bool $enabled = null): Builder
    {
        $query = self::query($user);
        if (! ($enabled ?? CandidatePrivacy::read($user)['recommendations_enabled'])) {
            return $query->whereKey([]);
        }

        $profile ??= Profile::query()->where('user_id', $user->id)->value('data') ?? [];
        $skills ??= $user->skills()->visibleForDiscovery()->pluck($user->skills()->getQualifiedRelatedKeyName())->all();
        $certifications = ReferenceEntry::query()->where('kind', 'certifications')->where('active', true)
            ->whereIn('id', $user->careerEntries()->currentCertificates()->select('data->certification_id'))->pluck('id')->all();
        $specialization = isset($profile['specialization_id']) ? Profile::query()->where('user_id', $user->id)
            ->whereHas('visibleSpecializations', static fn (Builder $linked) => $linked->whereKey($profile['specialization_id']))
            ->exists() : false;
        $query = app(PreferenceRanking::class)->apply($query, $profile, $skills, $certifications, $specialization);

        return $query->whereDoesntHave('applications', fn (Builder $q) => $q->where('user_id', $user->id))
            ->withCount(['skills as matching_skills' => fn (Builder $q) => $q->whereKey($skills)])
            ->orderByDesc('matching_skills')
            ->orderByPublication();
    }

    /**
     * @param  Collection<int, SavedSearch>|null  $searches
     * @return Builder<JobListing>
     */
    public static function savedMatches(User $user, ?Collection $searches = null): Builder
    {
        return self::query($user)->where(function (Builder $matches) use ($user, $searches): void {
            // Keep the empty or invalid set restrictive, including across chunk boundaries.
            $matches->whereKey([]);
            if ($searches !== null) {
                self::addSearchGroup($matches, $searches->values());

                return;
            }

            SavedJobSearches::forMatching($user)->chunkById(50, static function (Collection $batch) use ($matches): void {
                self::addSearchGroup($matches, $batch);
            });
        })->orderByPublication()->orderByDesc((new JobListing)->getQualifiedKeyName());
    }

    /**
     * @param  Builder<JobListing>  $matches
     * @param  Collection<int, SavedSearch>  $searches
     */
    private static function addSearchGroup(Builder $matches, Collection $searches): void
    {
        $places = ValidLocationHierarchy::checkSearches($searches->pluck('filters')->all());
        $invalid = JobTaxonomyFilters::invalid($searches->pluck('filters')->all());
        $searches = $searches->filter(fn ($search, int $key) => $places[$key]['errors'] === [] && ! isset($invalid[$key]));
        if ($searches->isEmpty()) {
            return;
        }

        $professionIds = $searches->flatMap(fn (SavedSearch $search): array => JobTaxonomyFilters::ids($search->filters, 'profession_id'))
            ->filter()->unique()->values()->all();
        $titles = $professionIds === [] ? [] : JobSearchFilters::professionTitles(ReferenceEntry::query()->whereKey($professionIds));
        $ranges = [];
        foreach ($searches as $key => $search) {
            if (isset($search->filters['radius_km'])) {
                $ranges[$key] = ['location' => $places[$key], 'radius' => (int) $search->filters['radius_km']];
            }
        }
        $radii = JobSearchFilters::radiusMatches($ranges);

        $matches->orWhere(function (Builder $group) use ($searches, $places, $titles, $radii) {
            foreach ($searches as $key => $search) {
                $group->orWhere(fn (Builder $item) => JobSearchFilters::apply(
                    $item->publishedSince($search->created_at),
                    $search->filters, $places[$key], $titles, $radii[$key] ?? null,
                ));
            }
        });
    }
}
