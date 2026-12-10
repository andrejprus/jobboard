<?php

namespace App\Actions\Jobs;

use App\Enums\Jobs\JobDraftStatus;
use App\Exceptions\ApiProblem;
use App\Services\Audit\AuditLogger;
use App\Services\Jobs\JobDrafts;
use Illuminate\Support\Facades\DB;

final readonly class DeleteJobDraft
{
    public function __construct(private AuditLogger $audit) {}

    public function handle(JobDrafts $drafts, int $draft, int $revision): void
    {
        DB::transaction(function () use ($drafts, $draft, $revision): void {
            $drafts = $drafts->forWrite();
            $record = $drafts->find($draft, lock: true);
            $deleted = $drafts->query()->where(['id' => $draft, 'status' => JobDraftStatus::Draft, 'revision' => $revision])->delete();
            ApiProblem::unless($deleted === 1, 409, 'jobboard_messages.draft_delete_conflict');
            $this->audit->record('job.draft_deleted', meta: ['draft_id' => $draft, 'company_id' => $record->company_id]);
        }, attempts: 5);
    }
}
