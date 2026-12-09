import { describe, it, expect, vi, beforeEach } from 'vitest';
import { createPinia, setActivePinia } from 'pinia';
import { createRouter, createMemoryHistory } from 'vue-router';
import router, { routes, authGuard, scrollBehavior } from '@/router';
import { safeRedirect } from '@/router/redirect';
import { useAuthStore } from '@/stores/auth';
import api from '@/services/api';
import { httpError, seeker, employer } from './helpers';

vi.mock('@/services/api', async (importOriginal) => ({
    ...(await importOriginal()),
    default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() },
}));

const EMPLOYER_ONLY = ['employer-dashboard', 'candidate-search', 'resume-alerts', 'candidate-match', 'job-create'];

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

    it('marks every employer-only page with meta.role and the account pages with requiresAuth', () => {
        const byName = Object.fromEntries(routes.map((r) => [r.name, r]));
        for (const name of EMPLOYER_ONLY) expect(byName[name].meta).toMatchObject({ role: 'employer' });
        expect(byName.profile.meta).toEqual({ requiresAuth: true });
        expect(byName.chat.meta).toEqual({ requiresAuth: true });
        expect(byName.login.meta).toEqual({ guestOnly: true });
        expect(byName.register.meta).toEqual({ guestOnly: true });
        expect(byName['job-details'].meta).toBeUndefined();
    });

    it('resolves every lazily loaded page to a component', async () => {
        const lazy = routes.filter((r) => typeof r.component === 'function');
        expect(lazy.length).toBeGreaterThanOrEqual(14);
        for (const route of lazy) {
            const mod = await route.component();
            expect(mod.default, route.name).toBeTruthy();
            expect(typeof mod.default.setup === 'function' || typeof mod.default.render === 'function', route.name).toBe(true);
        }
    });

    it('the app router uses the same routes and the auth guard', () => {
        expect(router.getRoutes().map((r) => r.name).sort()).toEqual(routes.map((r) => r.name).sort());
        expect(router.options.scrollBehavior).toBe(scrollBehavior);
        expect(router.resolve('/jobs/senior-dev').name).toBe('job-details');
        expect(router.resolve('/jobs/create').name).toBe('job-create');
        expect(router.resolve('/jobs/5/match').name).toBe('candidate-match');
    });

    it('regression: unknown paths render the not-found page', async () => {
        expect(router.resolve('/updates').name).toBe('not-found');
        expect(router.resolve('/no/such/page').name).toBe('not-found');
        const notFound = routes.find((r) => r.name === 'not-found');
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
            for (const name of EMPLOYER_ONLY) {
                await r.push({ name, params: { id: 5 } });
                expect(r.currentRoute.value.name, name).toBe('jobs');
            }
            // pages for any logged-in user still open
            await r.push('/profile');
            expect(r.currentRoute.value.name).toBe('profile');
            await r.push('/chat');
            expect(r.currentRoute.value.name).toBe('chat');
        });

        it('lets an employer open the employer pages', async () => {
            loginAs(employer);
            const r = appRouter();
            for (const name of EMPLOYER_ONLY) {
                await r.push({ name, params: { id: 5 } });
                expect(r.currentRoute.value.name).toBe(name);
            }
        });

        it('sends a logged-in user away from login/register, honouring a safe redirect', async () => {
            loginAs(employer);
            expect(await authGuard({ meta: { guestOnly: true }, fullPath: '/login', query: {} })).toBe('/jobs');
            expect(await authGuard({ meta: { guestOnly: true }, fullPath: '/login', query: { redirect: '/employer/dashboard' } })).toBe('/employer/dashboard');
            expect(await authGuard({ meta: { guestOnly: true }, fullPath: '/register', query: { redirect: '//evil.example' } })).toBe('/jobs');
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
        expect(scrollBehavior({}, {}, null)).toEqual({ top: 0 });
        expect(scrollBehavior({}, {}, { left: 0, top: 300 })).toEqual({ left: 0, top: 300 });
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
