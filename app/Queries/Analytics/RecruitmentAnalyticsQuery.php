<?php

namespace App\Queries\Analytics;

use App\Services\Recruitment\RecruitmentScope;

final class RecruitmentAnalyticsQuery
{
    public function dashboard(RecruitmentScope $scope, array $filters): array
    {
        $metrics = new RecruitmentMetrics($scope, $filters);

        return [
            'metrics' => $metrics->summary(),
            'sources' => $metrics->grouped('source'),
            'trend' => $metrics->grouped('month'),
            'jobs' => $metrics->grouped('job'),
            'recruiter_activity' => $metrics->recruiterActivity(),
        ];
    }

    public function report(RecruitmentScope $scope, array $filters, string $group): array
    {
        $metrics = new RecruitmentMetrics($scope, $filters);

        return $group === 'summary' ? $metrics->summary() : $metrics->grouped($group);
    }
}
