<?php

namespace App\Actions\Jobs;

use App\Enums\Jobs\JobCommand;

use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use App\Services\Jobs\JobWrites;

final readonly class CloseJob
{
    public function __construct(private JobWrites $writes) {}

    public function handle(JobListing $job, User $actor): JobListing
    {
        return $this->writes->transition($job, $actor, JobCommand::Close, JobWrites::fillClosedState(...));
    }
}
