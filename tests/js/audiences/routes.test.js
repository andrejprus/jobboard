import { beforeEach, describe, it, expect, vi } from 'vitest';
import fs from 'node:fs';
import path from 'node:path';
import { routes } from '@/router';
import { adminRoutes } from '@/modules/admin/routes';
import { candidateRoutes } from '@/modules/candidate/routes';
import { employerRoutes } from '@/modules/employer/routes';
import { CABINETS, CABINET_LABEL_KEYS } from '@/modules/audiences';
import { navSections as adminNav } from '@/modules/admin/nav';
import { navSections as candidateNav } from '@/modules/candidate/nav';
import { navSections as employerNav } from '@/modules/employer/nav';
import { copy as adminCopy } from '@/localization/cabinets/admin';
import { copy as candidateCopy } from '@/localization/cabinets/candidate';
import { copy as employerCopy } from '@/localization/cabinets/employer';
import { specifiersOf } from './scan';
import { USERS, appRouter, freshApp, mountApp, mockWorkspaceReads } from './helpers';

vi.mock('@/api/client', async (importOriginal) => ({
    ...(await importOriginal()),
    default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), patch: vi.fn(), delete: vi.fn() },
}));

beforeEach(() => mockWorkspaceReads(USERS.candidate));

const ROOT = path.resolve(import.meta.dirname, '..', '..', '..');
const JS = path.join(ROOT, 'resources/js');

const MODULES = {
    admin: { routes: adminRoutes, nav: adminNav, copy: adminCopy, layout: 'AdminLayout.vue', user: 'admin' },
    candidate: { routes: candidateRoutes, nav: candidateNav, copy: candidateCopy, layout: 'CandidateLayout.vue', user: 'candidate' },
    employer: { routes: employerRoutes, nav: employerNav, copy: employerCopy, layout: 'EmployerLayout.vue', user: 'employer' },
};

const flat = (list) => list.flatMap((r) => [r, ...flat(r.children ?? [])]);
const joinPath = (parent, child) => (child === '' ? parent : `${parent}/${child}`);
const resolveOnDisk = (specifier, routesFile) => (specifier.startsWith('@/') ? path.join(JS, specifier.slice(2)) : path.resolve(path.dirname(routesFile), specifier));

// the cabinet routes as { fullPath, record }
function cabinetPages(module) {
    const [root] = module.routes;
    return root.children.map((record) => ({ fullPath: joinPath(root.path, record.path), record }));
}

