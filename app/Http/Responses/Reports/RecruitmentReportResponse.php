<?php

namespace App\Http\Responses\Reports;

use App\Http\Resources\Reports\RecruitmentReportResource;
use App\Rules\Reports\RecruitmentReportDefinition;
use App\Services\Reports\ReportFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class RecruitmentReportResponse
{
    public function render(array $results, string $group, ?array $selected, string $format): Response|StreamedResponse|JsonResponse
    {
        $locale = app()->getLocale();
        $title = __('reports.title');
        $labels = RecruitmentReportDefinition::labels();
        if ($group === 'summary') {
            $metrics = Arr::only($results, $selected ?? array_keys(RecruitmentReportDefinition::METRICS));
            $payload = $metrics;
            $rows = [[__('reports.columns.metric'), __('reports.columns.value')]];
            foreach ($metrics as $key => $value) {
                $rows[] = [$labels[$key], $value];
            }
        } else {
            $columns = array_values(array_intersect($selected ?? ['applications', 'hires', 'rejections'], ['applications', 'hires', 'rejections']));
            if ($columns === []) {
                $columns = ['applications'];
            }
            $keys = ['label', ...$columns];
            $payload = array_map(fn (array $row) => Arr::only($row, $keys), $results);
            $rows = [[__('reports.columns.group'), ...array_map(fn (string $metric) => $labels[$metric], $columns)]];
            foreach ($payload as $row) {
                if ($group === 'source') {
                    $row['label'] = RecruitmentReportDefinition::sourceLabel($row['label']);
                }
                $rows[] = array_map(fn (string $key) => $row[$key], $keys);
            }
        }

        return match ($format) {
            'csv' => response()->streamDownload(function () use ($rows): void {
                $handle = fopen('php://output', 'w');
                foreach ($rows as $row) {
                    $escaped = array_map(fn ($value) => is_string($value) && preg_match('/^[\x00-\x20]*[=+@-]/', $value) ? "'".$value : $value, $row);
                    fputcsv($handle, $escaped, escape: '');
                }
                fclose($handle);
            }, 'recruitment-report.csv', ['Content-Type' => 'text/csv; charset=UTF-8']),
            'xlsx' => response()->streamDownload(fn () => ReportFile::spreadsheet($rows, $title, $locale), 'recruitment-report.xlsx',
                ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']),
            'pdf' => response(ReportFile::pdf($rows), headers: [
                'Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="recruitment-report.pdf"',
            ]),
            default => (new RecruitmentReportResource($payload, $group))->response(),
        };
    }
}
