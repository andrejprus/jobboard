<?php

namespace App\Actions\Jobs;

use App\Models\Jobs\JobListing;

final class RecordJobView
{
    public function handle(JobListing $job): void
    {
        if ($job->isAvailable()) {
            $job->newQuery()->whereKey($job->id)->increment('views_count');
        }
    }
}
