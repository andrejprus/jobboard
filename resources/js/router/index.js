import { createWebHistory, loadRouteLocation, START_LOCATION } from 'vue-router'
import { createPageRouter } from './pageHistory'
import { useAuthStore } from '@/stores/auth'
import { useFlashStore } from '@/stores/flash'
import { safeRedirect } from './redirect'
import { rememberLegacyInvitation } from './companyInvitation'
import { homePath } from '@/modules/audiences'
import { TranslationPermission } from '@/generated/enums/bootstrap'
import { navigationMotion } from './navigationMotion'
import { legacyRedirects, routes } from './records'

export { routes }

const legacyByName = Object.fromEntries(legacyRedirects.map((entry) => [entry.name, entry]));

function notAvailable(auth) {
    useFlashStore().push('errors.workspaceUnavailable', 'warning', true);
    return auth.homePath;
}

function withoutFragment(to) {
    if (!to.hash) return null;
    if (to.name === 'company-invitation') rememberLegacyInvitation(to.hash);
    return { path: to.path, query: to.query, replace: true };
}

// Vue Router 5 style guard: return a location to redirect, `true` to continue (no `next()`).
export async function authGuard(to) {
    const clean = withoutFragment(to);
    if (clean) return clean;
    if (to.name === 'home' && to.query.section === 'faq') return { name: 'faq', replace: true };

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

    // an old URL: the equivalent page of the user's own cabinet with its query string
    if (to.meta.legacy) {
        const entry = legacyByName[to.meta.legacy];
        const name = typeof entry?.to === 'string' ? entry.to : entry?.to[auth.cabinet];
        return name ? { name, params: to.params, query: to.query } : { path: homePath(auth.cabinet), query: to.query };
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
    if (to.path === from.path) return false;
    if (to.name === 'home' && ['candidate', 'employer'].includes(to.query.section)) return false;
    if (to.name === 'jobs' && to.query.advanced === '1') return false;
    if (to.name === 'job-details' && ['apply', 'report'].includes(to.query.action)) return false;
    if (to.name === 'employer.applications.show' && to.query.panel === 'offers') return false;
    if (to.query.setup === '1' && typeof to.query.focus === 'string') {
        return import('@/modules/onboarding/focus').then(({ onboardingFocus }) =>
            onboardingFocus(to.name, to.query.focus) ? false : { top: 0 });
    }
    return { top: 0 };
}

// What has been on screen through one navigation goes; what was just pushed stays for the next page.
// A failed or duplicate navigation (third argument) shows nothing new, so it must not eat a notice.
export function sweepFlash(to, from, failure) {
    if (!failure) useFlashStore().sweep();
}

const router = createPageRouter({ history: createWebHistory(), routes, scrollBehavior });
const history = router.options.history;
export const initialForbiddenPath = document.getElementById('app')?.hasAttribute('data-forbidden-page')
    ? history.location.split(/[?#]/u, 1)[0] : null;
export let forbiddenViewRoute = null;

const initialRoute = initialForbiddenPath ? null : withoutFragment(router.resolve(history.location));
if (initialRoute) history.replace(router.resolve(initialRoute).fullPath);

router.beforeEach(navigationMotion.start);
router.onError((_error, to) => navigationMotion.cancel(to));
router.beforeEach(async (to, from) => {
    if (initialForbiddenPath === to.path && from === START_LOCATION) {
        [forbiddenViewRoute] = await Promise.all([
            loadRouteLocation(router.resolve({ name: 'not-found', params: { pathMatch: to.path.slice(1).split('/') }, query: to.query })),
            useAuthStore().ensureUser(),
        ]);
        return true;
    }
    return authGuard(to);
});
router.afterEach(sweepFlash);

export default router
