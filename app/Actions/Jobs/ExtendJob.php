<?php

namespace App\Actions\Jobs;

use App\Enums\Jobs\JobCommand;
use App\Exceptions\ApiProblem;
use App\Models\Jobs\JobFormDetails;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use App\Services\Jobs\JobWrites;
use App\Support\Jobs\ApplicationDeadline;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

final readonly class ExtendJob
{
    public function __construct(private JobWrites $writes) {}

    public function handle(JobListing $job, User $actor, CarbonInterface $expiresAt): JobListing
    {
        return $this->writes->transition($job, $actor, JobCommand::Extend, function (JobListing $current) use ($expiresAt): void {
            ApiProblem::unless($expiresAt->isFuture(), 422, 'jobboard_validation.job_extend_before_publication');
            ApiProblem::when($current->expires_at !== null && $expiresAt->lessThan($current->expires_at), 422, 'jobs.lifecycle.extensionMustIncrease');
            $current->expires_at = Carbon::instance($expiresAt);

            if ($form = JobFormDetails::forJob($current)) {
                $details = $form->data;
                $deadline = $details['conditions']['application_deadline'] ?? null;
                if (array_key_exists('expires_on', $details) || ($deadline !== null && ! ApplicationDeadline::isDateOnly($deadline))) {
                    $details['expires_on'] = $expiresAt->toDateString();
                } else {
                    $details['conditions']['application_deadline'] = $expiresAt->toDateString();
                }
                $form->update(['data' => $details]);
            }
        });
    }
}
