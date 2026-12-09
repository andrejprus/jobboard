<?php

namespace App\Services\Favorites;

use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class FavoriteJobs
{
    public static function forUser(User $user): Builder
    {
        return DB::table('candidate_favorites')->where('user_id', $user->id);
    }

    public static function add(User $user, int $jobId): void
    {
        JobListing::query()->available()->findOrFail($jobId);
        DB::table('candidate_favorites')->insertOrIgnore(['user_id' => $user->id, 'job_id' => $jobId, 'created_at' => now()]);
    }

    public static function remove(User $user, int $jobId): void
    {
        self::forUser($user)->where('job_id', $jobId)->delete();
    }
}
