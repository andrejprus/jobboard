<?php

/*
|--------------------------------------------------------------------------
| Cabinets: the three audiences of the platform
|--------------------------------------------------------------------------
|
| Each cabinet has a label and the abilities (permission strings) its accounts hold. Every ability
| becomes a Laravel Gate (App\Services\Identity\Cabinets::registerGates()), so routes can use
| `can:applications.own` or `can:admin.users`. The cabinet of an account is User::cabinet().
|
| candidate: `legacy_role` is the stored `users.role` value (`seeker`) of candidate accounts.
| admin:     `abilities` is the full catalogue of administrator abilities; `levels` maps each
|            `users.admin_level` to the subset it holds. An admin without a known level holds none
|            (fail closed). `sensitive` abilities (personal data, private messages) are held only by
|            the levels that list them and every use must be justified and audited.
|
*/

return [
    'candidate' => [
        'label' => 'Job seeker',
        'legacy_role' => 'seeker',
        'abilities' => [
            'profile.own',
            'resumes.own',
            'applications.own',
            'messages.own',
            'settings.own',
        ],
    ],

    'employer' => [
        'label' => 'Employer',
        'legacy_role' => 'employer',
        'abilities' => [
            'company.manage',
            'jobs.manage',
            'applications.inbox',
            'candidates.search',
            'alerts.manage',
            'messages.own',
            'settings.own',
        ],
    ],

    'admin' => [
        'label' => 'Administrator',
        'abilities' => [
            'admin.overview',
            'admin.users',
            'admin.users.roles',
            'admin.users.export',
            'admin.users.delete',
            'admin.candidates',
            'admin.companies',
            'admin.jobs',
            'admin.moderation',
            'admin.references',
            'admin.languages',
            'admin.quality',
            'admin.security',
            'admin.audit',
            'admin.technical',
            'admin.settings',
            'admin.pii',
            'admin.messages.review',
        ],
        'sensitive' => [
            'admin.pii',
            'admin.messages.review',
            'admin.users.delete',
        ],
        'levels' => [
            'owner' => [
                'admin.overview',
                'admin.users',
                'admin.users.roles',
                'admin.users.export',
                'admin.users.delete',
                'admin.candidates',
                'admin.companies',
                'admin.jobs',
                'admin.moderation',
                'admin.references',
                'admin.languages',
                'admin.quality',
                'admin.security',
                'admin.audit',
                'admin.technical',
                'admin.settings',
                'admin.pii',
                'admin.messages.review',
            ],
            'moderator' => [
                'admin.overview',
                'admin.users',
                'admin.candidates',
                'admin.companies',
                'admin.jobs',
                'admin.moderation',
                'admin.references',
                'admin.quality',
            ],
            'technical' => [
                'admin.overview',
                'admin.quality',
                'admin.security',
                'admin.audit',
                'admin.technical',
            ],
            'analyst' => [
                'admin.overview',
                'admin.quality',
            ],
        ],
    ],
];
