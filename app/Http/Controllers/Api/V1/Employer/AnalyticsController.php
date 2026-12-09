<?php

namespace App\Http\Controllers\Api\V1\Employer;

use App\Http\Requests\Employer\RecruitmentAnalyticsRequest;
use App\Http\Requests\Employer\RecruitmentExportRequest;
use App\Support\Recruitment\RecruitmentMetrics;
use App\Support\Recruitment\ReportFile;
use App\Validation\Recruitment\RecruitmentReportDefinition;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class AnalyticsController
{
    public function index(RecruitmentAnalyticsRequest $request): JsonResponse
    {
        $service = new RecruitmentMetrics($request->scope(), $request->validated());

        return response()->json(['data' => [
            'metrics' => $service->summary(),
            'labels' => RecruitmentReportDefinition::METRICS,
            'sources' => $service->grouped('source'),
            'trend' => $service->grouped('month'),
            'jobs' => $service->grouped('job'),
            'recruiter_activity' => $service->recruiterActivity(),
        ]]);
    }

    public function report(RecruitmentExportRequest $request): Response|StreamedResponse|JsonResponse
    {
        $data = $request->validated();
        $service = new RecruitmentMetrics($request->scope(), $data);
        $group = $data['group'] ?? 'summary';
        if ($group === 'summary') {
            $metrics = Arr::only($service->summary(), $data['metrics'] ?? array_keys(RecruitmentReportDefinition::METRICS));
            $payload = $metrics;
            $rows = [['Metric', 'Value']];
            foreach ($metrics as $key => $value) {
                $rows[] = [RecruitmentReportDefinition::METRICS[$key], $value];
            }
        } else {
            $columns = array_values(array_intersect($data['metrics'] ?? ['applications', 'hires', 'rejections'], ['applications', 'hires', 'rejections']));
            if ($columns === []) {
                $columns = ['applications'];
            }
            $keys = ['label', ...$columns];
            $payload = array_map(fn (array $row) => Arr::only($row, $keys), $service->grouped($group));
            $rows = [['Group', ...array_map(fn (string $metric) => RecruitmentReportDefinition::METRICS[$metric], $columns)]];
            foreach ($payload as $row) {
                $rows[] = array_map(fn (string $key) => $row[$key], $keys);
            }
        }

        return match ($data['format'] ?? 'json') {
            'csv' => response()->streamDownload(function () use ($rows): void {
                $handle = fopen('php://output', 'w');
                foreach ($rows as $row) {
                    $escaped = array_map(fn ($value) => is_string($value) && preg_match('/^[\x00-\x20]*[=+@-]/', $value) ? "'".$value : $value, $row);
                    fputcsv($handle, $escaped, escape: '');
                }
                fclose($handle);
            }, 'recruitment-report.csv', ['Content-Type' => 'text/csv; charset=UTF-8']),
            'xlsx' => response()->streamDownload(fn () => ReportFile::spreadsheet($rows), 'recruitment-report.xlsx',
                ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']),
            'pdf' => response(ReportFile::pdf($rows), headers: [
                'Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="recruitment-report.pdf"',
            ]),
            default => response()->json(['data' => $payload, 'group' => $group]),
        };
    }
}
