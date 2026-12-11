<?php

return [
    'title' => 'Recruitment report',
    'columns' => [
        'metric' => 'Metric',
        'value' => 'Value',
        'group' => 'Group',
    ],
    'errors' => [
        'allocate' => 'Could not allocate a report file.',
        'create_spreadsheet' => 'Could not create spreadsheet.',
        'finish_spreadsheet' => 'Could not finish spreadsheet.',
    ],
    'sources' => [
        'invitation' => 'Invitation',
        'unattributed' => 'Unattributed',
    ],
    'metrics' => [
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
        'application_response_rate' => 'Applications with a response (%)',
        'response_hours' => 'Time to first response (hours)',
        'application_conversion_rate' => 'Views to application (%)',
        'interview_conversion_rate' => 'Interview conversion (%)',
        'offer_acceptance_rate' => 'Offer acceptance (%)',
        'hire_conversion_rate' => 'Application to hire (%)',
    ],
];
