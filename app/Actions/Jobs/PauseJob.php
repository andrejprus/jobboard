<?php

namespace App\Actions\Jobs;

use App\Enums\Jobs\JobStatus;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use App\Services\Jobs\JobWrites;

final readonly class PauseJob
{
    public function __construct(private JobWrites $writes) {}

    public function handle(JobListing $job, User $actor): JobListing
    {
        return $this->writes->transition($job, $actor, function (JobListing $current): void {
            $current->fill(['status' => JobStatus::Closed->value, 'paused_at' => $current->paused_at ?? now()]);
        });
    }
}
