<?php

namespace App\Actions\Jobs;

use App\Enums\Jobs\JobModerationDecision;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final readonly class ModerateJob
{
    public function __construct(private AuditLogger $audit) {}

    public function handle(User $actor, JobListing $job, JobModerationDecision $decision, ?string $note): void
    {
        DB::transaction(function () use ($actor, $decision, $note, $job): void {
            Gate::forUser($actor)->authorize('admin.jobs');
            $job = JobListing::query()->lockForUpdate()->findOrFail($job->id);
            $next = match ($decision) {
                JobModerationDecision::Approve => ['moderation_status' => 'approved'],
                JobModerationDecision::Reject => ['moderation_status' => 'rejected'],
                JobModerationDecision::RequestCorrections => ['moderation_status' => 'corrections_requested'],
                JobModerationDecision::Hide => ['moderation_status' => 'hidden'],
                JobModerationDecision::Archive => ['status' => 'closed', 'archived_at' => $job->archived_at ?? now(), 'closed_at' => $job->closed_at ?? now()],
            };
            $before = $job->only(array_keys($next));
            if ($job->moderated_at !== null && $before == $next && $job->moderation_note === $note) {
                return;
            }

            $job->forceFill([
                ...$next, 'moderated_at' => now(), 'moderated_by' => $actor->id,
                'moderation_note' => $note,
            ])->save();

            $this->audit->record("job.{$decision->value}", $job, [
                'before' => $before, 'after' => $job->only(array_keys($next)), 'reason' => $note,
            ]);
        }, 3);
    }
}
