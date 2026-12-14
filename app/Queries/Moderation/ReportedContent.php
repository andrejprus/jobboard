<?php

namespace App\Queries\Moderation;

use App\Enums\Moderation\ReportStatus;
use App\Models\Moderation\Report;
use App\Queries\Audit\AdminHistory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

final class ReportedContent
{
    /** @return LengthAwarePaginator<int, Report> */
    public function paginate(?ReportStatus $status, int $pageSize, int $page): LengthAwarePaginator
    {
        return $this->query()->when($status, fn (Builder $query) => $query->where((new Report)->qualifyColumn('status'), $status))
            ->latest((new Report)->qualifyColumn('created_at'))->latest((new Report)->qualifyColumn('id'))->paginate($pageSize, page: $page);
    }

    /** @return array{Report, array} */
    /** @return array<string,int> */
    public function counts(): array
    {
        $counts = [];
        foreach (ReportStatus::cases() as $status) {
            $counts[$status->value] = Report::query()->where('status', $status)->count();
        }

        return ['all' => array_sum($counts), ...$counts];
    }

    public function detail(Report $report): array
    {
        $record = $this->query()->whereKey($report->id)->firstOrFail();

        return [$record, AdminHistory::for($record, ['report'])];
    }

    /** @return Builder<Report> */
    private function query(): Builder
    {
        return Report::query()
            ->withAggregate('assignment as assignee_id', 'assignee_id')
            ->withAggregate('assignment as priority', 'priority');
    }
}
