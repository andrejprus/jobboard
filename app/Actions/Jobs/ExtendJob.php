<?php

namespace App\Actions\Jobs;

use App\Models\Jobs\JobFormDetails;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use App\Services\Jobs\JobWrites;
use Carbon\CarbonInterface;

final readonly class ExtendJob
{
    public function __construct(private JobWrites $writes) {}

    public function handle(JobListing $job, User $actor, CarbonInterface $expiresAt): JobListing
    {
        return $this->writes->transition($job, $actor, function (JobListing $current) use ($expiresAt): void {
            abort_if($current->archived_at !== null, 422, __('jobboard_validation.job_extend_archived'));
            abort_unless($expiresAt->isFuture(), 422, __('jobboard_validation.job_extend_before_publication'));
            $current->expires_at = $expiresAt;

            if ($form = JobFormDetails::forJob($current)) {
                $details = $form->data;
                $details['conditions']['application_deadline'] = $current->expires_at->toDateString();
                $form->update(['data' => $details]);
            }
        });
    }
}
