<?php

namespace App\Actions\Moderation;

use App\Enums\Moderation\ReportTarget;
use App\Models\Messaging\Message;
use App\Models\Moderation\Report;
use App\Models\Users\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class SaveReport
{
    public function __construct(private UpdateReport $update, private AuditLogger $audit) {}

    /** @param array<string, mixed> $data */
    public function run(User $actor, ?Report $existing, array $data): Report
    {
        return DB::transaction(function () use ($actor, $existing, $data): Report {
            $report = $existing ? Report::query()->lockForUpdate()->findOrFail($existing->id) : new Report;
            $kind = ReportTarget::from($data['target_type']);
            $type = $kind->modelClass();
            $targetId = (int) $data['target_id'];
            $reporter = User::query()->whereNull('account_deleted_at')->findOrFail($data['reporter_id']);
            $changed = $report->reportable_type !== (new $type)->getMorphClass() || (int) $report->reportable_id !== $targetId;
            // Editing a complaint must never turn a guessed private message id into a reviewable conversation.
            if ($kind === ReportTarget::Message) {
                if ($changed || (int) $report->reporter_id !== $reporter->id) {
                    abort_unless($actor->is($reporter), 403);
                    $message = Message::query()->with('conversation.jobListing.company', 'conversation.company')->findOrFail($targetId);
                    Gate::forUser($actor)->authorize('view', $message->conversation);
                    $report->reportable()->associate($message);
                }
            } elseif ($changed) {
                $subject = $kind === ReportTarget::Candidate
                    ? User::query()->candidates()->whereNull('account_deleted_at')->find($targetId)
                    : $type::query()->find($targetId);
                if (! $subject) {
                    throw ValidationException::withMessages(['target_id' => __('validation.exists', ['attribute' => 'target_id'])]);
                }
                $report->reportable()->associate($subject);
            }
            $report->reporter()->associate($reporter);
            $report->reason = $data['reason'];
            $report->details = $data['details'] ?? null;
            $report->save();
            $this->audit->record($existing ? 'report.edited' : 'report.created', $report, [
                'target_type' => $kind->value, 'target_id' => $targetId, 'reporter_id' => $reporter->id,
            ]);
            $this->update->run($actor, $report, $data);

            return $report;
        }, 3);
    }
}
