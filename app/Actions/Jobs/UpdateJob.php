<?php

namespace App\Actions\Jobs;

use App\Data\Jobs\JobUpdateData;
use App\Enums\Jobs\JobStatus;
use App\Exceptions\ApiProblem;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use App\Queries\Jobs\JobQuery;
use App\Services\Audit\AuditLogger;
use App\Services\Jobs\JobPublication;
use App\Services\Jobs\JobWrites;
use Illuminate\Support\Facades\DB;

final readonly class UpdateJob
{
    public function __construct(private AuditLogger $audit, private JobWrites $writes, private WriteJobOccupation $occupation) {}

    public function handle(JobListing $job, User $actor, JobUpdateData $data): JobListing
    {
        $updated = DB::transaction(function () use ($job, $actor, $data): JobListing {
            $current = $this->writes->lock($job, $actor);
            ApiProblem::when($current->archived_at !== null, 422, 'jobboard_validation.job_archive_copy');
            $current->fill($data->fields);
            $changes = $this->occupation->run($current, $data->occupation, $data->skills, $current->isDirty('category_id'));
            if ($data->status !== null && $data->status !== $current->status) {
                match ($data->status) {
                    JobStatus::Active => JobPublication::publish($current),
                    JobStatus::Closed => JobWrites::fillClosedState($current),
                };
            }
            $this->writes->save($current, 'job.updated');

            if ($changes !== null && ($changes['attached'] !== [] || $changes['detached'] !== [])) {
                $this->audit->record('job.updated', $current, ['skills' => $changes]);
            }

            return $current;
        }, attempts: 5);

        return $updated->load(JobQuery::employerRelations());
    }
}
