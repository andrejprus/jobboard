import type { RouteLocationNormalized } from 'vue-router';

import publicRouteGroups from './publicRouteGroups.json';

const { common, home, jobs: jobSearchGroups, 'job-details': jobDetails } = publicRouteGroups;

const dashboards: Readonly<Record<string, readonly string[] | undefined>> = {
    admin: ['admin', 'dashboard', 'auth', 'candidate', 'company', 'geography', 'settings', 'translations'],
    candidate: ['candidate', 'dashboard', 'auth', 'company', 'interviews', 'geography', 'applications', 'resumes', 'messages', 'notifications', 'settings', 'enums', 'onboarding'],
    employer: ['employer', 'dashboard', 'auth', 'candidate', 'company', 'jobForm', 'interviews', 'geography', 'applications', 'messages', 'notifications', 'settings', 'resumes', 'onboarding', 'enums'],
};

const enumRoutes = new Set([
    'admin.applications', 'admin.candidates', 'admin.companies', 'admin.content', 'admin.faq',
    'admin.jobs', 'admin.languages', 'admin.moderation', 'admin.translation-dictionaries',
    'admin.translation-terminology', 'admin.translations', 'admin.users', 'admin.verification',
    'companies', 'company-details', 'employer.calendar', 'employer.company', 'employer.interviews', 'employer.messages', 'employer.pipeline', 'employer.reports',
]);

const publicGroups: Readonly<Record<string, readonly string[] | undefined>> = {
    home,
    'job-categories': ['home', 'geography'],
    'job-categories-detail': ['home', 'geography'],
    'job-locations': ['home', 'geography'],
    'job-locations-detail': ['home', 'geography'],
    jobs: jobSearchGroups,
    'job-details': jobDetails,
    companies: ['company', 'geography'],
    'company-invitation': ['auth', 'employer'],
    'company-details': ['company', 'geography', 'candidate'],
    'candidate-public': ['candidate', 'company', 'geography'],
    contact: ['public', 'auth'],
    faq: ['home', 'public', 'faq'],
    about: ['public'],
    'account-sessions': ['auth', 'settings'],
    'account-security': ['auth', 'settings'],
};

export function routeLanguageGroups(route: Pick<RouteLocationNormalized, 'name' | 'meta'>): string[] {
    const audience = typeof route.meta.cabinet === 'string' ? dashboards[route.meta.cabinet] : undefined;
    const page = audience ?? (typeof route.name === 'string' ? publicGroups[route.name] : undefined) ?? ['auth', 'geography'];

    const notificationGroups = route.name === 'admin.users' ? ['notifications'] : [];
    const enumGroups = typeof route.name === 'string' && enumRoutes.has(route.name) ? ['enums'] : [];

    return [...new Set([...common, ...page, ...(route.name === 'candidate.jobs' ? jobSearchGroups : []), ...enumGroups, ...notificationGroups])];
}

export const commonLanguageGroups = [...common, 'auth', 'geography'];
