import type { RouteLocationNormalized } from 'vue-router';

import publicRouteGroups from './publicRouteGroups.json';

const { common, home, jobs: jobSearchGroups, 'job-details': jobDetails } = publicRouteGroups;

const dashboards: Readonly<Record<string, readonly string[] | undefined>> = {
    admin: ['admin', 'dashboard', 'auth', 'candidate', 'company', 'geography', 'settings', 'translations'],
    candidate: ['candidate', 'dashboard', 'auth', 'company', 'interviews', 'geography', 'applications', 'resumes', 'messages', 'notifications', 'settings', 'enums', 'onboarding'],
    employer: ['employer', 'dashboard', 'auth', 'candidate', 'company', 'jobForm', 'interviews', 'geography', 'applications', 'messages', 'notifications', 'settings', 'resumes', 'onboarding', 'enums'],
};

const enumRoutes = new Set([
    'admin.applications', 'admin.candidates', 'admin.companies', 'admin.contact-messages', 'admin.content', 'admin.faq',
    'admin.jobs', 'admin.languages', 'admin.moderation', 'admin.translation-dictionaries',
    'admin.translation-terminology', 'admin.translations', 'admin.users', 'admin.verification',
    'companies', 'company-details', 'contact', 'report-content', 'employer.calendar', 'employer.company', 'employer.interviews', 'employer.messages', 'employer.pipeline', 'employer.reports',
]);

const publicGroups: Readonly<Record<string, readonly string[] | undefined>> = {
    home,
    'job-categories': publicRouteGroups['job-categories'],
    'job-categories-detail': publicRouteGroups['job-categories'],
    'job-locations': publicRouteGroups['job-locations'],
    'job-locations-detail': publicRouteGroups['job-locations'],
    jobs: jobSearchGroups,
    'job-details': jobDetails,
    companies: ['company', 'geography', 'candidate', 'enums'],
    'company-invitation': ['auth', 'employer'],
    'company-details': ['company', 'geography', 'candidate', 'media'],
    'candidate-public': ['candidate', 'company', 'geography'],
    contact: ['public', 'auth'],
    help: ['public', 'auth'],
    cookies: publicRouteGroups.policy,
    accessibility: publicRouteGroups.policy,
    'report-content': ['public', 'auth'],
    'not-found': ['public'],
    privacy: publicRouteGroups.policy,
    terms: publicRouteGroups.policy,
    faq: publicRouteGroups.faq,
    register: ['auth', 'public'],
    'register-candidate': ['auth', 'geography', 'public'],
    'register-employer': ['auth', 'geography', 'public'],
    about: ['public', 'home'],
    'mobile-app': ['public', 'home'],
    'account-sessions': ['auth', 'settings'],
    'account-security': ['auth', 'settings'],
};

const additionalGroups: Readonly<Record<string, readonly string[] | undefined>> = {
    'admin.avatar-media': ['media'],
    'admin.users': ['notifications'],
    'admin.contact-messages': ['public'],
    'admin.faq': ['public'],
    'admin.references': ['icons', 'jobForm', 'enums'],
    'admin.settings': ['icons', 'platform_datasets', 'jobForm'],
    'admin.themes': ['platform_theme'],
    'admin.page-sections': ['platform_sections', 'jobForm'],
    'admin.seo': ['seo_admin'],
    'admin.platform-quality': ['platform_quality'],
    'candidate.applications': ['media'],
    'candidate.interviews': ['media'],
    'candidate.offers': ['media'],
    'employer.applications.show': ['media'],
    'employer.interviews': ['media'],
    'employer.company': ['media'],
    'employer.calendar': ['media'],
    'employer.tasks': ['media'],
    'employer.talent-pool': ['media'],
    'employer.reports': ['media'],
    'employer.jobs.show': ['media'],
    'employer.jobs.edit': ['media'],
    'candidate.jobs': jobSearchGroups,
};

export function routeLanguageGroups(route: Pick<RouteLocationNormalized, 'name' | 'meta'>): string[] {
    const name = typeof route.name === 'string' ? route.name : '';
    const audience = typeof route.meta.cabinet === 'string' ? dashboards[route.meta.cabinet] : undefined;
    const page = audience ?? publicGroups[name] ?? ['auth', 'geography'];
    return [...new Set([...common, ...page, ...(enumRoutes.has(name) ? ['enums'] : []), ...(additionalGroups[name] ?? [])])];
}

export const commonLanguageGroups = [...common, 'auth', 'geography'];
