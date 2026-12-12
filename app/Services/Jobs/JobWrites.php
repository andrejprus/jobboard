<?php

namespace App\Services\Jobs;

use App\Enums\Jobs\JobCommand;
use App\Enums\Jobs\JobStatus;
use App\Exceptions\ApiProblem;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use App\Services\Audit\AuditLogger;
use App\Services\Notifications\RecruitmentActivity;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final readonly class JobWrites
{
    public function __construct(private AuditLogger $audit) {}

    /**
     * @param  Closure(JobListing): void  $change
     */
    public function transition(JobListing $job, User $actor, JobCommand $command, Closure $change): JobListing
    {
        return DB::transaction(function () use ($job, $actor, $command, $change): JobListing {
            $current = $this->lock($job, $actor);
            $state = $current->lifecycleStatus();
            $error = match ($command) {
                JobCommand::Publish => $state->isTerminal() ? 'jobboard_validation.job_archive_copy' : 'jobboard_validation.job_extend_before_publication',
                JobCommand::Extend => $state->isTerminal() ? 'jobboard_validation.job_extend_archived' : 'jobs.lifecycle.invalidTransition',
                default => 'jobs.lifecycle.invalidTransition',
            };
            ApiProblem::unless($command->supports($state), 422, $error);
            $change($current);
            $changed = $current->isDirty();
            $this->save($current, 'job.lifecycle');
            if ($changed) {
                RecruitmentActivity::record($current->company_id, $actor->id, 'job.'.$command->value, 'job', $current->id);
            }

            return $current;
        }, attempts: 5);
    }

    public function lock(JobListing $job, User $actor, bool $companyWide = false): JobListing
    {
        $current = JobListing::query()->where('company_id', $job->company_id)->lockForUpdate()->findOrFail($job->id);
        $currentActor = $actor->fresh();
        abort_unless($currentActor !== null, 403);
        Gate::forUser($currentActor)->authorize('update', $current);
        if ($companyWide) {
            Gate::forUser($currentActor)->authorize('create', [JobListing::class, $current->company]);
        }

        return $current;
    }

    public function save(JobListing $job, string $event): void
    {
        $changes = $job->getDirty();
        if ($changes === []) {
            return;
        }

        $this->audit->record($event, $job, ['before' => array_intersect_key($job->getRawOriginal(), $changes), 'after' => $changes]);
        $job->save();
    }

    public static function fillClosedState(JobListing $job): void
    {
        $job->fill(['status' => JobStatus::Closed, 'closed_at' => $job->closed_at ?? now(), 'paused_at' => null]);
    }
}
