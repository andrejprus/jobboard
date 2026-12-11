import { describe, it, expect, vi, beforeEach } from 'vitest';
import { createPinia, setActivePinia } from 'pinia';
import { createRouter, createMemoryHistory } from 'vue-router';
import router, { routes, authGuard, scrollBehavior } from '@/router';
import publicNavigation from '../../database/data/navigation/public.json';
import { publicNav } from '@/modules/public/nav';
import { pagePath } from '@/router/pagePath';
import { safeRedirect } from '@/router/redirect';
import { useAuthStore } from '@/stores/auth';
import api from '@/api/client';
import { httpError, seeker, employer } from './helpers';

vi.mock('@/api/client', async (importOriginal) => ({
    ...(await importOriginal()),
    default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() },
}));

// The old employer-only URLs (names kept) now only redirect to the employer cabinet; where each one lands:
const EMPLOYER_ONLY = { 'employer-dashboard': 'employer.jobs', 'candidate-search': 'employer.candidate-search', 'candidate-match': 'employer.jobs.matches', 'job-create': 'employer.jobs.new' };
// every record of the nested route tree, parents and children
const flat = (list) => list.flatMap((r) => [r, ...flat(r.children ?? [])]);
const byName = () => Object.fromEntries(flat(routes).filter((r) => r.name).map((r) => [r.name, r]));

// A router with the real routes (lazy pages included) and the real guard, in memory.
function appRouter() {
    const r = createRouter({ history: createMemoryHistory(), routes });
    r.beforeEach(authGuard);
    return r;
}

function loginAs(user) {
    // what /api/user answers: the user, or 401 for a guest
    if (user) api.get.mockResolvedValue({ data: { ...user } });
    else api.get.mockRejectedValue(httpError(401));
}

