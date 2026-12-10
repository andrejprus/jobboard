<?php

namespace App\Actions\Jobs;

use App\Services\Audit\AuditLogger;
use App\Services\Jobs\JobDrafts;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final readonly class CopyJobToDraft
{
    public function __construct(private AuditLogger $audit) {}

    public function handle(JobDrafts $drafts, int $job): object
    {
        return DB::transaction(function () use ($drafts, $job): object {
            $drafts = $drafts->forWrite();
            $vacancy = $drafts->editableJob($job, allowArchived: true);
            $form = JobDrafts::fromJob($vacancy);
            $suffix = ' ('.Str::limit(__('jobboard_messages.copy_label'), 25, '').')';
            $form['title'] = Str::limit($form['title'], 150 - mb_strwidth($suffix), '').$suffix;
            $form['conditions']['application_deadline'] = null;
            $form['conditions']['starts_on'] = null;
            $form['expires_on'] = null;

            [$record] = $drafts->create($form, copy: $vacancy);
            $this->audit->record('job.draft_duplicated', $vacancy, ['draft_id' => $record->id]);

            return $record;
        }, attempts: 5);
    }
}
