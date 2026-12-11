<?php

return [
    'check_compromised_passwords' => (bool) env('PASSWORD_CHECK_COMPROMISED', false),

    'development_sign_in' => [
        'admin' => ['email' => 'admin@example.com', 'password' => 'password'],
        'candidate' => ['email' => 'seeker@example.com', 'password' => 'password'],
        'employer' => ['email' => 'employer@example.com', 'password' => 'password'],
    ],
];
