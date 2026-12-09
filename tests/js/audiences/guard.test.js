import { describe, it, expect, vi } from 'vitest';
import api from '@/services/api';
import { authGuard, sweepFlash } from '@/router';
import { safeRedirect } from '@/router/redirect';
import { useFlashStore } from '@/stores/flash';
import { httpError } from '../helpers';
import { USERS, admin, candidate, employerUser, freshApp, visit, ADMIN_ABILITIES } from './helpers';

vi.mock('@/services/api', async (importOriginal) => ({
    ...(await importOriginal()),
    default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() },
}));

const NOT_AVAILABLE = 'That area is not available for your account';
const HOME = { candidate: '/candidate', employer: '/employer', admin: '/admin' };
// one page of each cabinet
const AREA = { candidate: '/candidate/profile', employer: '/employer/candidate-search', admin: '/admin/settings' };

describe('guard matrix: guest / candidate / employer / admin x a page of each cabinet', () => {
    it('a guest is sent to login with the page as ?redirect= (nothing is revealed about the cabinet)', async () => {
        for (const [cabinet, path] of Object.entries(AREA)) {
            const { fullPath, flash } = await visit(null, path);
            expect(fullPath, cabinet).toBe(`/login?redirect=${path}`);
            expect(flash, cabinet).toEqual([]);
        }
    });

    it.each(['candidate', 'employer', 'admin'])('a %s opens their own cabinet and is sent home, with a one-time notice, from the others', async (who) => {
        for (const [cabinet, path] of Object.entries(AREA)) {
            const result = await visit(USERS[who], path);
            if (cabinet === who) {
                expect(result.fullPath, `${who} -> ${cabinet}`).toBe(path);
                expect(result.flash).toEqual([]);
            } else {
                expect(result.fullPath, `${who} -> ${cabinet}`).toBe(HOME[who]);
                expect(result.flash, `${who} -> ${cabinet}`).toEqual([NOT_AVAILABLE]);
            }
        }
    });

    it('every cabinet home opens for its own users', async () => {
        for (const who of ['candidate', 'employer', 'admin']) {
            expect((await visit(USERS[who], HOME[who])).fullPath).toBe(HOME[who]);
        }
    });

    it('public pages open for everybody, and never show the notice', async () => {
        for (const who of ['guest', 'candidate', 'employer', 'admin']) {
            for (const path of ['/', '/jobs', '/about', '/contact', '/jobs/some-job']) {
                const result = await visit(USERS[who], path);
                expect(result.fullPath, `${who} ${path}`).toBe(path);
                expect(result.flash).toEqual([]);
            }
        }
    });

    it('an unknown path under a cabinet is the not-found page, not a crash', async () => {
        expect((await visit(admin, '/admin/no-such-page')).name).toBe('not-found');
    });

    it('a user without a known cabinet is sent to the job list from any cabinet area', async () => {
        const stray = { id: 9, name: 'Stray', email: 's@example.com', role: 'wizard' };
        for (const path of Object.values(AREA)) {
            const result = await visit(stray, path);
            expect(result.fullPath).toBe('/jobs');
        }
    });
});

describe('abilities (admin)', () => {
    it('an admin without an ability is sent to the dashboard, with the notice, and there is no loop', async () => {
        const limited = { ...admin, abilities: ['admin.users'] };
        expect(await visit(limited, '/admin/users')).toMatchObject({ fullPath: '/admin/users', flash: [] });
        expect(await visit(limited, '/admin/audit-log')).toEqual({ fullPath: '/admin', name: 'admin.dashboard', flash: [NOT_AVAILABLE] });
        expect(await visit(limited, '/admin/monitoring')).toMatchObject({ fullPath: '/admin' });
    });

    it('an admin with no abilities can open the landing route and is redirected away from settings', async () => {
        const none = { ...admin, abilities: [] };
        expect(await visit(none, '/admin')).toMatchObject({ fullPath: '/admin', flash: [] });
        expect(await visit(none, '/admin/settings')).toMatchObject({ fullPath: '/admin' });
        expect(await visit(none, '/admin/users')).toMatchObject({ fullPath: '/admin' });
        // a server that has not shipped `abilities` yet grants nothing either
        const { abilities, ...without } = admin;
        expect(await visit(without, '/admin/users')).toMatchObject({ fullPath: '/admin' });
    });

    it('an admin with every ability opens every admin page', async () => {
        const { router } = freshApp(admin);
        for (const record of router.getRoutes().filter((r) => r.path.startsWith('/admin/') && !r.path.includes(':'))) {
            await router.push(record.path);
            expect(router.currentRoute.value.fullPath, record.path).toBe(record.path);
        }
        expect(ADMIN_ABILITIES).toContain('admin.settings');
    });
});

