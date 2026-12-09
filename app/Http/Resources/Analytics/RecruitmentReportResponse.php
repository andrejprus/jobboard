<?php

namespace App\Http\Resources\Analytics;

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
        if ($group === 'summary') {
            $metrics = Arr::only($results, $selected ?? array_keys(RecruitmentReportDefinition::METRICS));
            $payload = $metrics;
            $rows = [['Metric', 'Value']];
            foreach ($metrics as $key => $value) {
                $rows[] = [RecruitmentReportDefinition::METRICS[$key], $value];
            }
        } else {
            $columns = array_values(array_intersect($selected ?? ['applications', 'hires', 'rejections'], ['applications', 'hires', 'rejections']));
            if ($columns === []) {
                $columns = ['applications'];
            }
            $keys = ['label', ...$columns];
            $payload = array_map(fn (array $row) => Arr::only($row, $keys), $results);
            $rows = [['Group', ...array_map(fn (string $metric) => RecruitmentReportDefinition::METRICS[$metric], $columns)]];
            foreach ($payload as $row) {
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
            'xlsx' => response()->streamDownload(fn () => ReportFile::spreadsheet($rows), 'recruitment-report.xlsx',
                ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']),
            'pdf' => response(ReportFile::pdf($rows), headers: [
                'Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="recruitment-report.pdf"',
            ]),
            default => response()->json(['data' => $payload, 'group' => $group]),
        };
    }
}
