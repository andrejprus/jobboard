<?php

namespace App\Actions\Jobs;

use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use App\Services\Jobs\JobWrites;
use Illuminate\Support\Facades\DB;

final readonly class DeleteJob
{
    public function __construct(private JobWrites $writes) {}

    public function handle(JobListing $job, User $actor): bool
    {
        return DB::transaction(function () use ($job, $actor): bool {
            $current = $this->writes->lock($job, $actor);

            return ! $current->applications()->exists() && (bool) $current->delete();
        }, attempts: 5);
    }
}
