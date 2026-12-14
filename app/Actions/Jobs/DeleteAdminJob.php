<?php

namespace App\Actions\Jobs;

use App\Actions\Companies\AuthorizeBusinessWrite;
use App\Enums\Jobs\JobLifecycle;
use App\Exceptions\ApiProblem;
use App\Models\Jobs\JobFormDraft;
use App\Models\Jobs\JobListing;
use App\Models\Media\MediaAttachment;
use App\Models\Media\RecruitmentDocument;
use App\Models\Messaging\Conversation;
use App\Models\Tasks\RecruitmentTask;
use App\Models\Users\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

final readonly class DeleteAdminJob
{
    public function __construct(private AuthorizeBusinessWrite $writes, private AuditLogger $audit) {}

    public function handle(User $actor, JobListing $job): void
    {
        DB::transaction(function () use ($actor, $job): void {
            $this->writes->handle($actor, 'admin.jobs');
            $current = JobListing::query()->where('company_id', $job->company_id)->lockForUpdate()->findOrFail($job->id);
            if ($current->lifecycleStatus() !== JobLifecycle::Draft || $current->published_at !== null
                || ! JobListing::query()->whereKey($current->id)
                    ->doesntHave('applications')->doesntHave('reports')->doesntHave('favorites')->doesntHave('assignedMembers')
                    ->doesntHave('recruitmentDetail')->doesntHave('recruitmentDocuments')->exists()
                || JobFormDraft::query()->where('job_id', $current->id)->orWhere('copied_from_id', $current->id)->orWhere('published_job_id', $current->id)->exists()
                || RecruitmentTask::query()->where('job_id', $current->id)->exists()
                || RecruitmentDocument::withTrashed()->where('job_id', $current->id)->exists()
                || Conversation::query()->where('job_listing_id', $current->id)->exists()
                || MediaAttachment::query()->whereMorphedTo('attachable', $current)->exists()) {
                throw ApiProblem::translated(409, 'api_errors.conflict', code: 'admin_job_in_use');
            }

            $current->delete();
            $this->audit->record('job.deleted', $current);
        }, attempts: 3);
    }
}
