<?php

namespace App\Actions\Jobs;

use App\Rules\Jobs\JobOccupationRules;

use App\Data\Jobs\CreatedJobDraft;
use App\Services\Audit\AuditLogger;
use App\Services\Jobs\JobDrafts;
use Illuminate\Support\Facades\DB;

final readonly class CreateJobDraft
{
    public function __construct(private AuditLogger $audit) {}

    public function handle(JobDrafts $drafts, array $form, ?int $jobId, ?string $clientKey): CreatedJobDraft
    {
        return DB::transaction(function () use ($drafts, $jobId, $clientKey, $form): CreatedJobDraft {
            $drafts = $drafts->forWrite();
            $job = $jobId === null ? null : $drafts->editableJob($jobId);
            [$record, $created] = $drafts->create($job === null ? $form : JobOccupationRules::merge(JobDrafts::fromJob($job), $form), $job, $clientKey);
            if ($created) {
                $this->audit->record('job.draft_created', $job, ['draft_id' => $record->id, 'company_id' => $record->company_id]);
            }

            return new CreatedJobDraft($record, $created);
        }, attempts: 5);
    }
}
