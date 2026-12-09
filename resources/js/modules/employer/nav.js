export const navSections = [
    {
        id: 'workspace',
        label: null,
        items: [
            { id: 'dashboard', label: 'Dashboard', to: '/employer', exact: true, status: 'ready' },
        ],
    },
    {
        id: 'hiring',
        label: 'Hiring',
        items: [
            { id: 'jobs', companyAbility: 'jobs.view', label: 'Jobs', to: '/employer/jobs', status: 'ready' },
            { id: 'candidate-search', companyAbility: 'candidates.search', label: 'Candidate search', to: '/employer/candidate-search', status: 'ready' },
            { id: 'alerts', companyAbility: 'candidates.search', label: 'Saved searches', to: '/employer/alerts', status: 'ready' },
            { id: 'candidates', companyAbility: 'applications.view', label: 'Candidates', to: '/employer/candidates', status: 'ready' },
            { id: 'pipeline', companyAbility: 'applications.view', label: 'Pipeline', to: '/employer/pipeline', status: 'ready' },
            { id: 'talent-pool', companyAbility: 'talent.manage', label: 'Talent pool', to: '/employer/talent-pool', status: 'ready' },
            { id: 'calendar', companyAbility: 'applications.view', label: 'Calendar', to: '/employer/calendar', status: 'ready' },
            { id: 'tasks', companyAbility: 'tasks.manage', label: 'Tasks', to: '/employer/tasks', status: 'ready' },
        ],
    },
    {
        id: 'messages',
        label: 'Messages',
        items: [
            { id: 'inbox', label: 'Inbox', to: '/employer/messages', status: 'ready' },
            { id: 'notifications', label: 'Notifications', to: '/employer/notifications', status: 'ready' },
        ],
    },
    {
        id: 'company',
        label: 'Company',
        items: [
            { id: 'company', label: 'Company profile', to: '/employer/company', status: 'ready' },
            { id: 'team', companyAbility: 'team.manage', label: 'Team', to: '/employer/team', status: 'ready' },
        ],
    },
    {
        id: 'insights',
        label: 'Insights',
        items: [
            { id: 'analytics', companyAbility: 'analytics.view', label: 'Analytics', to: '/employer/analytics', status: 'ready' },
            { id: 'reports', companyAbility: 'analytics.view', label: 'Reports', to: '/employer/reports', status: 'ready' },
        ],
    },
    {
        id: 'settings',
        label: 'Settings',
        items: [
            { id: 'account', label: 'Account settings', to: '/employer/settings', status: 'ready' },
        ],
    },
];