describe('guestOnly pages (login, register)', () => {
    it('a guest opens them', async () => {
        for (const path of ['/login', '/register']) expect((await visit(null, path)).fullPath).toBe(path);
    });

    it.each(['candidate', 'employer', 'admin'])('a signed-in %s is sent to their own cabinet home', async (who) => {
        for (const path of ['/login', '/register']) expect((await visit(USERS[who], path)).fullPath, path).toBe(HOME[who]);
    });
});

describe('the ?redirect= parameter', () => {
    it('a signed-in user opening login with a redirect inside their own cabinet goes there', async () => {
        expect((await visit(employerUser, '/login?redirect=/employer/candidate-search')).fullPath).toBe('/employer/candidate-search');
        expect((await visit(candidate, '/login?redirect=/jobs/some-job')).fullPath).toBe('/jobs/some-job');
        expect((await visit(admin, '/register?redirect=/admin/settings')).fullPath).toBe('/admin/settings');
    });

    it.each([
        ['candidate', '/admin/settings'],
        ['candidate', '/employer/jobs'],
        ['employer', '/admin'],
        ['employer', '/candidate/profile'],
        ['admin', '/employer/jobs/new'],
        ['admin', '/candidate'],
    ])('a %s whose redirect points into %s ends up at their own home', async (who, target) => {
        const result = await visit(USERS[who], `/login?redirect=${target}`);
        expect(result.fullPath).toBe(HOME[who]);
    });

    it('an open redirect is never followed (safeRedirect is unchanged)', async () => {
        for (const bad of ['//evil.example', 'https://evil.example', '/\\evil.example']) {
            const result = await visit(employerUser, `/login?redirect=${encodeURIComponent(bad)}`);
            expect(result.fullPath, bad).toBe('/employer');
        }
        expect(safeRedirect('//evil.example', '/employer')).toBe('/employer');
        expect(safeRedirect('/employer/jobs', '/employer')).toBe('/employer/jobs');
    });

    it('login then lands on the page the guest wanted, when it is theirs, and on their home when it is not', async () => {
        // the guest was sent to /login?redirect=/employer/jobs; after login the view pushes the redirect
        const { router, auth } = freshApp(null);
        await router.push('/employer/jobs');
        expect(router.currentRoute.value.fullPath).toBe('/login?redirect=/employer/jobs');
        auth.setUser({ ...employerUser });
        await router.push(safeRedirect(router.currentRoute.value.query.redirect, auth.homePath));
        expect(router.currentRoute.value.fullPath).toBe('/employer/jobs');

        const other = freshApp(null);
        await other.router.push('/employer/jobs');
        other.auth.setUser({ ...candidate });
        await other.router.push(safeRedirect(other.router.currentRoute.value.query.redirect, other.auth.homePath));
        expect(other.router.currentRoute.value.fullPath).toBe('/candidate');
        expect(other.flash.items.map((i) => i.message)).toEqual([NOT_AVAILABLE]);
    });
});

