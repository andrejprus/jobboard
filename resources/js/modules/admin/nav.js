export const navSections = [
    {
        id: 'overview',
        label: 'Overview',
        items: [
            { id: 'dashboard', label: 'Dashboard', to: '/admin', exact: true, status: 'ready' },
        ],
    },
    {
        id: 'control',
        label: 'Control',
        items: [
            { id: 'users', label: 'Users', to: '/admin/users', status: 'ready', ability: 'admin.users' },
            { id: 'candidates', label: 'Candidates', to: '/admin/candidates', status: 'ready', ability: 'admin.candidates' },
            { id: 'companies', label: 'Companies', to: '/admin/companies', status: 'ready', ability: 'admin.companies' },
            { id: 'jobs', label: 'Jobs', to: '/admin/jobs', status: 'ready', ability: 'admin.jobs' },
            { id: 'applications', label: 'Applications', to: '/admin/applications', status: 'ready', ability: 'admin.jobs' },
        ],
    },
    {
        id: 'quality',
        label: 'Quality & Trust',
        items: [
            { id: 'moderation', label: 'Moderation', to: '/admin/moderation', status: 'ready', ability: 'admin.moderation' },
            { id: 'verification', label: 'Verification', to: '/admin/verification', status: 'ready', ability: 'admin.companies' },
            { id: 'references', label: 'Reference data', to: '/admin/references', status: 'ready', ability: 'admin.references' },
            { id: 'translations', label: 'Translations', to: '/admin/translations', status: 'ready', ability: 'admin.languages' },
            { id: 'content', label: 'Content', to: '/admin/content', status: 'ready', ability: 'admin.moderation' },
        ],
    },
    {
        id: 'insight',
        label: 'Insight & Security',
        items: [
            { id: 'analytics', label: 'Analytics', to: '/admin/analytics', status: 'ready', ability: 'admin.overview' },
            { id: 'monitoring', label: 'Monitoring', to: '/admin/monitoring', status: 'ready', ability: 'admin.technical' },
            { id: 'audit-log', label: 'Audit log', to: '/admin/audit-log', status: 'ready', ability: 'admin.audit' },
        ],
    },
    {
        id: 'platform',
        label: 'Platform',
        items: [
            { id: 'backup', label: 'Backup', to: '/admin/backup', status: 'ready', ability: 'admin.technical' },
            { id: 'settings', label: 'Settings', to: '/admin/settings', status: 'ready', ability: 'admin.settings' },
        ],
    },
];
