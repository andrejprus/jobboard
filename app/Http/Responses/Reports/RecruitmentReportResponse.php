<?php

namespace App\Http\Responses\Reports;

use App\Enums\Reports\ExportFormat;
use App\Enums\Reports\RecruitmentMetric;
use App\Enums\Reports\RecruitmentReportGroup;
use App\Http\Resources\Reports\RecruitmentReportResource;
use App\Rules\Reports\RecruitmentReportDefinition;
use App\Services\Reports\ReportFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class RecruitmentReportResponse
{
    /** @param list<RecruitmentMetric>|null $selected */
    public function render(array $results, RecruitmentReportGroup $group, ?array $selected, ExportFormat $format): Response|StreamedResponse|JsonResponse
    {
        $locale = app()->getLocale();
        $title = __('reports.title');
        $labels = RecruitmentReportDefinition::labels();
        if ($group === RecruitmentReportGroup::Summary) {
            $metrics = Arr::only($results, $selected === null ? RecruitmentReportDefinition::values() : array_column($selected, 'value'));
            $payload = $metrics;
            $rows = [[__('reports.columns.metric'), __('reports.columns.value')]];
            foreach ($metrics as $key => $value) {
                $rows[] = [$labels[$key], $value];
            }
        } else {
            $supported = [RecruitmentMetric::Applications, RecruitmentMetric::Hires, RecruitmentMetric::Rejections];
            $columns = array_column(array_filter($selected ?? $supported, static fn (RecruitmentMetric $metric): bool => in_array($metric, $supported, true)), 'value');
            if ($columns === []) {
                $columns = [RecruitmentMetric::Applications->value];
            }
            $keys = ['label', ...$columns];
            $payload = array_map(fn (array $row) => Arr::only($row, $keys), $results);
            $rows = [[__('reports.columns.group'), ...array_map(fn (string $metric) => $labels[$metric], $columns)]];
            foreach ($payload as $row) {
                if ($group === RecruitmentReportGroup::Source) {
                    $row['label'] = RecruitmentReportDefinition::sourceLabel($row['label']);
                }
                $rows[] = array_map(fn (string $key) => $row[$key], $keys);
            }
        }

        $response = match ($format) {
            ExportFormat::Csv => response()->streamDownload(function () use ($rows): void {
                $handle = fopen('php://output', 'w');
                foreach ($rows as $row) {
                    $escaped = array_map(fn ($value) => is_string($value) && preg_match('/^[\x00-\x20]*[=+@-]/', $value) ? "'".$value : $value, $row);
                    fputcsv($handle, $escaped, escape: '');
                }
                fclose($handle);
            }, 'recruitment-report.csv', ['Content-Type' => 'text/csv; charset=UTF-8']),
            ExportFormat::Xlsx => response()->streamDownload(fn () => ReportFile::spreadsheet($rows, $title, $locale), 'recruitment-report.xlsx',
                ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']),
            ExportFormat::Pdf => response(ReportFile::pdf($rows), headers: [
                'Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="recruitment-report.pdf"',
            ]),
            ExportFormat::Json => (new RecruitmentReportResource($payload, $group))->response(),
        };

        $response->headers->add([
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);

        return $response;
    }
}
