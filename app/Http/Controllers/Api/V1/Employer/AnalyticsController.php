<?php

namespace App\Http\Controllers\Api\V1\Employer;

use App\Support\Companies\CompanyAccess;
use App\Support\Companies\CompanyContext;
use App\Support\Recruitment\RecruitmentMetrics;
use App\Support\Recruitment\RecruitmentScope;
use App\Support\Recruitment\ReportFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class AnalyticsController
{
    public const METRICS = [
        'active_jobs' => 'Active vacancies',
        'jobs' => 'Vacancies',
        'views' => 'Vacancy views',
        'saves' => 'Saved vacancies',
        'applications' => 'Applications',
        'new_applications' => 'New applications',
        'candidates' => 'Candidates',
        'interviews' => 'Upcoming interviews',
        'offers' => 'Offers issued',
        'accepted_offers' => 'Offers accepted',
        'hires' => 'Hires',
        'rejections' => 'Rejections',
        'time_to_hire_days' => 'Time to hire (days)',
        'time_to_fill_days' => 'Time to fill (days)',
        'response_hours' => 'Time to first response (hours)',
        'application_conversion_rate' => 'Views to application (%)',
        'interview_conversion_rate' => 'Interview conversion (%)',
        'offer_acceptance_rate' => 'Offer acceptance (%)',
        'hire_conversion_rate' => 'Application to hire (%)',
    ];

    public function index(Request $request, CompanyContext $context): JsonResponse
    {
        $service = $this->service($request, $context);

        return response()->json(['data' => [
            'metrics' => $service->summary(),
            'labels' => self::METRICS,
            'sources' => $service->grouped('source'),
            'trend' => $service->grouped('month'),
            'jobs' => $service->grouped('job'),
            'recruiter_activity' => $service->recruiterActivity(),
        ]]);
    }

    public function report(Request $request, CompanyContext $context): Response|StreamedResponse|JsonResponse
    {
        $service = $this->service($request, $context);
        $data = $request->validate([
            'format' => ['nullable', Rule::in(['json', 'csv', 'xlsx', 'pdf'])],
            'group' => ['nullable', Rule::in(['summary', 'month', 'job', 'source'])],
            'metrics' => ['nullable', 'array', 'min:1', 'max:'.count(self::METRICS)],
            'metrics.*' => ['required', 'distinct', Rule::in(array_keys(self::METRICS))],
        ]);
        $group = $data['group'] ?? 'summary';
        if ($group === 'summary') {
            $metrics = Arr::only($service->summary(), $data['metrics'] ?? array_keys(self::METRICS));
            $payload = $metrics;
            $rows = [['Metric', 'Value']];
            foreach ($metrics as $key => $value) {
                $rows[] = [self::METRICS[$key], $value];
            }
        } else {
            $columns = array_values(array_intersect($data['metrics'] ?? ['applications', 'hires', 'rejections'], ['applications', 'hires', 'rejections']));
            if ($columns === []) {
                $columns = ['applications'];
            }
            $keys = ['label', ...$columns];
            $payload = array_map(fn (array $row) => Arr::only($row, $keys), $service->grouped($group));
            $rows = [['Group', ...array_map(fn (string $metric) => self::METRICS[$metric], $columns)]];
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

    private function service(Request $request, CompanyContext $context): RecruitmentMetrics
    {
        $company = $context->require(CompanyAccess::ANALYTICS_VIEW);
        $data = $request->validate([
            'job_id' => ['nullable', 'integer', 'min:1'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('from'), 'after_or_equal:from')],
        ]);

        return new RecruitmentMetrics(new RecruitmentScope($company, $request->user()), $data);
    }
}
