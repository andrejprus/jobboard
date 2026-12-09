<?php

namespace App\Services\Jobs;

use App\Enums\Jobs\JobStatus;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use App\Queries\Jobs\JobQuery;
use App\Services\Audit\AuditLogger;
use App\Services\CompanyTeams\CompanyAccess;
use Closure;
use Illuminate\Support\Facades\DB;

final readonly class JobWrites
{
    public function __construct(private AuditLogger $audit) {}

    /**
     * @param  Closure(JobListing): void  $change
     */
    public function transition(JobListing $job, User $actor, Closure $change): JobListing
    {
        $updated = DB::transaction(function () use ($job, $actor, $change): JobListing {
            $current = $this->lock($job, $actor);
            $change($current);
            $this->save($current, 'job.lifecycle');

            return $current;
        }, attempts: 5);

        return $updated->load(JobQuery::RELATIONS);
    }

    public function lock(JobListing $job, User $actor, bool $companyWide = false): JobListing
    {
        $current = JobListing::query()->where('company_id', $job->company_id)->lockForUpdate()->findOrFail($job->id);
        $currentActor = $actor->fresh();
        abort_unless($currentActor && CompanyAccess::allows(
            $currentActor, $current->company, CompanyAccess::JOBS_MANAGE, $companyWide ? null : $current->id,
        ), 403);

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
        $job->fill(['status' => JobStatus::Closed->value, 'closed_at' => $job->closed_at ?? now(), 'paused_at' => null]);
    }
}
