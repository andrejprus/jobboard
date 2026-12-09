<?php

namespace App\Support\Candidates;

use App\Models\Candidate\Profile;
use App\Models\Candidate\SavedSearch;
use App\Models\JobListing;
use App\Models\User;
use App\Support\BooleanSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class JobDiscovery
{
    public static function query(User $user): Builder
    {
        return JobListing::query()->available()->with(['company', 'category', 'jobType', 'skills'])
            ->addSelect(['is_favorite' => DB::table('candidate_favorites')->selectRaw('1')
                ->where('user_id', $user->id)->whereColumn('job_id', 'job_listings.id')]);
    }

    public static function rules(): array
    {
        return [
            'search' => 'nullable|string|max:255',
            'category_id' => 'nullable|integer|exists:categories,id',
            'type' => 'nullable|integer|exists:job_types,id',
            'location' => 'nullable|string|max:150',
        ];
    }

    public static function apply(Builder $query, array $filters): Builder
    {
        $query->filter($filters);
        if ($filters['location'] ?? false) {
            BooleanSearch::whereContains($query, 'job_listings.location', $filters['location']);
        }

        return $query;
    }

    public static function recommendations(User $user): Builder
    {
        $query = self::query($user);
        if (! CandidatePrivacy::read($user)['recommendations_enabled']) {
            return $query->whereRaw('0 = 1');
        }

        $profile = Profile::query()->where('user_id', $user->id)->value('data') ?? [];
        $preferences = $profile['preferences'] ?? [];
        $categories = $preferences['category_ids'] ?? [];
        $positions = $preferences['desired_positions'] ?? [];
        $locations = [...($preferences['cities'] ?? []), ...($preferences['countries'] ?? [])];
        $types = $preferences['job_type_ids'] ?? [];
        $skills = $user->skills()->pluck('skills.id')->all();

        if ($categories === [] && $positions === [] && $locations === [] && $types === [] && $skills === []) {
            return $query->whereRaw('0 = 1');
        }

        return $query->where(function (Builder $matches) use ($skills, $categories, $positions, $locations, $types) {
            $matches->whereIn('category_id', $categories)->orWhereIn('job_type_id', $types)
                ->orWhereHas('skills', fn (Builder $q) => $q->whereIn('skills.id', $skills));

            foreach ($positions as $position) {
                BooleanSearch::whereContains($matches, 'job_listings.title', $position, 'or');
            }

            foreach ($locations as $location) {
                BooleanSearch::whereContains($matches, 'job_listings.location', $location, 'or');
            }
        })->whereDoesntHave('applications', fn (Builder $q) => $q->where('user_id', $user->id))
            ->withCount(['skills as matching_skills' => fn (Builder $q) => $q->whereIn('skills.id', $skills)])
            ->orderByDesc('matching_skills');
    }

    public static function savedMatches(User $user): Builder
    {
        $searches = SavedSearch::query()->where('user_id', $user->id)->get();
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
