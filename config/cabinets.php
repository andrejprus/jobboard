<?php

use App\Enums\Identity\AdminLevel;
use App\Enums\Identity\Cabinet;
use App\Enums\Identity\UserRole;
use App\Enums\Localization\TranslationPermission;

/*
|--------------------------------------------------------------------------
| Cabinets: the three audiences of the platform
|--------------------------------------------------------------------------
|
| Each cabinet has the abilities (permission strings) its accounts hold. Every ability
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
    Cabinet::Candidate->value => [
        'legacy_role' => UserRole::Seeker->value,
        'abilities' => [
            'profile.own',
            'resumes.own',
            'applications.own',
            'messages.own',
            'settings.own',
        ],
    ],

    Cabinet::Employer->value => [
        'legacy_role' => UserRole::Employer->value,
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

    Cabinet::Admin->value => [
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
            ...TranslationPermission::values(),
            'admin.quality',
            'admin.security',
            'admin.audit',
            'admin.technical',
            'admin.avatar-media',
            'admin.seo',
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
            AdminLevel::Owner->value => [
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
                ...TranslationPermission::values(),
                'admin.quality',
                'admin.security',
                'admin.audit',
                'admin.technical',
                'admin.avatar-media',
                'admin.seo',
                'admin.settings',
                'admin.pii',
                'admin.messages.review',
            ],
            AdminLevel::Translator->value => [
                TranslationPermission::View->value,
                TranslationPermission::Create->value,
                TranslationPermission::Edit->value,
            ],
            AdminLevel::TranslationReviewer->value => [
                TranslationPermission::View->value,
                TranslationPermission::Review->value,
                TranslationPermission::Approve->value,
            ],
            AdminLevel::TranslationManager->value => [
                ...array_values(array_diff(TranslationPermission::values(), [
                    TranslationPermission::ManageProviders->value,
                    TranslationPermission::ManageSettings->value,
                ])),
            ],
            AdminLevel::Moderator->value => [
                'admin.overview',
                'admin.users',
                'admin.candidates',
                'admin.companies',
                'admin.jobs',
                'admin.moderation',
                'admin.references',
                'admin.quality',
            ],
            AdminLevel::Technical->value => [
                'admin.overview',
                'admin.quality',
                'admin.security',
                'admin.audit',
                'admin.technical',
                'admin.avatar-media',
            ],
            AdminLevel::Analyst->value => [
                'admin.overview',
                'admin.quality',
            ],
        ],
    ],
];
