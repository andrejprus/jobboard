<?php

namespace App\Actions\Moderation;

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
            $report->refresh();

            if (isset($data['status'])) {
                $closed = $data['status'] !== 'open';
                $report->forceFill([
                    'status' => $data['status'],
                    'resolution_note' => $closed ? $data['resolution_note'] : null,
                    'resolved_at' => $closed ? now() : null,
                    'resolved_by' => $closed ? $actor->id : null,
                ])->save();
            }

            $assignment = array_intersect_key($data, ['assignee_id' => true, 'priority' => true]);
            if ($assignment !== []) {
                DB::table('report_assignments')->upsert([[
                    'report_id' => $report->id, ...$assignment, 'created_at' => now(), 'updated_at' => now(),
                ]], ['report_id'], [...array_keys($assignment), 'updated_at']);
            }

            $this->audit->record('report.updated', $report, array_intersect_key($data, ['status' => true, ...$assignment]));
        }, 3);
    }
}
