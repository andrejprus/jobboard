<?php

namespace App\Http\Controllers\Analytics\Employer;

use App\Http\Requests\Analytics\RecruitmentAnalyticsRequest;
use App\Http\Requests\Reports\RecruitmentExportRequest;
use App\Http\Resources\Analytics\RecruitmentReportResponse;
use App\Queries\Analytics\RecruitmentAnalyticsQuery;
use App\Rules\Reports\RecruitmentReportDefinition;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class AnalyticsController
{
    public function index(RecruitmentAnalyticsRequest $request, RecruitmentAnalyticsQuery $analytics): JsonResponse
    {
        $dashboard = $analytics->dashboard($request->scope(), $request->validated());

        return response()->json(['data' => [...$dashboard, 'labels' => RecruitmentReportDefinition::METRICS]]);
    }

    public function report(
        RecruitmentExportRequest $request,
        RecruitmentAnalyticsQuery $analytics,
        RecruitmentReportResponse $report,
    ): Response|StreamedResponse|JsonResponse {
        $filters = $request->validated();
        $group = $filters['group'] ?? 'summary';

        return $report->render(
            $analytics->report($request->scope(), $filters, $group),
            $group,
            $filters['metrics'] ?? null,
            $filters['format'] ?? 'json',
        );
    }
}
