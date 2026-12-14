<?php

namespace App\Actions\Moderation;

use App\Enums\Moderation\ReportStatus;
use App\Models\Moderation\Report;
use App\Models\Users\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

final readonly class UpdateReport
{
    public function __construct(private AuditLogger $audit) {}

    public function run(User $actor, Report $report, array $data): void
    {
        DB::transaction(function () use ($actor, $data, $report): void {
            $report = Report::query()->lockForUpdate()->findOrFail($report->id);

            if (isset($data['status'])) {
                $status = ReportStatus::from($data['status']);
                $closed = $status->isResolved();
                $decisionChanged = $status !== $report->status || ($closed && $report->resolution_note !== $data['resolution_note']);
                if ($decisionChanged) {
                    $report->forceFill([
                        'status' => $status,
                        'resolution_note' => $closed ? $data['resolution_note'] : null,
                        'resolved_at' => $closed ? now() : null,
                        'resolved_by' => $closed ? $actor->id : null,
                    ])->save();
                }
            }

            $assignment = array_intersect_key($data, ['assignee_id' => true, 'priority' => true]);
            if ($assignment !== []) {
                $report->assignment()->updateOrCreate([], $assignment);
            }

            $this->audit->record('report.updated', $report, array_intersect_key($data, ['status' => true, 'assignee_id' => true, 'priority' => true]));
        }, 3);
    }
}
