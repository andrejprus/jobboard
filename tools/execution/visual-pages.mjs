export const auditWidths = [320, 360, 375, 390, 414, 430, 640, 768, 1024, 1280, 1440, 1920, 2560, 3440];
export const captureSizes = new Map([[320, 800], [768, 1024], [1440, 900], [3440, 1440]]);

export const visualFixtureNames = new Set([
    'job-details', 'job-categories-detail', 'job-locations-detail', 'company-details', 'candidate-public',
    'reset-password', 'not-found', 'employer.jobs.show', 'employer.jobs.edit', 'employer.jobs.matches',
    'employer.candidate-detail', 'employer.applications.show',
]);

const browserAccounts = { admin: 'admin', candidate: 'seeker', employer: 'employer', 'сессия': 'seeker' };

export function routeAuditManifest(pages) {
    return pages.map(({ name, path, access, component, layout, group }) => ({
        name, path, account: browserAccounts[access[0]] ?? 'guest', component, layout, translationGroups: group.split(', '),
        fixture: path.includes(':') ? (visualFixtureNames.has(name) ? name : null) : 'static',
    }));
}

export const visualPages = [
    { key: 'home', route: 'home', path: '/', ready: 'form' },
    { key: 'login', route: 'login', path: '/login?redirect=/admin', ready: '#password' },
    { key: 'register-candidate', route: 'register-candidate', path: '/register/candidate', ready: '#first_name' },
    { key: 'register-employer', route: 'register-employer', path: '/register/employer', ready: '#company_name' },
    { key: 'forgot-password', route: 'forgot-password', path: '/forgot-password', ready: '#email' },
    { key: 'jobs', route: 'jobs', path: '/jobs?q=Platform%20Engineer%20E2E', ready: '[data-test="job-card"]' },
    { key: 'job-details', route: 'job-details', path: '/jobs/:slug' },
    { key: 'candidate', route: 'candidate.dashboard', path: '/candidate', account: 'seeker' },
    { key: 'candidate-messages', route: 'candidate.messages', path: '/candidate/messages', account: 'seeker', ready: '[data-test="conversation"]' },
    { key: 'employer', route: 'employer.dashboard', path: '/employer', account: 'employer' },
    { key: 'candidate-search', route: 'employer.candidate-search', path: '/employer/candidate-search', account: 'employer', ready: '[data-test="candidate"]' },
    { key: 'admin', route: 'admin.dashboard', path: '/admin', account: 'admin' },
    { key: 'admin-users', route: 'admin.users', path: '/admin/users', account: 'admin', ready: '[data-test="data-row"]' },
    { key: 'theme', route: 'admin.themes', path: '/admin/themes', account: 'admin', ready: 'section[aria-labelledby]' },
];
