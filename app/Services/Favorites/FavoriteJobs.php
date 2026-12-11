<?php

namespace App\Services\Favorites;

use App\Models\Favorites\CandidateFavorite;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use Illuminate\Database\Eloquent\Builder;

final class FavoriteJobs
{
    /** @return Builder<CandidateFavorite> */
    public static function forUser(User $user): Builder
    {
        return CandidateFavorite::query()->where('user_id', $user->id);
    }

    public static function add(User $user, int $jobId): void
    {
        JobListing::query()->available()->findOrFail($jobId);
        CandidateFavorite::query()->insertOrIgnore(['user_id' => $user->id, 'job_id' => $jobId, 'created_at' => now()]);
    }

    public static function remove(User $user, int $jobId): void
    {
        self::forUser($user)->where('job_id', $jobId)->delete();
    }
}
