<?php

return [
    'search' => [
        'jobs' => 'New jobs match your saved search',
        'candidates' => 'New candidate profiles match your saved search',
        'body' => 'Open your workspace to review the latest matches. Only currently available results will be shown.',
        'action' => 'View matches',
        'settings' => 'Change or turn off email updates',
    ],
    'contact' => ['title' => 'New enquiry', 'message' => 'Message'],
    'application' => [
        'subject' => 'New Job Application: :position',
        'title' => 'New Job Application Received',
        'greeting' => 'Hello :name,',
        'position' => 'You have received a new application for the position of :position.',
        'details' => 'Applicant Details:',
        'name' => 'Name:',
        'email' => 'Email:',
        'cover_letter' => 'Cover Letter:',
        'no_cover_letter' => 'No cover letter provided.',
        'open_in_dashboard' => 'You can view the full application and resume in your dashboard.',
        'action' => 'View Application',
        'sign_off' => 'Thanks,',
    ],
    'account' => [
        'greeting' => 'Hello!',
        'sign_off' => 'Regards,',
        'link_help' => 'If you’re having trouble using the “:action” button, copy and paste the link below into your browser:',
    ],
    'verify_email' => [
        'expiry' => 'This link expires at :time.',
        'subject' => 'Verify your email address',
        'instructions' => 'Please click the button below to verify your email address.',
        'action' => 'Verify Email Address',
        'unrequested' => 'If you did not create an account, no further action is required.',
    ],
    'reset_password' => [
        'subject' => 'Reset your password',
        'instructions' => 'You are receiving this email because we received a password reset request for your account.',
        'action' => 'Reset Password',
        'expiry' => 'This password reset link will expire in :count minute.|This password reset link will expire in :count minutes.',
        'unrequested' => 'If you did not request a password reset, no further action is required.',
    ],
];
