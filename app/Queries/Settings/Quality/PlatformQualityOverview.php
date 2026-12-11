<?php

namespace App\Queries\Settings\Quality;

use App\Queries\Settings\SystemDatasetStatus;

/**
 * @phpstan-import-type ReportSummary from LatestQualityReport
 *
 * @phpstan-type DatasetObservation array{
 *     code: string, version: string|null, expected: int, present: int, missing_count: int, missing_keys: list<string>
 * }
 */
final readonly class PlatformQualityOverview
{
    private const MAX_MISSING_KEYS = 100;

    public function __construct(private SystemDatasetStatus $datasets, private LatestQualityReport $report) {}

    /** @return array{observed_at: string, datasets: list<DatasetObservation>, latest_report: ReportSummary|null} */
    public function read(): array
    {
        $datasets = $this->datasets->read()['datasets'];

        return [
            'observed_at' => now()->toISOString(),
            'datasets' => array_map(static fn (array $dataset): array => [
                'code' => $dataset['code'],
                'version' => $dataset['version'],
                'expected' => $dataset['expected'],
                'present' => $dataset['present'],
                'missing_count' => count($dataset['missing']),
                'missing_keys' => array_slice($dataset['missing'], 0, self::MAX_MISSING_KEYS),
            ], $datasets),
            'latest_report' => $this->report->read(),
        ];
    }
}
