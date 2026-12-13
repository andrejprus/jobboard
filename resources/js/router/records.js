import { adminRoutes } from '@/modules/admin/routes'
import { candidateRoutes } from '@/modules/candidate/routes'
import { employerRoutes } from '@/modules/employer/routes'
import { legalDocuments } from '@/modules/public/nav'
import { discoveryRoots } from '@/modules/jobs/utils/discoveryRoutes'

// meta.requiresAuth: any logged-in user; meta.cabinet: only users of that cabinet ('admin' |
// 'employer' | 'candidate', implies auth, set once on the cabinet's root route and inherited by
// its children); meta.ability: an ability the server must have granted; meta.role: only users
// with that stored role (implies auth); meta.guestOnly: pages that make no sense once logged in
// (login, register); meta.legacy: an old URL that is only a redirect to the user's own cabinet.

// An old URL never renders: the guard sends the user to the equivalent page of their own cabinet.
const LegacyRedirect = { name: 'LegacyRedirect', render: () => null };

// These records retain the original addresses of bookmarked pages.
export const legacyRedirects = [
    { name: 'profile', path: '/profile', to: { candidate: 'candidate.profile', employer: 'employer.company', admin: 'admin.settings' } },
    { name: 'chat', path: '/chat', to: { candidate: 'candidate.messages', employer: 'employer.messages', admin: 'admin.dashboard' } },
    { name: 'employer-dashboard', path: '/employer/dashboard', to: 'employer.jobs' },
    { name: 'candidate-search', path: '/employer/search', to: 'employer.candidate-search' },
    { name: 'job-create', path: '/jobs/create', to: 'employer.jobs.new' },
    { name: 'candidate-match', path: '/jobs/:id/match', to: 'employer.jobs.matches' },
];

const legacyRoutes = legacyRedirects.map((entry) => ({
    path: entry.path,
    name: entry.name,
    component: LegacyRedirect,
    meta: { requiresAuth: true, legacy: entry.name },
}));

const discoveryRoutes = Object.entries(discoveryRoots).flatMap(([root, config]) => {
    const component = () => import('@/modules/jobs/pages/JobDiscoveryView.vue');
    const props = { root };
    const meta = { discovery: true, localized: true };
    return [
        { path: config.path.slice(1), name: config.name, component, props, meta },
        { path: config.path.slice(1) + '/:kind/:entry', name: config.name + '-detail', component, props, meta },
    ];
});

// Public, identity and not-found pages use one layout. Cabinets add their workspace controls.
export const routes = [
    {
        path: '/',
        component: () => import('@/components/layouts/PublicLayout.vue'),
        children: [
            { path: '', name: 'home', component: () => import('@/modules/public/pages/HomeView.vue'), meta: { localized: true } },
            { path: 'jobs', name: 'jobs', component: () => import('../modules/jobs/pages/JobIndex.vue'), meta: { localized: true } },
            { path: 'jobs-in-europe', name: 'jobs-in-europe', component: () => import('@/modules/jobs/pages/EuropeJobsView.vue'), meta: { localized: true } },
            { path: 'jobs/:slug', name: 'job-details', component: () => import('../modules/jobs/pages/JobShow.vue'), meta: { localized: true } },
            ...discoveryRoutes,
            { path: 'companies', name: 'companies', component: () => import('../modules/companies/pages/CompanyIndexView.vue'), meta: { localized: true } },
            { path: 'companies/:slug', name: 'company-details', component: () => import('../modules/companies/pages/CompanyShow.vue'), meta: { localized: true } },
            { path: 'candidates/:id', name: 'candidate-public', component: () => import('../modules/candidate-profile/pages/CandidateDetail.vue') },
            { path: 'about', name: 'about', component: () => import('../modules/public/pages/AboutView.vue'), meta: { localized: true } },
            { path: 'mobile-app', name: 'mobile-app', component: () => import('../modules/public/pages/AppDownloadView.vue'), meta: { localized: true } },
            { path: 'help', name: 'help', component: () => import('../modules/public/pages/HelpCenterView.vue'), meta: { localized: true } },
            { path: 'contact', name: 'contact', component: () => import('../modules/public/pages/ContactView.vue'), meta: { localized: true } },
            { path: 'report-content', name: 'report-content', component: () => import('../modules/public/pages/ContactView.vue'), props: { report: true } },
            { path: 'cookies', name: 'cookies', component: () => import('../modules/public/pages/CookieSettingsView.vue'), meta: { localized: true } },
            { path: 'accessibility', name: 'accessibility', component: () => import('../modules/public/pages/AccessibilityStatementView.vue'), meta: { localized: true } },
            { path: 'faq', name: 'faq', component: () => import('../modules/public/pages/FaqView.vue'), meta: { localized: true } },
            { path: 'changelog', name: 'changelog', component: () => import('@/modules/public/pages/ChangelogView.vue') },
            ...legalDocuments.map(({ slug, labelKey }) => ({
                path: slug, name: slug, props: { slug, labelKey }, meta: { localized: true },
                component: () => import('@/modules/public/pages/LegalDocumentView.vue'),
            })),
            ...legacyRoutes,
            ...[
                { path: 'company-invitation', name: 'company-invitation', component: () => import('../modules/companies/pages/CompanyInvitationView.vue') },
                { path: 'login', name: 'login', component: () => import('../modules/identity/pages/LoginView.vue'), meta: { guestOnly: true } },
                { path: 'register', name: 'register', component: () => import('../modules/identity/pages/RegisterView.vue'), meta: { guestOnly: true } },
                { path: 'register/candidate', name: 'register-candidate', component: () => import('../modules/identity/pages/RegisterView.vue'), props: { audience: 'candidate' }, meta: { guestOnly: true } },
                { path: 'register/employer', name: 'register-employer', component: () => import('../modules/identity/pages/RegisterView.vue'), props: { audience: 'employer' }, meta: { guestOnly: true } },
                { path: 'forgot-password', name: 'forgot-password', component: () => import('../modules/identity/pages/ForgotPasswordView.vue'), meta: { guestOnly: true } },
                { path: 'reset-password/:token', name: 'reset-password', component: () => import('../modules/identity/pages/ResetPasswordView.vue') },
                { path: 'email/verify', name: 'verify-email', component: () => import('../modules/identity/pages/VerifyEmailView.vue'), meta: { requiresAuth: true } },
                { path: 'email/verified', name: 'email-verified', component: () => import('../modules/identity/pages/VerifyEmailView.vue'), props: { verified: true } },
                { path: 'account/sessions', name: 'account-sessions', component: () => import('../modules/identity/pages/SessionsView.vue'), meta: { requiresAuth: true } },
                { path: 'account/security', name: 'account-security', component: () => import('../modules/identity/pages/AccountSecurityView.vue'), meta: { requiresAuth: true } },
            ].map((route) => ({ ...route, meta: { ...route.meta, identityPage: true } })),
            {
                path: ':pathMatch(.*)*', name: 'not-found', component: () => import('../modules/public/pages/NotFoundView.vue'), meta: { localized: true },
            },
        ],
    },
    ...adminRoutes,
    ...candidateRoutes,
    ...employerRoutes,
];
