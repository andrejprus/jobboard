<?php

namespace App\Http\Resources\Analytics;

use App\Rules\Reports\RecruitmentReportDefinition;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

final class RecruitmentAnalyticsResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $dashboard = $this->resource;
        $sources = $this->groups($dashboard['sources']);

        return [
            'company_id' => $dashboard['company_id'],
            'company_structure' => $dashboard['company_structure'],
            'metrics' => Arr::only($dashboard['metrics'], RecruitmentReportDefinition::values()),
            'sources' => array_map(static fn (array $row): array => [
                ...$row,
                'label' => RecruitmentReportDefinition::sourceLabel($row['label']),
            ], $sources),
            'trend' => $this->groups($dashboard['trend']),
            'jobs' => $this->groups($dashboard['jobs']),
            'recruiter_activity' => array_map(fn (array $row) => Arr::only($row, ['label', 'changes']), $dashboard['recruiter_activity']),
            'labels' => RecruitmentReportDefinition::labels(),
        ];
    }

    private function groups(array $groups): array
    {
        return array_map(fn (array $row) => Arr::only($row, ['label', 'applications', 'hires', 'rejections']), $groups);
    }
}
