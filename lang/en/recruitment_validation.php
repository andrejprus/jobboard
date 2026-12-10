<?php

return [
    'pipeline' => [
        'closing_reason' => 'Choose an active rejection reason for a closed or rejected application.',
        'first_stage' => 'The first stage must use the Sent application status.',
        'stage_in_use' => 'Move candidates out of any stage before removing it.',
        'unknown_stage' => 'Choose a stage configured for this company.',
        'assignee' => 'Choose an active recruiter permitted to work on this vacancy.',
        'transition' => 'This stage is unavailable for the current application status.',
        'terminal' => 'This application is closed and cannot be moved.',
        'withdrawn' => 'This application was withdrawn.',
    ],
    'interview' => [
        'future_start' => 'Choose a start time in the future.',
        'invalid_period' => 'The interview must end after it starts.',
        'completion_date' => 'Only past interviews can be marked completed.',
        'closed' => 'This interview is no longer accepting responses.',
        'organizer' => 'Choose an active team member permitted to work on this vacancy.',
        'overlap' => 'The candidate or organizer already has an interview during this time.',
    ],
    'scorecard' => [
        'ratings' => 'Provide one rating for every criterion in the template.',
        'template_category' => 'Choose a scorecard template for this job category.',
    ],
    'talent' => [
        'duplicate_list' => 'A list with this name already exists.',
        'candidate_visibility' => 'The candidate has not made this profile available to the company.',
    ],
    'team' => [
        'department' => 'This department is not available in the selected company.',
        'pending_invitation' => 'An active invitation already exists for this account.',
        'invitation_unavailable' => 'This invitation is no longer available.',
        'transfer_target' => 'Choose an active administrator with a verified email address.',
        'employer_email' => 'Use the email address of another active employer account.',
        'duplicate_member' => 'This account already has a membership in the company.',
        'permissions' => 'You cannot delegate these permissions.',
        'company_jobs' => 'Assign only vacancies in this company.',
    ],
    'task' => [
        'application_job' => 'Choose an application for the selected vacancy.',
        'unavailable_job' => 'Choose a vacancy available in this company.',
        'assigned_job' => 'Choose a vacancy assigned to you.',
        'assignee' => 'Choose a team member allowed to manage this task.',
    ],
];
