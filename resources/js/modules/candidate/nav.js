import { pagePath } from '../../router/pagePath.ts';
import { workspaceLinks } from '../../components/navigation/workspaceLinks.ts';

export const navSections = [
    {
        id: 'career',
        icon: 'briefcase',
        labelKey: 'navigation.candidate.section.career',
        items: [
            { id: 'dashboard', labelKey: 'navigation.candidate.dashboard', mobileLabelKey: 'navigation.candidate.mobile.dashboard', to: pagePath('candidate.dashboard'), exact: true, status: 'ready', icon: 'dashboard' },
            { id: 'jobs', labelKey: 'navigation.candidate.jobs', mobileLabelKey: 'navigation.candidate.mobile.jobs', to: pagePath('candidate.jobs'), status: 'ready', icon: 'jobs' },
            { id: 'recommendations', labelKey: 'navigation.candidate.recommendations', to: pagePath('candidate.recommendations'), status: 'ready', icon: 'search' },
            { id: 'onboarding', labelKey: 'onboarding.title', to: pagePath('candidate.onboarding'), ability: 'profile.own', status: 'ready', icon: 'tasks' },
        ],
    },
    {
        id: 'profile',
        icon: 'resume',
        labelKey: 'navigation.candidate.section.profile',
        items: [
            { id: 'profile', ...workspaceLinks.candidate.profile, mobileLabelKey: 'navigation.candidate.mobile.profile', status: 'ready' },
            { id: 'preferences', labelKey: 'navigation.candidate.preferences', to: pagePath('candidate.preferences'), ability: 'profile.own', status: 'ready', icon: 'advanced-search' },
            { id: 'resumes', labelKey: 'navigation.candidate.resumes', to: pagePath('candidate.resumes'), status: 'ready', icon: 'resume' },
            { id: 'applications', labelKey: 'navigation.candidate.applications', to: pagePath('candidate.applications'), status: 'ready', icon: 'document' },
            { id: 'favorites', labelKey: 'navigation.candidate.favorites', to: pagePath('candidate.favorites'), status: 'ready', icon: 'favorites' },
            { id: 'saved-searches', labelKey: 'navigation.candidate.saved-searches', to: pagePath('candidate.saved-searches'), status: 'ready', icon: 'filters' },
            { id: 'interviews', labelKey: 'navigation.candidate.interviews', to: pagePath('candidate.interviews'), status: 'ready', icon: 'interview' },
            { id: 'offers', labelKey: 'navigation.candidate.offers', to: pagePath('candidate.offers'), ability: 'applications.own', status: 'ready', icon: 'offer' },
        ],
    },
    {
        id: 'activity',
        icon: 'history',
        labelKey: 'navigation.candidate.section.activity',
        items: [
            { id: 'messages', ...workspaceLinks.candidate.messages, mobileLabelKey: 'navigation.candidate.mobile.messages', status: 'ready' },
            { id: 'notifications', ...workspaceLinks.candidate.notifications, status: 'ready' },
            { id: 'statistics', labelKey: 'navigation.candidate.statistics', to: pagePath('candidate.statistics'), status: 'ready', icon: 'statistics' },
            { id: 'privacy', labelKey: 'navigation.candidate.privacy', to: pagePath('candidate.privacy'), status: 'ready', icon: 'privacy' },
            { id: 'settings', labelKey: 'navigation.candidate.settings', to: pagePath('candidate.settings'), status: 'ready', icon: 'settings' },
        ],
    },
];
