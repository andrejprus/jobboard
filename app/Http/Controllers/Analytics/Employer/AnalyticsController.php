<?php

namespace App\Http\Controllers\Analytics\Employer;

use App\Http\Requests\Analytics\RecruitmentAnalyticsRequest;
use App\Http\Requests\Reports\RecruitmentExportRequest;
use App\Http\Resources\Analytics\RecruitmentAnalyticsResource;
use App\Http\Responses\Reports\RecruitmentReportResponse;
use App\Queries\Analytics\RecruitmentAnalyticsQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class AnalyticsController
{
    public function index(RecruitmentAnalyticsRequest $request, RecruitmentAnalyticsQuery $analytics): RecruitmentAnalyticsResource
    {
        return new RecruitmentAnalyticsResource($analytics->dashboard($request->scope(), $request->validated()));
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
