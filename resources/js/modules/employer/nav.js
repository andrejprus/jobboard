import { workspaceLinks } from '../../components/navigation/workspaceLinks.ts';

export const navSections = [
    {
        id: 'workspace',
        label: null,
        items: [
            { id: 'dashboard', icon: 'dashboard', label: 'Dashboard', to: '/employer', exact: true, status: 'ready' },
        ],
    },
    {
        id: 'hiring',
        label: 'Hiring',
        items: [
            { id: 'jobs', icon: 'jobs', companyAbility: 'jobs.view', label: 'Jobs', to: '/employer/jobs', status: 'ready' },
            { id: 'candidate-search', ...workspaceLinks.employer.candidateSearch, label: 'Candidate search', status: 'ready' },
            { id: 'recommended-candidates', icon: 'candidate-search', companyAbility: 'candidates.search', companyAbilities: ['jobs.view'], labelKey: 'navigation.employer.recommended-candidates', to: '/employer/recommended-candidates', status: 'ready' },
            { id: 'favorite-candidates', icon: 'favorites', companyAbility: 'candidates.search', labelKey: 'navigation.employer.favorite-candidates', to: '/employer/favorite-candidates', status: 'ready' },
            { id: 'candidate-lists', icon: 'candidates', companyAbility: 'candidates.search', labelKey: 'candidate.search.lists', to: '/employer/candidate-lists', status: 'ready' },
            { id: 'alerts', icon: 'filters', companyAbility: 'candidates.search', label: 'Saved searches', to: '/employer/saved-searches', activePaths: ['/employer/alerts'], status: 'ready' },
            { id: 'candidates', icon: 'candidates', companyAbility: 'applications.view', labelKey: 'navigation.employer.candidates', to: '/employer/candidates', status: 'ready' },
            { id: 'pipeline', icon: 'ats', companyAbility: 'applications.view', label: 'Pipeline', to: '/employer/pipeline', status: 'ready' },
            { id: 'talent-pool', icon: 'portfolio', companyAbility: 'talent.manage', label: 'Talent pool', to: '/employer/talent-pool', status: 'ready' },
            { id: 'calendar', icon: 'calendar', companyAbility: 'applications.view', label: 'Calendar', to: '/employer/calendar', status: 'ready' },
            { id: 'interviews', icon: 'interview', companyAbility: 'applications.view', labelKey: 'navigation.employer.interviews', to: '/employer/interviews', status: 'ready' },
            { id: 'offers', icon: 'send', companyAbility: 'offers.view', companyAbilities: ['applications.view'], labelKey: 'navigation.employer.offers', to: '/employer/offers', status: 'ready' },
            { id: 'tasks', icon: 'tasks', companyAbility: 'tasks.manage', label: 'Tasks', to: '/employer/tasks', status: 'ready' },
        ],
    },
    {
        id: 'messages',
        label: 'Messages',
        items: [
            { id: 'inbox', ...workspaceLinks.employer.messages, label: 'Inbox', status: 'ready' },
            { id: 'notifications', ...workspaceLinks.employer.notifications, label: 'Notifications', status: 'ready' },
        ],
    },
    {
        id: 'company',
        label: 'Company',
        items: [
            { id: 'company', icon: 'companies', label: 'Company profile', to: '/employer/company', status: 'ready' },
            { id: 'team', icon: 'candidates', companyAbility: 'team.manage', label: 'Team', to: '/employer/team', status: 'ready' },
        ],
    },
    {
        id: 'insights',
        label: 'Insights',
        items: [
            { id: 'analytics', icon: 'analytics', companyAbility: 'analytics.view', label: 'Analytics', to: '/employer/analytics', status: 'ready' },
            { id: 'reports', icon: 'documents', companyAbility: 'analytics.view', label: 'Reports', to: '/employer/reports', status: 'ready' },
        ],
    },
    {
        id: 'settings',
        label: 'Settings',
        items: [
            { id: 'account', ...workspaceLinks.employer.profile, label: 'Account settings', status: 'ready' },
        ],
    },
];
