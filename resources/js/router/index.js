import { createRouter, createWebHistory } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { useFlashStore } from '@/stores/flash'
import { safeRedirect } from './redirect'
import { adminRoutes } from '@/modules/admin/routes'
import { candidateRoutes } from '@/modules/candidate/routes'
import { employerRoutes } from '@/modules/employer/routes'
import { LEGACY_REDIRECTS, homePath, legacyTarget } from '@/modules/audiences'
import { homeSectionHashes, legalDocuments } from '@/modules/public/nav'
import { jobSearchFiltersHash } from '@/modules/jobs/utils/searchFilters'
import { TranslationPermission } from '@/generated/enums'

// meta.requiresAuth: any logged-in user; meta.cabinet: only users of that cabinet ('admin' |
// 'employer' | 'candidate', implies auth, set once on the cabinet's root route and inherited by
// its children); meta.ability: an ability the server must have granted; meta.role: only users
// with that stored role (implies auth); meta.guestOnly: pages that make no sense once logged in
// (login, register); meta.legacy: an old URL that is only a redirect to the user's own cabinet.

// An old URL never renders: the guard sends the user to the equivalent page of their own cabinet.
const LegacyRedirect = { name: 'LegacyRedirect', render: () => null };

const legacyRoutes = LEGACY_REDIRECTS.map((entry) => ({
    path: entry.path,
    name: entry.name,
    component: LegacyRedirect,
    meta: { requiresAuth: true, legacy: entry.name },
}));

// Everything public lives under PublicLayout (header, footer); each cabinet brings its own layout.
export const routes = [
    {
        path: '/',
        component: () => import('@/components/layouts/PublicLayout.vue'),
        children: [
            { path: '', name: 'home', component: () => import('@/modules/public/pages/HomeView.vue') },
            { path: 'jobs', name: 'jobs', component: () => import('../modules/jobs/pages/JobIndex.vue') },
            { path: 'jobs/:slug', name: 'job-details', component: () => import('../modules/jobs/pages/JobShow.vue') },
            { path: 'companies', name: 'companies', component: () => import('../modules/companies/pages/CompanyIndexView.vue') },
            { path: 'companies/:slug', name: 'company-details', component: () => import('../modules/companies/pages/CompanyShow.vue') },
            { path: 'candidates/:id', name: 'candidate-public', component: () => import('../modules/candidate-profile/pages/CandidateDetail.vue') },
            { path: 'about', name: 'about', component: () => import('../modules/public/pages/AboutView.vue') },
            { path: 'contact', name: 'contact', component: () => import('../modules/public/pages/ContactView.vue') },
            ...legalDocuments.map(({ slug, labelKey }) => ({
                path: slug, name: slug, props: { slug, labelKey },
                component: () => import('@/modules/public/pages/LegalDocumentView.vue'),
            })),
            ...legacyRoutes,
        ],
    },
    {
        path: '/',
        component: () => import('@/components/layouts/AuthLayout.vue'),
        children: [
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
        ],
    },
    {
        path: '/:pathMatch(.*)*',
        component: () => import('@/components/layouts/ErrorLayout.vue'),
        children: [
            { path: '', name: 'not-found', component: () => import('../modules/public/pages/NotFoundView.vue') },
        ],
    },
    ...adminRoutes,
    ...candidateRoutes,
    ...employerRoutes,
];

const legacyByName = Object.fromEntries(LEGACY_REDIRECTS.map((entry) => [entry.name, entry]));

function notAvailable(auth) {
    useFlashStore().push('errors.workspaceUnavailable', 'warning', true);
    return auth.homePath;
}

// Vue Router 5 style guard: return a location to redirect, `true` to continue (no `next()`).
export async function authGuard(to) {
    const auth = useAuthStore();
    // Ask the server who is logged in once per page load, so protected pages and the
    // navigation bar both know the user before anything renders.
    await auth.ensureUser();

    if ((to.meta.requiresAuth || to.meta.role || to.meta.cabinet) && !auth.isAuthenticated) {
        return { name: 'login', query: { redirect: to.fullPath } };
    }
    if (!auth.isAuthenticated) return true;

    // login / register while signed in: back to where the user was going, else their own cabinet
    if (to.meta.guestOnly) {
        return safeRedirect(to.query.redirect, auth.homePath);
    }

    // an old URL: the equivalent page of the user's own cabinet (query string and hash kept)
    if (to.meta.legacy) {
        const entry = legacyByName[to.meta.legacy];
        const target = entry && legacyTarget(entry, auth.cabinet, to.params);
        return { path: target ?? homePath(auth.cabinet), query: to.query, hash: to.hash };
    }

    // another cabinet's area: back to the user's own home, with a one-time notice
    if (to.meta.cabinet && to.meta.cabinet !== auth.cabinet) return notAvailable(auth);
    if (to.meta.role && auth.user.role !== to.meta.role) return notAvailable(auth);
    if (to.name === 'admin.dashboard') {
        return !auth.can('admin.overview') && auth.can(TranslationPermission.View) ? { name: 'admin.translations' } : true;
    }

    // an ability the server did not grant; the cabinet home itself is never ability-gated, so this cannot loop
    if (to.meta.ability && !auth.can(to.meta.ability)) return notAvailable(auth);

    return true;
}

export function scrollBehavior(to, from, savedPosition) {
    if (savedPosition) return savedPosition;
    if (to.name === 'home' && homeSectionHashes.includes(to.hash)) return { el: to.hash };
    if (to.name === 'jobs' && to.hash === jobSearchFiltersHash) return false;
    // The vacancy page focuses and scrolls to these sections after its data loads.
    if (to.name === 'job-details' && ['#apply', '#report'].includes(to.hash)) return false;
    return { top: 0 };
}

// What has been on screen through one navigation goes; what was just pushed stays for the next page.
// A failed or duplicate navigation (third argument) shows nothing new, so it must not eat a notice.
export function sweepFlash(to, from, failure) {
    if (!failure) useFlashStore().sweep();
}

const router = createRouter({
    history: createWebHistory(),
    routes,
    scrollBehavior,
})

router.beforeEach(authGuard);
router.afterEach(sweepFlash);

export default router
