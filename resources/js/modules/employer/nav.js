import { workspaceLinks } from '../../components/navigation/workspaceLinks.ts';

export const navSections = [
    {
        id: 'workspace',
        items: [
            { id: 'dashboard', icon: 'dashboard', labelKey: 'navigation.employer.dashboard', to: '/employer', exact: true, status: 'ready' },
            { id: 'onboarding', icon: 'tasks', labelKey: 'onboarding.title', to: '/employer/onboarding', companyAbility: 'company.manage', status: 'ready' },
        ],
    },
    {
        id: 'hiring',
        icon: 'candidates',
        labelKey: 'navigation.employer.section.hiring',
        items: [
            { id: 'jobs', icon: 'jobs', companyAbility: 'jobs.view', labelKey: 'navigation.employer.jobs', to: '/employer/jobs', status: 'ready' },
            { id: 'candidate-search', ...workspaceLinks.employer.candidateSearch, status: 'ready' },
            { id: 'recommended-candidates', icon: 'candidate-search', companyAbility: 'candidates.search', companyAbilities: ['jobs.view'], labelKey: 'navigation.employer.recommended-candidates', to: '/employer/recommended-candidates', status: 'ready' },
            { id: 'favorite-candidates', icon: 'favorites', companyAbility: 'candidates.search', labelKey: 'navigation.employer.favorite-candidates', to: '/employer/favorite-candidates', status: 'ready' },
            { id: 'candidate-lists', icon: 'candidates', companyAbility: 'candidates.search', labelKey: 'candidate.search.lists', to: '/employer/candidate-lists', status: 'ready' },
            { id: 'alerts', icon: 'notifications', companyAbility: 'candidates.search', labelKey: 'navigation.employer.alerts', to: '/employer/saved-searches', activePaths: ['/employer/alerts'], status: 'ready' },
            { id: 'candidates', icon: 'candidates', companyAbility: 'applications.view', labelKey: 'navigation.employer.candidates', to: '/employer/candidates', status: 'ready' },
            { id: 'pipeline', icon: 'ats', companyAbility: 'applications.view', labelKey: 'navigation.employer.pipeline', to: '/employer/pipeline', status: 'ready' },
            { id: 'talent-pool', icon: 'portfolio', companyAbility: 'talent.manage', labelKey: 'navigation.employer.talent-pool', to: '/employer/talent-pool', status: 'ready' },
            { id: 'calendar', icon: 'calendar', companyAbility: 'applications.view', labelKey: 'navigation.employer.calendar', to: '/employer/calendar', status: 'ready' },
            { id: 'interviews', icon: 'interview', companyAbility: 'applications.view', labelKey: 'navigation.employer.interviews', to: '/employer/interviews', status: 'ready' },
            { id: 'offers', icon: 'offer', companyAbility: 'offers.view', companyAbilities: ['applications.view'], labelKey: 'navigation.employer.offers', to: '/employer/offers', status: 'ready' },
            { id: 'tasks', icon: 'tasks', companyAbility: 'tasks.manage', labelKey: 'navigation.employer.tasks', to: '/employer/tasks', status: 'ready' },
        ],
    },
    {
        id: 'messages',
        icon: 'messages',
        labelKey: 'navigation.employer.section.messages',
        items: [
            { id: 'inbox', ...workspaceLinks.employer.messages, status: 'ready' },
            { id: 'notifications', ...workspaceLinks.employer.notifications, status: 'ready' },
        ],
    },
    {
        id: 'company',
        icon: 'companies',
        labelKey: 'navigation.employer.section.company',
        items: [
            { id: 'company', icon: 'companies', labelKey: 'navigation.employer.company', to: '/employer/company', status: 'ready' },
            { id: 'team', icon: 'team', companyAbility: 'team.manage', labelKey: 'navigation.employer.team', to: '/employer/team', status: 'ready' },
        ],
    },
    {
        id: 'insights',
        icon: 'analytics',
        labelKey: 'navigation.employer.section.insights',
        items: [
            { id: 'analytics', icon: 'analytics', companyAbility: 'analytics.view', labelKey: 'navigation.employer.analytics', to: '/employer/analytics', status: 'ready' },
            { id: 'reports', icon: 'report-analytics', companyAbility: 'analytics.view', labelKey: 'navigation.employer.reports', to: '/employer/reports', status: 'ready' },
        ],
    },
    {
        id: 'settings',
        icon: 'settings',
        labelKey: 'navigation.employer.section.settings',
        items: [
            { id: 'account', ...workspaceLinks.employer.profile, status: 'ready' },
        ],
    },
];