describe('legacy URLs go to the signed-in user\'s own cabinet', () => {
    const MATRIX = [
        // path, candidate, employer, admin
        ['/profile', '/candidate/profile', '/employer/company', '/admin/settings'],
        ['/chat', '/candidate/messages', '/employer/messages', '/admin'],
        ['/employer/dashboard', null, '/employer/jobs', null],
        ['/employer/search', null, '/employer/candidate-search', null],
        ['/jobs/create', null, '/employer/jobs/new', null],
        ['/jobs/7/match', null, '/employer/jobs/7/matches', null],
    ];

    it.each(MATRIX)('%s', async (path, forCandidate, forEmployer, forAdmin) => {
        const expectations = { candidate: forCandidate, employer: forEmployer, admin: forAdmin };
        for (const [who, target] of Object.entries(expectations)) {
            const result = await visit(USERS[who], path);
            if (target) {
                expect(result.fullPath, `${who} ${path}`).toBe(target);
                expect(result.flash).toEqual([]);
            } else {
                // an employer-only page for somebody else: their own home, with the notice
                expect(result.fullPath, `${who} ${path}`).toBe(HOME[who]);
                expect(result.flash).toEqual([NOT_AVAILABLE]);
            }
        }
        // a guest is asked to sign in first, and the old URL is what they come back to
        expect((await visit(null, path)).fullPath).toBe(`/login?redirect=${path}`);
    });

    it('keeps the query string and the hash (the chat page uses ?id=)', async () => {
        expect((await visit(candidate, '/chat?id=5')).fullPath).toBe('/candidate/messages?id=5');
        expect((await visit(employerUser, '/chat?id=12&x=y')).fullPath).toBe('/employer/messages?id=12&x=y');
        expect((await visit(employerUser, '/jobs/3/match?tab=skills#top')).fullPath).toBe('/employer/jobs/3/matches?tab=skills#top');
    });

    it('the old route names still push to the old paths (legacy views use them) and end up in the right cabinet', async () => {
        const { router } = freshApp(employerUser);
        await router.push({ name: 'chat', query: { id: 77 } });
        expect(router.currentRoute.value.fullPath).toBe('/employer/messages?id=77');
        await router.push({ name: 'candidate-match', params: { id: 9 } });
        expect(router.currentRoute.value.fullPath).toBe('/employer/jobs/9/matches');
        await router.push({ name: 'job-create' });
        expect(router.currentRoute.value.fullPath).toBe('/employer/jobs/new');
        await router.push({ name: 'profile' });
        expect(router.currentRoute.value.fullPath).toBe('/employer/company');
    });

    it('never 404s: every legacy path is a known route', async () => {
        for (const [path] of MATRIX) {
            for (const who of Object.keys(USERS)) {
                expect((await visit(USERS[who], path)).name, `${who} ${path}`).not.toBe('not-found');
            }
        }
    });
});

describe('who is asked about the user, and when', () => {
    it('asks /api/user once for a visitor with no state, then guards with the answer', async () => {
        api.get.mockResolvedValue({ data: { ...employerUser } });
        const { router, auth } = freshApp(undefined);
        auth.loaded = false;
        auth.user = null;
        auth.isAuthenticated = false;
        await router.push('/employer');
        await router.push('/employer/jobs');
        expect(api.get).toHaveBeenCalledTimes(1);
        expect(router.currentRoute.value.fullPath).toBe('/employer/jobs');
    });

    it('a blocked account (403 from /api/user) is a guest again', async () => {
        vi.spyOn(console, 'error').mockImplementation(() => {});
        api.get.mockRejectedValue(httpError(403, { message: 'This account is suspended.' }));
        const { router, auth } = freshApp(undefined);
        auth.loaded = false;
        await router.push('/candidate');
        expect(router.currentRoute.value.fullPath).toBe('/login?redirect=/candidate');
        expect(console.error).not.toHaveBeenCalled();
    });

    it('authGuard still answers plain route-like objects (meta.role, meta.cabinet)', async () => {
        freshApp(employerUser);
        expect(await authGuard({ meta: { role: 'employer' }, fullPath: '/x', query: {} })).toBe(true);
        expect(await authGuard({ meta: { role: 'seeker' }, fullPath: '/x', query: {} })).toBe('/employer');
        expect(await authGuard({ meta: { cabinet: 'employer' }, fullPath: '/x', query: {} })).toBe(true);
        expect(await authGuard({ meta: { cabinet: 'admin' }, fullPath: '/x', query: {} })).toBe('/employer');
    });
});

describe('the one-time notice', () => {
    it('shows through one more navigation, then goes (and a failed navigation does not eat it)', async () => {
        const { router, flash } = freshApp(candidate);
        await router.push('/admin');
        expect(router.currentRoute.value.fullPath).toBe('/candidate');
        expect(flash.items.map((i) => i.message)).toEqual([NOT_AVAILABLE]);

        // a navigation that did not happen (same page again) leaves it alone
        await router.push('/candidate');
        expect(flash.items).toHaveLength(1);
        sweepFlash({}, {}, new Error('aborted'));
        expect(flash.items).toHaveLength(1);

        await router.push('/candidate/profile');
        expect(flash.items).toEqual([]);
    });

    it('the same refusal twice shows one notice', async () => {
        const { router, flash } = freshApp(candidate);
        await router.push('/admin');
        await router.push('/employer');
        expect(flash.items).toHaveLength(1);
    });

    it('can be pushed and dismissed like any flash message', () => {
        freshApp(candidate);
        const store = useFlashStore();
        const id = store.push('Saved', 'success');
        expect(store.items).toMatchObject([{ id, type: 'success', message: 'Saved' }]);
        store.dismiss(id);
        expect(store.items).toEqual([]);
    });
});