describe('router', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
    });

    it('marks the cabinets with meta.cabinet, the old URLs as legacy redirects and the auth pages as guest-only', () => {
        const named = byName();
        // each cabinet root carries the cabinet (children inherit it through route.meta)
        for (const cabinet of ['admin', 'candidate', 'employer']) {
            const root = routes.find((r) => r.path === `/${cabinet}`);
            expect(root.meta).toEqual({ cabinet, requiresAuth: true });
        }
        // intentional change: the old employer pages and /profile, /chat are redirect-only records now
        for (const name of [...Object.keys(EMPLOYER_ONLY), 'profile', 'chat']) {
            expect(named[name].meta, name).toEqual({ requiresAuth: true, legacy: name });
        }
        expect(named.login.meta).toEqual({ guestOnly: true, identityPage: true });
        expect(named.register.meta).toEqual({ guestOnly: true, identityPage: true });
        expect(named['job-details'].meta).toEqual({ localized: true });
    });

    it('identifies a missing named parameter in structured error details', () => {
        expect(() => pagePath('job-details')).toThrowError(expect.objectContaining({
            message: 'ROUTE_PARAMETER_MISSING', cause: { routeName: 'job-details', parameter: 'slug' },
        }));
    });

    it('resolves every public menu entry to its named public page', () => {
        const r = appRouter();
        for (const { id, to } of publicNav) {
            const name = publicNavigation.links[id].route;
            expect(r.hasRoute(name), id).toBe(true);
            expect(r.resolve(to).name, id).toBe(name);
            expect(r.resolve(to).meta.requiresAuth, id).toBeFalsy();
        }
    });

    it('resolves every lazily loaded page to a component', async () => {
        const lazy = flat(routes).filter((r) => typeof r.component === 'function');
        expect(lazy.length).toBeGreaterThanOrEqual(14);
        for (const route of lazy) {
            const mod = await route.component();
            expect(mod.default, route.name ?? route.path).toBeTruthy();
            expect(typeof mod.default.setup === 'function' || typeof mod.default.render === 'function', route.name ?? route.path).toBe(true);
        }
    }, 20_000);

    it('the app router uses the same routes and the auth guard', () => {
        // Unnamed layout records participate in matches even when the matcher omits them from getRoutes().
        const names = router.getRoutes().flatMap(({ name }) => name ? [name] : []).sort();
        expect(names).toEqual(Object.keys(byName()).sort());
        for (const path of ['/', '/admin', '/employer', '/candidate']) {
            expect(router.resolve(path).matched[0].path).toBe(path);
            expect(router.resolve(path).matched[0].components?.default).toBeTruthy();
        }
        expect(router.options.scrollBehavior).toBe(scrollBehavior);
        expect(router.resolve('/jobs/senior-dev').name).toBe('job-details');
        expect(router.resolve('/jobs/create').name).toBe('job-create');
        expect(router.resolve('/jobs/5/match').name).toBe('candidate-match');
        // the old names still resolve to the old paths
        expect(router.resolve({ name: 'chat', query: { id: 5 } }).fullPath).toBe('/chat?id=5');
        expect(router.resolve({ name: 'candidate-match', params: { id: 5 } }).fullPath).toBe('/jobs/5/match');
    });

    it('regression: unknown paths render the not-found page', async () => {
        expect(router.resolve('/updates').name).toBe('not-found');
        expect(router.resolve('/no/such/page').name).toBe('not-found');
        const notFound = byName()['not-found'];
        const page = (await notFound.component()).default;
        expect(page).toBeTruthy();
    });

    describe('authGuard', () => {
        it('lets anyone open public pages and loads the user once', async () => {
            loginAs(null);
            expect(await authGuard({ meta: {}, fullPath: '/jobs', query: {} })).toBe(true);
            expect(await authGuard({ meta: {}, fullPath: '/about', query: {} })).toBe(true);
            expect(api.get).toHaveBeenCalledTimes(1);
            expect(api.get).toHaveBeenCalledWith('/user');
        });

        it('regression: a guest is sent to login with the page as redirect', async () => {
            loginAs(null);
            expect(await authGuard({ meta: { requiresAuth: true }, fullPath: '/profile', query: {} }))
                .toEqual({ name: 'login', query: { redirect: '/profile' } });
            expect(await authGuard({ meta: { role: 'employer' }, fullPath: '/employer/dashboard?x=1', query: { x: '1' } }))
                .toEqual({ name: 'login', query: { redirect: '/employer/dashboard?x=1' } });
        });

        it('regression: a seeker is redirected away from employer-only pages', async () => {
            loginAs(seeker);
            const r = appRouter();
            for (const name of Object.keys(EMPLOYER_ONLY)) {
                await r.push({ name, params: name === 'candidate-match' ? { id: 5 } : {} });
                // intentional change: to their own cabinet home (was the job list)
                expect(r.currentRoute.value.fullPath, name).toBe('/candidate');
            }
            // pages for any logged-in user still open (in their own cabinet)
            await r.push('/profile');
            expect(r.currentRoute.value.name).toBe('candidate.profile');
            await r.push('/chat');
            expect(r.currentRoute.value.name).toBe('candidate.messages');
        });

        it('lets an employer open the employer pages', async () => {
            loginAs(employer);
            const r = appRouter();
            for (const [name, landsOn] of Object.entries(EMPLOYER_ONLY)) {
                await r.push({ name, params: name === 'candidate-match' ? { id: 5 } : {} });
                expect(r.currentRoute.value.name, name).toBe(landsOn);
            }
            await r.push({ name: 'candidate-match', params: { id: 'group / 9' }, query: { company_id: '12' } });
            expect(r.currentRoute.value.fullPath).toBe('/employer/jobs/group%20%2F%209/matches?company_id=12');
            await r.push('/employer/alerts');
            expect(r.currentRoute.value.name).toBe('employer.alerts');
        });

        it('sends a logged-in user away from login/register, honouring a safe redirect', async () => {
            loginAs(employer);
            // intentional change: the fallback is the user's own cabinet home (was /jobs)
            expect(await authGuard({ meta: { guestOnly: true }, fullPath: '/login', query: {} })).toBe('/employer');
            expect(await authGuard({ meta: { guestOnly: true }, fullPath: '/login', query: { redirect: '/employer/dashboard' } })).toBe('/employer/dashboard');
            expect(await authGuard({ meta: { guestOnly: true }, fullPath: '/register', query: { redirect: '//evil.example' } })).toBe('/employer');
        });

        it('a guest can open login and register', async () => {
            loginAs(null);
            const r = appRouter();
            await r.push('/login');
            expect(r.currentRoute.value.name).toBe('login');
            await r.push('/register');
            expect(r.currentRoute.value.name).toBe('register');
            await r.push('/chat');
            expect(r.currentRoute.value.fullPath).toBe('/login?redirect=/chat');
        });

        it('uses the user the store already knows', async () => {
            useAuthStore().setUser({ ...employer });
            expect(await authGuard({ meta: { role: 'employer' }, fullPath: '/employer/alerts', query: {} })).toBe(true);
            expect(api.get).not.toHaveBeenCalled();
        });
    });

    it('scrolls to the top on navigation and restores the saved position on back/forward', () => {
        const from = router.resolve('/jobs');
        expect(scrollBehavior(router.resolve('/companies'), from, null)).toEqual({ top: 0 });
        expect(scrollBehavior(router.resolve('/jobs/position?action=apply'), from, null)).toBe(false);
        expect(scrollBehavior(router.resolve('/jobs/position?action=report'), from, null)).toBe(false);
        expect(scrollBehavior(router.resolve('/jobs/position?action=unknown'), from, null)).toEqual({ top: 0 });
        expect(scrollBehavior(router.resolve('/faq'), from, null)).toEqual({ top: 0 });
        expect(scrollBehavior(router.resolve('/jobs?advanced=1'), from, null)).toBe(false);
        expect(scrollBehavior(router.resolve('/companies'), from, { left: 0, top: 300 })).toEqual({ left: 0, top: 300 });
    });

    it('regression: login only redirects to paths on this site', () => {
        expect(safeRedirect('/profile')).toBe('/profile');
        expect(safeRedirect('/jobs/a?b=1#c')).toBe('/jobs/a?b=1#c');
        expect(safeRedirect(undefined)).toBe('/jobs');
        expect(safeRedirect(['/x'])).toBe('/jobs');
        expect(safeRedirect('https://evil.example')).toBe('/jobs');
        expect(safeRedirect('//evil.example')).toBe('/jobs');
        expect(safeRedirect('/\\evil.example')).toBe('/jobs');
        expect(safeRedirect('', '/home')).toBe('/home');
    });
});
