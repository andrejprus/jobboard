import { workspaceLinks } from '../../components/navigation/workspaceLinks.ts';

export const navSections = [
    {
        id: 'career',
        label: 'Career',
        items: [
            { id: 'dashboard', label: 'Dashboard', mobileLabel: 'Home', to: '/candidate', exact: true, status: 'ready', icon: 'dashboard' },
            { id: 'jobs', label: 'Find jobs', mobileLabel: 'Jobs', to: '/candidate/jobs', status: 'ready', icon: 'jobs' },
            { id: 'recommendations', label: 'Recommendations', to: '/candidate/recommendations', status: 'ready', icon: 'search' },
        ],
    },
    {
        id: 'profile',
        label: 'Profile and applications',
        items: [
            { id: 'profile', ...workspaceLinks.candidate.profile, label: 'My profile', mobileLabel: 'Profile', status: 'ready' },
            { id: 'preferences', labelKey: 'navigation.candidate.preferences', to: '/candidate/preferences', ability: 'profile.own', status: 'ready', icon: 'advanced-search' },
            { id: 'resumes', label: 'My resumes', to: '/candidate/resumes', status: 'ready', icon: 'resume' },
            { id: 'applications', label: 'My applications', to: '/candidate/applications', status: 'ready', icon: 'documents' },
            { id: 'favorites', label: 'Favorites', to: '/candidate/favorites', status: 'ready', icon: 'favorites' },
            { id: 'saved-searches', label: 'Saved searches', to: '/candidate/saved-searches', status: 'ready', icon: 'filters' },
            { id: 'interviews', label: 'Interviews', to: '/candidate/interviews', status: 'ready', icon: 'interview' },
            { id: 'offers', labelKey: 'navigation.candidate.offers', to: '/candidate/offers', ability: 'applications.own', status: 'ready', icon: 'documents' },
        ],
    },
    {
        id: 'activity',
        label: 'Activity and settings',
        items: [
            { id: 'messages', ...workspaceLinks.candidate.messages, label: 'Messages', mobileLabel: 'Messages', status: 'ready' },
            { id: 'notifications', ...workspaceLinks.candidate.notifications, label: 'Notifications', status: 'ready' },
            { id: 'statistics', label: 'Statistics', to: '/candidate/statistics', status: 'ready', icon: 'statistics' },
            { id: 'privacy', label: 'Privacy', to: '/candidate/privacy', status: 'ready', icon: 'security' },
            { id: 'settings', label: 'Settings', to: '/candidate/settings', status: 'ready', icon: 'settings' },
        ],
    },
];
