<?php

namespace App\Validation\Recruitment;

final class RecruitmentReportDefinition
{
    public const array METRICS = [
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
}
