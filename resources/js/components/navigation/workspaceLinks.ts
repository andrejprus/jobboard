import { pagePath } from '../../router/pagePath.ts';
import type { IconName } from '@/components/icons/registry';

type WorkspaceLink = { to: string; labelKey: string; icon: IconName; ability?: string; companyAbility?: string };

export const accountSessions = {
    to: pagePath('account-sessions'), labelKey: 'navigation.activeSessions', icon: 'security',
} as const satisfies WorkspaceLink;

export const workspaceLinks = {
    admin: {
        profile: { to: pagePath('admin.settings'), labelKey: 'navigation.admin.settings', icon: 'settings', ability: 'admin.settings' },
    },
    candidate: {
        profile: { to: pagePath('candidate.profile'), labelKey: 'navigation.candidate.profile', icon: 'candidate' },
        messages: { to: pagePath('candidate.messages'), labelKey: 'navigation.candidate.messages', icon: 'messages' },
        notifications: { to: pagePath('candidate.notifications'), labelKey: 'navigation.candidate.notifications', icon: 'notifications' },
    },
    employer: {
        profile: { to: pagePath('employer.settings'), labelKey: 'navigation.employer.account', icon: 'settings' },
        messages: { to: pagePath('employer.messages'), labelKey: 'navigation.employer.inbox', icon: 'messages' },
        notifications: { to: pagePath('employer.notifications'), labelKey: 'navigation.employer.notifications', icon: 'notifications' },
        candidateSearch: { to: pagePath('employer.candidate-search'), labelKey: 'navigation.employer.candidate-search', icon: 'candidate-search', companyAbility: 'candidates.search' },
        publish: { to: pagePath('employer.jobs.new'), labelKey: 'navigation.postJob', icon: 'jobs' },
    },
} as const satisfies Record<string, Record<string, WorkspaceLink>>;
