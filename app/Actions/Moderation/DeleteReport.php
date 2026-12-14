<?php

namespace App\Actions\Moderation;

use App\Models\Moderation\Report;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

final readonly class DeleteReport
{
    public function __construct(private AuditLogger $audit) {}

    public function run(Report $report): void
    {
        DB::transaction(function () use ($report): void {
            $locked = Report::query()->lockForUpdate()->findOrFail($report->id);
            $this->audit->record('report.deleted', $locked, ['status' => $locked->status->value]);
            $locked->delete();
        }, 3);
    }
}
