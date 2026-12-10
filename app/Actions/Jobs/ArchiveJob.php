<?php

namespace App\Actions\Jobs;

use App\Enums\Jobs\JobCommand;

use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use App\Services\Jobs\JobWrites;

final readonly class ArchiveJob
{
    public function __construct(private JobWrites $writes) {}

    public function handle(JobListing $job, User $actor): JobListing
    {
        return $this->writes->transition($job, $actor, JobCommand::Archive, function (JobListing $current): void {
            JobWrites::fillClosedState($current);
            $current->archived_at ??= now();
        });
    }
}
