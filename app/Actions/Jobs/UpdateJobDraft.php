<?php

namespace App\Actions\Jobs;

use App\Services\Audit\AuditLogger;
use App\Services\Jobs\JobDrafts;
use Illuminate\Support\Facades\DB;

final readonly class UpdateJobDraft
{
    public function __construct(private AuditLogger $audit) {}

    public function handle(JobDrafts $drafts, int $draft, int $revision, array $form): object
    {
        return DB::transaction(function () use ($drafts, $draft, $revision, $form): object {
            $drafts = $drafts->forWrite();
            $current = $drafts->find($draft, lock: true);
            $record = $drafts->save($current, $revision, $form);
            $this->audit->record('job.draft_updated', meta: ['draft_id' => $record->id, 'company_id' => $record->company_id, 'revision' => $record->revision]);

            return $record;
        }, attempts: 5);
    }
}