describe.each(Object.entries(MODULES))('%s route tree', (audience, module) => {
    const routesFile = path.join(JS, 'modules', audience, 'routes.js');
    const source = fs.readFileSync(routesFile, 'utf8');
    const [root] = module.routes;

    it('is one root route at /<audience> with the cabinet meta, a lazy layout and only children below it', () => {
        expect(module.routes).toHaveLength(1);
        expect(root.path).toBe(`/${audience}`);
        expect(root.meta).toEqual({ cabinet: audience, requiresAuth: true });
        expect(typeof root.component).toBe('function');
        expect(root.children.length).toBeGreaterThanOrEqual(10);
    });

    it('every route component is a lazy import() and every import path exists on disk', async () => {
        const records = flat(module.routes);
        const withComponent = records.filter((r) => r.component);
        // no eager component object anywhere in the tree
        for (const record of withComponent) expect(typeof record.component, record.name ?? record.path).toBe('function');
        // each of them is a literal `component: () => import('...')` in the file (so the check below sees every one)
        expect(source.match(/component:\s*\(\)\s*=>\s*import\(/g)?.length).toBe(withComponent.length);

        const specifiers = specifiersOf(source).filter((specifier) => specifier !== '@/generated/enums');
        expect(specifiers.length).toBe(withComponent.length);
        for (const specifier of specifiers) {
            const target = resolveOnDisk(specifier, routesFile);
            expect(fs.existsSync(target), `${specifier} -> ${path.relative(ROOT, target)}`).toBe(true);
        }
        // and the layout is this audience's own
        expect(specifiers).toContain(`@/components/layouts/${module.layout}`);

        // the imports really resolve to components
        for (const record of withComponent) {
            const loaded = await record.component();
            expect(loaded.default, record.name ?? record.path).toBeTruthy();
        }
    });

    it('every child has a unique name "<audience>.<page>" and is registered in the real router', () => {
        const names = root.children.map((r) => r.name);
        expect(names.every((n) => typeof n === 'string' && n.startsWith(`${audience}.`))).toBe(true);
        expect(new Set(names).size).toBe(names.length);
        const registered = new Set(appRouter().getRoutes().map((r) => r.name));
        for (const name of names) expect(registered.has(name), name).toBe(true);
    });

    it('every nav item points at a real page of this audience, with the same ability as the route', () => {
        const router = appRouter();
        const ids = [];
        for (const section of module.nav) {
            expect(section.items.length, section.id).toBeGreaterThan(0);
            for (const item of section.items) {
                ids.push(item.id);
                expect(['ready', 'planned'], item.id).toContain(item.status);
                expect(item.labelKey ?? item.label, item.id).toBeTruthy();
                expect(item.to.startsWith(`/${audience}`), item.id).toBe(true);
                const resolved = router.resolve(item.to);
                expect(resolved.name, item.id).toMatch(new RegExp(`^${audience}\\.`));
                expect(resolved.meta.ability, item.id).toBe(item.ability);
                // exact items are the audience root (the dashboard); nothing else is exact
                expect(!!item.exact, item.id).toBe(item.to === `/${audience}`);
            }
        }
        expect(new Set(ids).size).toBe(ids.length);
    });

    it('every page without a nav item says so (meta.detail) - so a page cannot be forgotten in the navigation', () => {
        const navTargets = new Set(module.nav.flatMap((s) => s.items.map((i) => i.to)));
        const missing = cabinetPages(module)
            .filter(({ fullPath, record }) => !navTargets.has(fullPath) && !record.meta?.detail)
            .map(({ fullPath }) => fullPath);
        expect(missing).toEqual([]);
        // detail pages are the ones with a parameter or a form
        for (const { record } of cabinetPages(module).filter(({ record }) => record.meta?.detail)) {
            expect(navTargets.has(`/${audience}/${record.path}`)).toBe(false);
        }
    });

    it('every ready navigation item renders a real view', () => {
        const pages = Object.fromEntries(cabinetPages(module).map(({ fullPath, record }) => [fullPath, record]));
        for (const item of module.nav.flatMap((s) => s.items).filter((i) => i.status === 'ready')) {
            const record = pages[item.to];
            expect(String(record.component), item.id).not.toContain('PlaceholderView');
        }
    });

    it('mounts the dashboard in the audience layout with a page heading', async () => {
        const { wrapper } = await mountApp({ path: `/${module.user}`, user: USERS[module.user] });
        expect(wrapper.findAll('main')).toHaveLength(1);
        expect(wrapper.find('main h1').exists()).toBe(true);
        expect(wrapper.find('[data-test="placeholder"]').exists()).toBe(false);
        wrapper.unmount();
    });
});

describe('the pages the brief names', () => {
    const tree = (audience) => Object.fromEntries(cabinetPages(MODULES[audience]).map(({ fullPath, record }) => [fullPath, record]));

    it('provides a translated name for every cabinet', () => {
        const localeDirectory = path.join(JS, 'localization', 'locales');
        for (const locale of fs.readdirSync(localeDirectory).filter((file) => file.endsWith('.json'))) {
            const messages = JSON.parse(fs.readFileSync(path.join(localeDirectory, locale), 'utf8'));
            for (const cabinet of CABINETS) {
                expect(messages[CABINET_LABEL_KEYS[cabinet]], `${locale}: ${cabinet}`).toBeTruthy();
            }
        }
    });

    it('loads the same workflows from their feature modules and shares messaging between cabinets', async () => {
        const viewOf = async (record) => (await record.component()).default;
        const candidate = tree('candidate');
        const employer = tree('employer');
        const chat = (await import('@/modules/messaging/pages/ChatView.vue')).default;
        expect(await viewOf(candidate['/candidate/profile'])).toBe((await import('@/modules/candidate-profile/pages/ProfileView.vue')).default);
        expect(await viewOf(candidate['/candidate/messages'])).toBe(chat);
        expect(await viewOf(employer['/employer/messages'])).toBe(chat);
        expect(await viewOf(employer['/employer/jobs/new'])).toBe((await import('@/modules/jobs/pages/JobFormView.vue')).default);
        expect(await viewOf(employer['/employer/jobs/:id/matches'])).toBe((await import('@/modules/recruitment/pages/CandidateMatch.vue')).default);
        expect(await viewOf(employer['/employer/candidate-search'])).toBe((await import('@/modules/recruitment/pages/CandidateSearch.vue')).default);
        expect(await viewOf(employer['/employer/alerts'])).toBe((await import('@/modules/resumes/pages/ResumeAlerts.vue')).default);
    });

    it('has the route paths of the target model', () => {
        const paths = (audience) => Object.keys(tree(audience)).map((p) => p.replace(`/${audience}`, '') || '').sort();
        expect(paths('admin')).toEqual(['', '/analytics', '/applications', '/audit-log', '/backup', '/candidates', '/companies', '/contact-messages', '/content', '/geography', '/jobs', '/languages', '/moderation', '/monitoring', '/references', '/settings', '/translation-dictionaries', '/translation-terminology', '/translations', '/users', '/verification'].sort());
        expect(paths('candidate')).toEqual(['', '/applications', '/favorites', '/interviews', '/jobs', '/messages', '/notifications', '/offers', '/onboarding', '/preferences', '/privacy', '/profile', '/recommendations', '/resumes', '/saved-searches', '/saved-searches/matches', '/settings', '/statistics'].sort());
        expect(paths('employer')).toEqual(expect.arrayContaining(['', '/alerts', '/analytics', '/calendar', '/candidate-search', '/candidates', '/company', '/jobs', '/jobs/:id/matches', '/jobs/new', '/messages', '/notifications', '/pipeline', '/reports', '/settings', '/tasks', '/talent-pool', '/team']));
    });

    it('"Find jobs" opens search in the candidate cabinet', async () => {
        const { router } = freshApp(USERS.candidate);
        await router.push('/candidate/jobs');
        expect(router.currentRoute.value.fullPath).toBe('/candidate/jobs');
        expect(router.currentRoute.value.name).toBe('candidate.jobs');
    });

    it('opens the offer inbox only with the candidate application ability', async () => {
        const { router } = freshApp(USERS.candidate);
        await router.push('/candidate/offers?offer_id=44');
        expect(router.currentRoute.value.fullPath).toBe('/candidate/offers?offer_id=44');

        const limited = freshApp({ ...USERS.candidate, abilities: [] }).router;
        await limited.push('/candidate/offers');
        expect(limited.currentRoute.value.fullPath).toBe('/candidate');
    });

    it('replaces incoming fragments before forwarding protected and legacy routes', async () => {
        const guest = freshApp(USERS.guest).router;
        await guest.push('/candidate/settings?section=privacy#old-settings');
        expect(guest.currentRoute.value.query.redirect).toBe('/candidate/settings?section=privacy');

        const candidate = freshApp(USERS.candidate).router;
        await candidate.push('/profile?section=skill#old-profile');
        expect(candidate.currentRoute.value.fullPath).toBe('/candidate/profile?section=skill');
    });

    it('the old route names resolve to the old paths, and the public routes are unchanged', () => {
        const router = appRouter();
        const named = (name, params) => router.resolve({ name, params }).fullPath;
        expect(named('chat')).toBe('/chat');
        expect(named('profile')).toBe('/profile');
        expect(named('employer-dashboard')).toBe('/employer/dashboard');
        expect(named('candidate-search')).toBe('/employer/search');
        expect(named('job-create')).toBe('/jobs/create');
        expect(named('candidate-match', { id: 3 })).toBe('/jobs/3/match');
        expect(named('job-details', { slug: 'a-b' })).toBe('/jobs/a-b');
        expect(named('jobs')).toBe('/jobs');
        // the one old name that had to go: its path is now the cabinet's alerts page
        expect(router.hasRoute('resume-alerts')).toBe(false);
        expect(named('employer.alerts')).toBe('/employer/alerts');
    });

    it('the public routes live under the public layout and the cabinets do not', () => {
        const publicRoot = routes.find((r) => r.path === '/');
        expect(publicRoot.children.map((r) => r.name)).toEqual(expect.arrayContaining(['home', 'jobs', 'job-details', 'companies', 'company-details', 'about', 'contact']));
        expect(publicRoot.children.some((r) => r.meta?.cabinet)).toBe(false);
        const router = appRouter();
        for (const pathname of ['/login', '/register']) {
            expect(String(router.resolve(pathname).matched[0].components.default)).toContain('AuthLayout');
        }
        expect(String(router.resolve('/missing-route').matched[0].components.default)).toContain('ErrorLayout');
        expect(routes.filter((r) => r.meta?.cabinet).map((r) => r.meta.cabinet).sort()).toEqual(['admin', 'candidate', 'employer']);
    });
});
