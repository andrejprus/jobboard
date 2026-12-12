<?php

namespace App\Queries\Analytics;

use App\Enums\Reports\RecruitmentReportGroup;
use App\Services\Recruitment\RecruitmentScope;

final readonly class RecruitmentAnalyticsQuery
{
    public function __construct(private CompanyStructureStatistics $companyStructure) {}

    public function dashboard(RecruitmentScope $scope, array $filters): array
    {
        $metrics = new RecruitmentMetrics($scope, $filters);

        return [
            'company_id' => $scope->company->id,
            'company_structure' => $this->companyStructure->read($scope),
            'metrics' => $metrics->summary(),
            'sources' => $metrics->grouped(RecruitmentReportGroup::Source),
            'trend' => $metrics->grouped(RecruitmentReportGroup::Month),
            'jobs' => $metrics->grouped(RecruitmentReportGroup::Job),
            'recruiter_activity' => $metrics->recruiterActivity(),
        ];
    }

    public function report(RecruitmentScope $scope, array $filters, RecruitmentReportGroup $group): array
    {
        $metrics = new RecruitmentMetrics($scope, $filters);

        return $group === RecruitmentReportGroup::Summary ? $metrics->summary() : $metrics->grouped($group);
    }
}
