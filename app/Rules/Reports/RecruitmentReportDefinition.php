<?php

namespace App\Rules\Reports;

final class RecruitmentReportDefinition
{
    public const array METRICS = [
        'active_jobs' => 'reports.metrics.active_jobs',
        'jobs' => 'reports.metrics.jobs',
        'views' => 'reports.metrics.views',
        'saves' => 'reports.metrics.saves',
        'applications' => 'reports.metrics.applications',
        'new_applications' => 'reports.metrics.new_applications',
        'candidates' => 'reports.metrics.candidates',
        'interviews' => 'reports.metrics.interviews',
        'offers' => 'reports.metrics.offers',
        'accepted_offers' => 'reports.metrics.accepted_offers',
        'hires' => 'reports.metrics.hires',
        'rejections' => 'reports.metrics.rejections',
        'time_to_hire_days' => 'reports.metrics.time_to_hire_days',
        'time_to_fill_days' => 'reports.metrics.time_to_fill_days',
        'response_hours' => 'reports.metrics.response_hours',
        'application_conversion_rate' => 'reports.metrics.application_conversion_rate',
        'interview_conversion_rate' => 'reports.metrics.interview_conversion_rate',
        'offer_acceptance_rate' => 'reports.metrics.offer_acceptance_rate',
        'hire_conversion_rate' => 'reports.metrics.hire_conversion_rate',
    ];

    public static function labels(): array
    {
        return array_map(static fn (string $key): string => __($key), self::METRICS);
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
