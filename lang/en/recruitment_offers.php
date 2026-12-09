<?php

return [
    'application_closed' => 'This application is no longer open for offers.',
    'active_offer' => 'This application already has a current offer. Close it before creating another version.',
    'invalid_state' => 'This action is unavailable for the current offer status.',
    'expired' => 'The response deadline for this offer has passed.',
    'stale' => 'The offer has changed. Refresh its details before continuing.',
    'stage_conflict' => 'The current job offer prevents this stage change. Review the offer and its response first.',
    'notifications' => [
        'sent' => [
            'title' => 'New job offer',
            'message' => 'Open your applications and review the job offer and response deadline.',
        ],
        'withdrawn' => [
            'title' => 'Job offer withdrawn',
            'message' => 'The company withdrew a job offer. You can review it in your application history.',
        ],
    ],
];
