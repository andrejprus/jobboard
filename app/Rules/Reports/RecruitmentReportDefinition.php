<?php

namespace App\Rules\Reports;

use App\Enums\Reports\RecruitmentMetric;

final class RecruitmentReportDefinition
{
    /** @return list<string> */
    public static function values(): array
    {
        return array_column(RecruitmentMetric::cases(), 'value');
    }

    public static function labels(): array
    {
        return array_combine(self::values(), array_map(static fn (RecruitmentMetric $metric): string => __('reports.metrics.'.$metric->value), RecruitmentMetric::cases()));
    }

    public static function sourceLabel(string $label): string
    {
        return match ($label) {
            'Invitation' => __('reports.sources.invitation'),
            'Unattributed' => __('reports.sources.unattributed'),
            default => $label,
        };
    }
}
