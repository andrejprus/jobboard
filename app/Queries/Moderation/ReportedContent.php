<?php

namespace App\Queries\Moderation;

use App\Enums\Moderation\ReportStatus;
use App\Models\Moderation\Report;
use App\Queries\Audit\AdminHistory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

final class ReportedContent
{
    public function paginate(?ReportStatus $status, int $pageSize, int $page): LengthAwarePaginator
    {
        return $this->query()->when($status, fn (Builder $query) => $query->where('reports.status', $status))
            ->latest('reports.created_at')->latest('reports.id')->paginate($pageSize, page: $page);
    }

    /** @return array{Report, array} */
    public function detail(Report $report): array
    {
        $record = $this->query()->whereKey($report->id)->firstOrFail();

        return [$record, AdminHistory::for($record, ['report'])];
    }

    private function query(): Builder
    {
        return Report::query()->select('reports.*')
            ->leftJoin('report_assignments', 'report_assignments.report_id', '=', 'reports.id')
            ->addSelect('report_assignments.assignee_id', 'report_assignments.priority');
    }
}
