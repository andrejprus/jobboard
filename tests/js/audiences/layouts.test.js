import { afterEach, beforeEach, describe, it, expect, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import api from '@/api/client';
import AdminLayout from '@/components/layouts/AdminLayout.vue';
import CandidateLayout from '@/components/layouts/CandidateLayout.vue';
import EmployerLayout from '@/components/layouts/EmployerLayout.vue';
import { focusableIn } from '@/composables/useDisclosure';
import english from '@/localization/locales/en.json';
import { phpCatalogs, phpFrontendEntries } from '../../../tools/localization/catalogs.mjs';
import { seedInterfaceMessages } from '@/localization/messages';
import { navSections as adminNav } from '@/modules/admin/nav';
import { navSections as candidateNav } from '@/modules/candidate/nav';
import { navSections as employerNav } from '@/modules/employer/nav';
import { USERS, admin, freshApp, mountApp, flushPromises, mockWorkspaceReads } from './helpers';

vi.mock('@/api/client', async (importOriginal) => ({
    ...(await importOriginal()),
    default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), patch: vi.fn(), delete: vi.fn() },
}));

const messages = { ...english, ...Object.fromEntries(phpFrontendEntries(phpCatalogs(process.cwd(), true).catalogs.en)) };
beforeEach(() => {
    seedInterfaceMessages(messages);
    mockWorkspaceReads(USERS.candidate);
});
afterEach(() => vi.unstubAllEnvs());

const texts = (wrapper, selector) => wrapper.findAll(selector).map((el) => el.text());
const itemLabel = (item) => item.labelKey ? messages[item.labelKey] : item.label;
const labelsOf = (nav) => nav.flatMap((s) => s.items.filter(item => !item.hidden).map(itemLabel));
const readySectionsOf = (nav) => nav.filter((s) => (s.label || s.labelKey) && s.items.some((i) => !i.hidden && i.status === 'ready')).map(itemLabel);
const withoutEmployerOnboarding = (nav) => nav.map((section) => ({ ...section, items: section.items.filter((item) => item.id !== 'onboarding') }));
const readyLabelsOf = (nav) => nav.flatMap((s) => s.items.filter((i) => !i.hidden && i.status === 'ready').map(itemLabel));
const keydown = (key, init = {}) => document.dispatchEvent(new KeyboardEvent('keydown', { key, bubbles: true, ...init }));

// mount one layout directly (with slots) at a path of its cabinet
async function mountLayout(Layout, { path, user, slots, attachTo } = {}) {
    const ctx = freshApp(user);
    await ctx.router.push(path);
    await ctx.router.isReady();
    const wrapper = mount(Layout, { slots, attachTo, global: { plugins: ctx.plugins } });
    await flushPromises();
    return { wrapper, ...ctx };
}

describe('test environment', () => {
    it('runs in development mode by default, so "planned" items are on show; production is stubbed per test', () => {
        expect(import.meta.env.DEV).toBe(true);
        vi.stubEnv('DEV', false);
        expect(import.meta.env.DEV).toBe(false);
    });
});

describe('AdminLayout', () => {
    const open = (path = '/admin', user = admin, extra = {}) => mountApp({ path, user, ...extra });

    it('renders the grouped sections of nav.js in a sidebar (development: everything, with "Soon" on planned items)', async () => {
        const { wrapper } = await open();
        expect(texts(wrapper, '[data-test="admin-sidebar"] [data-section] h2')).toEqual(['Overview', 'Control', 'Quality & Trust', 'Languages and translations', 'Insight & Security', 'Platform']);
        expect(texts(wrapper, '[data-test="admin-sidebar"] nav a[data-item]').map((t) => t.replace('Soon', '').trim())).toEqual(labelsOf(adminNav));
        expect(wrapper.find('[data-item="avatar-media"]').exists()).toBe(false);
        // planned items carry the badge, ready ones do not
        const soon = wrapper.findAll('[data-test="soon-badge"]');
        expect(soon.length).toBe(adminNav.flatMap((s) => s.items).filter((i) => i.status === 'planned').length);
        expect(wrapper.find('[data-item="dashboard"]').text()).not.toContain('Soon');
        expect(wrapper.find('[data-item="users"]').exists()).toBe(true);
    });

    it('production builds hide planned items, and sections left empty', async () => {
        vi.stubEnv('DEV', false);
        const { wrapper } = await open();
        expect(texts(wrapper, '[data-test="admin-sidebar"] [data-section] h2')).toEqual(readySectionsOf(adminNav));
        expect(texts(wrapper, '[data-test="admin-sidebar"] nav a[data-item]')).toEqual(readyLabelsOf(adminNav));
        expect(wrapper.find('[data-test="soon-badge"]').exists()).toBe(false);
    });

    it('shows only the items the admin\'s abilities allow', async () => {
        const limited = { ...admin, abilities: ['admin.users', 'admin.audit'] };
        const { wrapper } = await open('/admin', limited);
        expect(texts(wrapper, 'nav a[data-item]').map((t) => t.replace('Soon', '').trim())).toEqual(adminNav.flatMap((section) => section.items).filter((item) => !item.ability || limited.abilities.includes(item.ability)).map(itemLabel));
        expect(texts(wrapper, '[data-section] h2')).toEqual(adminNav.filter((section) => section.labelKey && section.items.some((item) => !item.ability || limited.abilities.includes(item.ability))).map(itemLabel));
    });

    it('marks exactly the current page with aria-current (the dashboard only on its own path)', async () => {
        const dashboard = await open('/admin');
        expect(dashboard.wrapper.findAll('[data-item][aria-current]').map((a) => a.attributes('data-item'))).toEqual(['dashboard']);
        expect(dashboard.wrapper.find('[aria-current]').attributes('aria-current')).toBe('page');

        const users = await open('/admin/users');
        expect(users.wrapper.findAll('[data-item][aria-current]').map((a) => a.attributes('data-item'))).toEqual(['users']);

        await users.router.push('/admin/audit-log');
        await flushPromises();
        expect(users.wrapper.findAll('[data-item][aria-current]').map((a) => a.attributes('data-item'))).toEqual(['audit-log']);
    });

    it('groups the translation workspace and shows only permitted localization destinations', async () => {
        const { wrapper } = await open('/admin/users', { ...admin, abilities: ['admin.users', 'translations.view'] });
        const section = wrapper.get('[data-section="localization"]');
        expect(section.get('h2').text()).toBe('Languages and translations');
        expect(section.findAll('[data-item]').map((item) => item.attributes('data-item'))).toEqual(['translations', 'translation-dictionaries', 'translation-terminology']);
        expect(section.get('[data-item="translations"]').attributes('href')).toBe('/admin/translations');
    });

    it('has one skip link, one main#main, shared navigation, a back-to-site link and a flash area', async () => {
        const { wrapper } = await open('/admin/settings');
        expect(wrapper.findAll('a[data-test="skip-link"][href="#main"]')).toHaveLength(1);
        expect(wrapper.findAll('main')).toHaveLength(1);
        expect(wrapper.find('main').attributes('id')).toBe('main');
        expect(wrapper.find('footer.site-footer').exists()).toBe(false);
        expect(wrapper.findAll('header[data-test="site-header"]')).toHaveLength(1);
        expect(wrapper.find('[data-test="back-to-site"]').attributes('href')).toBe('/');
        expect(wrapper.find('[data-test="flash-notice"]').exists()).toBe(true);
        expect(wrapper.find('main h1').exists()).toBe(true);
    });

    it('uses the owner permission for creating accounts even with an obsolete session marker', async () => {
        document.cookie = 'jobboard_demo=1; Path=/';
        try {
            const owner = { ...admin, abilities: [...admin.abilities, 'admin.users.roles'] };
            const { wrapper } = await open('/admin/users', owner);
            expect(wrapper.find('[data-test="admin-preview-notice"]').exists()).toBe(false);
            expect(wrapper.get('main').text()).toContain(messages['admin.ui.add-entry']);
            const limited = await open('/admin/users', admin);
            expect(limited.wrapper.get('main').text()).not.toContain(messages['admin.ui.add-entry']);
        } finally {
            document.cookie = 'jobboard_demo=; Path=/; Max-Age=0';
        }
    });

    it('shows the public footer only outside the admin workspace during the same session', async () => {
        const { wrapper, router } = await open('/admin/users');
        expect(wrapper.find('.admin-shell').exists()).toBe(true);
        expect(wrapper.find('footer.site-footer').exists()).toBe(false);

        await router.push({ name: 'changelog' });
        await flushPromises();
        expect(wrapper.findAll('footer.site-footer')).toHaveLength(1);

        await router.push({ name: 'admin.dashboard' });
        await flushPromises();
        expect(wrapper.find('.admin-shell').exists()).toBe(true);
        expect(wrapper.find('footer.site-footer').exists()).toBe(false);
    });

    it('the skip link moves focus to the main area without changing the URL', async () => {
        const { wrapper, router } = await open('/admin/settings', admin, { attachTo: document.body });
        await wrapper.find('[data-test="skip-link"]').trigger('click');
        expect(document.activeElement).toBe(wrapper.find('main').element);
        expect(router.currentRoute.value.fullPath).toBe('/admin/settings');
    });

    it('user menu: a button that toggles, closes on Escape (focus back on the button) and on an outside press', async () => {
        const { wrapper } = await open('/admin', admin, { attachTo: document.body });
        const toggle = wrapper.find('[data-test="user-menu-toggle"]');
        expect(toggle.attributes('aria-expanded')).toBe('false');
        expect(wrapper.find('[data-test="user-menu"]').exists()).toBe(false);

        await toggle.trigger('click');
        expect(toggle.attributes('aria-expanded')).toBe('true');
        expect(toggle.attributes('aria-controls')).toBe(wrapper.find('[data-test="user-menu"]').attributes('id'));
        expect(wrapper.find('[data-test="user-menu"]').text()).toContain('ada@example.com');

        wrapper.find('[data-test="logout"]').element.focus();
        keydown('Escape');
        await flushPromises();
        expect(wrapper.find('[data-test="user-menu"]').exists()).toBe(false);
        expect(toggle.attributes('aria-expanded')).toBe('false');
        expect(document.activeElement).toBe(toggle.element);

        await toggle.trigger('click');
        document.body.dispatchEvent(new MouseEvent('pointerdown', { bubbles: true }));
        await flushPromises();
        expect(wrapper.find('[data-test="user-menu"]').exists()).toBe(false);

        // pressing inside the menu does not close it
        await toggle.trigger('click');
        wrapper.find('[data-test="user-menu"]').element.dispatchEvent(new MouseEvent('pointerdown', { bubbles: true }));
        await flushPromises();
        expect(wrapper.find('[data-test="user-menu"]').exists()).toBe(true);
    });

    it('logs out from the menu and goes to the public site', async () => {
        api.post.mockResolvedValue({ data: {} });
        const { wrapper, router, auth } = await open('/admin');
        await wrapper.find('[data-test="user-menu-toggle"]').trigger('click');
        await wrapper.find('[data-test="logout"]').trigger('click');
        await vi.waitFor(() => expect(router.currentRoute.value.fullPath).toBe('/'));
        expect(api.post).toHaveBeenCalledWith('/v1/auth/logout');
        expect(auth.isAuthenticated).toBe(false);
    });

    describe('mobile drawer', () => {
        it('is closed by default (no dialog role), opens as a modal dialog that takes the focus', async () => {
            const { wrapper } = await open('/admin', admin, { attachTo: document.body });
            const sidebar = wrapper.find('[data-test="admin-sidebar"]');
            const toggle = wrapper.find('[data-test="drawer-toggle"]');
            expect(sidebar.attributes('role')).toBeUndefined();
            expect(sidebar.classes()).toContain('invisible');
            expect(toggle.attributes('aria-expanded')).toBe('false');
            expect(toggle.attributes('aria-controls')).toBe('admin-sidebar');

            await toggle.trigger('click');
            await flushPromises();
            expect(sidebar.attributes('role')).toBe('dialog');
            expect(sidebar.attributes('aria-modal')).toBe('true');
            expect(sidebar.attributes('aria-label')).toBe('Admin navigation');
            expect(sidebar.classes()).not.toContain('invisible');
            expect(toggle.attributes('aria-expanded')).toBe('true');
            expect(sidebar.element.contains(document.activeElement)).toBe(true);
            expect(wrapper.find('[data-test="drawer-backdrop"]').exists()).toBe(true);
        });

        it('keeps Tab inside while open, closes on Escape and gives the focus back to the button', async () => {
            const { wrapper } = await open('/admin', admin, { attachTo: document.body });
            const toggle = wrapper.find('[data-test="drawer-toggle"]');
            await toggle.trigger('click');
            await flushPromises();

            const items = focusableIn(wrapper.find('[data-test="admin-sidebar"]').element);
            expect(items.length).toBeGreaterThan(5);
            items.at(-1).focus();
            keydown('Tab');
            expect(document.activeElement).toBe(items[0]);
            keydown('Tab', { shiftKey: true });
            expect(document.activeElement).toBe(items.at(-1));

            keydown('Escape');
            await flushPromises();
            expect(wrapper.find('[data-test="admin-sidebar"]').attributes('role')).toBeUndefined();
            expect(document.activeElement).toBe(toggle.element);
        });

        it('closes from the close button, the backdrop and when a link was followed (focus goes to the page)', async () => {
            const { wrapper, router } = await open('/admin', admin, { attachTo: document.body });
            const sidebar = () => wrapper.find('[data-test="admin-sidebar"]');
            const toggle = wrapper.find('[data-test="drawer-toggle"]');

            await toggle.trigger('click');
            await wrapper.find('[data-test="drawer-close"]').trigger('click');
            expect(sidebar().attributes('role')).toBeUndefined();
            expect(document.activeElement).toBe(toggle.element);

            await toggle.trigger('click');
            await wrapper.find('[data-test="drawer-backdrop"]').trigger('click');
            expect(sidebar().attributes('role')).toBeUndefined();

            await toggle.trigger('click');
            await wrapper.find('[data-item="settings"]').trigger('click');
            await flushPromises();
            expect(router.currentRoute.value.fullPath).toBe('/admin/settings');
            expect(sidebar().attributes('role')).toBeUndefined();
            expect(document.activeElement).toBe(wrapper.find('main').element);
        });
    });

    it('has slots for the environment badge and the system status pill in the top bar', async () => {
        const { wrapper: empty } = await mountLayout(AdminLayout, { path: '/admin', user: admin });
        expect(empty.find('[data-slot="environment"]').exists()).toBe(false);
        const { wrapper } = await mountLayout(AdminLayout, {
            path: '/admin',
            user: admin,
            slots: { environment: '<span data-test="env">Staging</span>', 'system-status': '<span data-test="status">All systems normal</span>' },
        });
        expect(wrapper.find('.admin-topbar [data-slot="environment"] [data-test="env"]').text()).toBe('Staging');
        expect(wrapper.find('.admin-topbar [data-slot="system-status"] [data-test="status"]').text()).toBe('All systems normal');
    });
});

describe('EmployerLayout', () => {
    const open = async (path = '/employer', user = USERS.employer, extra = {}) => {
        mockWorkspaceReads(user);
        const result = await mountApp({ path, user, ...extra });
        await vi.dynamicImportSettled();
        await flushPromises();
        return result;
    };

    it('renders the hiring sections of nav.js in a light sidebar (development: everything)', async () => {
        const { wrapper } = await open();
        expect(texts(wrapper, '[data-test="employer-sidebar"] [data-section] h2')).toEqual(['Hiring', 'Messages', 'Company', 'Insights', 'Settings']);
        expect(texts(wrapper, '[data-test="employer-sidebar"] a[data-item]').map((t) => t.replace('Soon', '').trim())).toEqual(labelsOf(withoutEmployerOnboarding(employerNav)));
        // the hiring group is the one the brief names
        const hiring = wrapper.find('[data-section="hiring"]');
        expect(hiring.findAll('a[data-item]').map((a) => a.text().replace('Soon', '').trim()).slice(0, 3)).toEqual(['Jobs', 'Candidate search', 'Recommended candidates']);
    });

    it('production builds show only the ready items', async () => {
        vi.stubEnv('DEV', false);
        const { wrapper } = await open();
        expect(texts(wrapper, '[data-section] h2')).toEqual(readySectionsOf(employerNav));
        expect(texts(wrapper, 'a[data-item]')).toEqual(readyLabelsOf(withoutEmployerOnboarding(employerNav)));
    });

    it('marks the current page with aria-current; the jobs item also covers its forms and detail pages', async () => {
        const jobs = await open('/employer/jobs');
        expect(jobs.wrapper.findAll('[data-item][aria-current]').map((a) => a.attributes('data-item'))).toEqual(['jobs']);
        for (const path of ['/employer/jobs/new', '/employer/jobs/5/matches']) {
            await jobs.router.push(path);
            await flushPromises();
            expect(jobs.wrapper.findAll('[data-item][aria-current]').map((a) => a.attributes('data-item')), path).toEqual(['jobs']);
        }
        const home = await open('/employer');
        expect(home.wrapper.findAll('[data-item][aria-current]').map((a) => a.attributes('data-item'))).toEqual(['dashboard']);
    });

    it('keeps Applications active when a recruiter opens an application', async () => {
        const { wrapper } = await open('/employer/applications/5');
        expect(wrapper.get('[data-test="employer-sidebar"] a[aria-current="page"]').attributes('data-item')).toBe('candidates');
    });

    it('does not offer publishing or company-only shortcuts when membership cannot be confirmed', async () => {
        const { wrapper } = await open('/employer', { ...USERS.employer, company: null });
        expect(wrapper.find('[data-test="post-job"]').exists()).toBe(false);
        expect(wrapper.find('[data-test="employer-sidebar"] a[data-item="jobs"]').exists()).toBe(false);
    });

    it('has a skip link, one main#main, shared navigation, back-to-site, a flash area and a user menu', async () => {
        const { wrapper } = await open('/employer/settings', USERS.employer, { attachTo: document.body });
        expect(wrapper.findAll('a[data-test="skip-link"][href="#main"]')).toHaveLength(1);
        expect(wrapper.findAll('main')).toHaveLength(1);
        expect(wrapper.findAll('footer.site-footer')).toHaveLength(1);
        expect(wrapper.findAll('header[data-test="site-header"]')).toHaveLength(1);
        expect(wrapper.find('[data-test="back-to-site"]').attributes('href')).toBe('/');
        expect(wrapper.find('[data-test="flash-notice"]').exists()).toBe(true);

        const toggle = wrapper.find('[data-test="user-menu-toggle"]');
        await toggle.trigger('click');
        expect(toggle.attributes('aria-expanded')).toBe('true');
        keydown('Escape');
        await flushPromises();
        expect(wrapper.find('[data-test="user-menu"]').exists()).toBe(false);
        expect(document.activeElement).toBe(toggle.element);
    });

    it('shows the company name and a primary "Post a job" button, and has an unread-messages badge slot', async () => {
        const { wrapper } = await open('/employer');
        expect(wrapper.find('[data-slot="company-name"]').text()).toBe('Acme Corp');
        const cta = wrapper.find('[data-test="post-job"]');
        expect(cta.text()).toBe('Post a job');
        expect(cta.attributes('href')).toBe('/employer/jobs/new');
        expect(cta.classes()).toContain('employer-cta');

        const { wrapper: custom } = await mountLayout(EmployerLayout, {
            path: '/employer',
            user: { ...USERS.employer, company: null },
            slots: { 'company-name': '<b data-test="co">Globex</b>', 'unread-messages': '<span data-test="badge">3</span>' },
        });
        expect(custom.find('[data-slot="company-name"] [data-test="co"]').text()).toBe('Globex');
        expect(custom.find('[data-test="messages-shortcut"] [data-slot="unread-messages"] [data-test="badge"]').text()).toBe('3');
        expect(custom.find('[data-test="messages-shortcut"]').attributes('href')).toBe('/employer/messages');

        const { wrapper: noCompany } = await open('/employer', { ...USERS.employer, company: null });
        expect(noCompany.find('[data-slot="company-name"]').text()).toBe('Your company');
    });

    it('opens the mobile navigation as a dialog and closes it when the path changes', async () => {
        const { wrapper, router } = await open('/employer', USERS.employer, { attachTo: document.body });
        const toggle = wrapper.find('[data-test="panel-toggle"]');
        const sidebar = wrapper.find('[data-test="employer-sidebar"]');
        expect(toggle.attributes('aria-expanded')).toBe('false');
        expect(sidebar.classes()).toContain('hidden');
        await toggle.trigger('click');
        expect(toggle.attributes('aria-expanded')).toBe('true');
        expect(document.querySelector('dialog [data-item="jobs"]')).not.toBeNull();
        expect(sidebar.classes()).toContain('hidden');
        await router.push('/employer/calendar');
        await flushPromises();
        expect(toggle.attributes('aria-expanded')).toBe('false');
        expect(document.querySelector('dialog [data-item="jobs"]')).toBeNull();
        wrapper.unmount();
    });
});

describe('CandidateLayout', () => {
    const open = (path = '/candidate', user = USERS.candidate, extra = {}) => mountApp({ path, user, ...extra });
    const mobileLabels = candidateNav.flatMap(({ items }) => items).filter((item) => item.mobileLabelKey).map((item) => messages[item.mobileLabelKey]);

    it('renders grouped sidebar links and mobile navigation from the same configuration', async () => {
        const { wrapper } = await open();
        const clean = (t) => t.replace('(Soon)', '').replace('Soon', '').trim();
        expect(texts(wrapper, '[data-test="tabs"] a[data-item]').map(clean)).toEqual(labelsOf(candidateNav));
        expect(texts(wrapper, '[data-test="bottom-bar"] a[data-item]').map(clean)).toEqual(mobileLabels);
        expect(texts(wrapper, '[data-test="tabs"] h2')).toEqual(candidateNav.map(itemLabel));
        expect(wrapper.find('aside#candidate-sidebar[data-test="tabs"]').exists()).toBe(true);
    });

    it('production builds show the ready tabs', async () => {
        vi.stubEnv('DEV', false);
        const { wrapper } = await open();
        expect(texts(wrapper, '[data-test="tabs"] a[data-item]')).toEqual(readyLabelsOf(candidateNav));
        expect(texts(wrapper, '[data-test="bottom-bar"] a[data-item]')).toEqual(mobileLabels);
        expect(wrapper.find('[data-test="soon-badge"]').exists()).toBe(false);
    });

    it('marks the current tab with aria-current in both bars', async () => {
        const { wrapper, router } = await open('/candidate/profile');
        for (const bar of ['tabs', 'bottom-bar']) {
            const current = wrapper.findAll(`[data-test="${bar}"] [aria-current]`);
            expect(current.map((a) => a.attributes('data-item')), bar).toEqual(['profile']);
            expect(current[0].attributes('aria-current')).toBe('page');
        }
        await router.push('/candidate');
        await flushPromises();
        expect(wrapper.findAll('[data-item][aria-current]').map((a) => a.attributes('data-item'))).toEqual(['dashboard', 'dashboard']);
    });

    it('uses the shared workspace and preserves navigation landmarks', async () => {
        const { wrapper } = await open('/candidate/settings');
        expect(wrapper.find('.workspace-body > .workspace-topbar.candidate-topbar').exists()).toBe(true);
        expect(wrapper.find('.workspace-columns > .workspace-content > main').exists()).toBe(true);
        expect(wrapper.findAll('a[data-test="skip-link"][href="#main"]')).toHaveLength(1);
        expect(wrapper.findAll('main')).toHaveLength(1);
        expect(wrapper.findAll('footer.site-footer')).toHaveLength(1);
        expect(wrapper.findAll('header[data-test="site-header"]')).toHaveLength(1);
        expect(wrapper.find('[data-test="back-to-site"]').attributes('href')).toBe('/');
        expect(wrapper.find('[data-test="flash-notice"]').exists()).toBe(true);
        // the bottom bar is for phones only
        expect(wrapper.find('[data-test="bottom-bar"]').classes()).toContain('md:hidden');
        expect(wrapper.find('[data-test="tabs"]').classes()).toContain('hidden');
    });

    it('has a user menu operable from the keyboard, and logs out', async () => {
        api.post.mockResolvedValue({ data: {} });
        const { wrapper, router, auth } = await open('/candidate', USERS.candidate, { attachTo: document.body });
        const toggle = wrapper.find('[data-test="user-menu-toggle"]');
        await toggle.trigger('click');
        expect(toggle.attributes('aria-expanded')).toBe('true');
        keydown('Escape');
        await flushPromises();
        expect(toggle.attributes('aria-expanded')).toBe('false');
        expect(document.activeElement).toBe(toggle.element);

        await toggle.trigger('click');
        await wrapper.find('[data-test="logout"]').trigger('click');
        await flushPromises();
        expect(auth.isAuthenticated).toBe(false);
        expect(router.currentRoute.value.fullPath).toBe('/');
    });

    it('has a slot for the profile completeness widget, shown above the page only when filled', async () => {
        const { wrapper: empty } = await open('/candidate');
        expect(empty.find('[data-slot="profile-completeness"]').exists()).toBe(false);
        const { wrapper } = await mountLayout(CandidateLayout, {
            path: '/candidate',
            user: USERS.candidate,
            slots: { 'profile-completeness': '<div data-test="widget">72% complete</div>' },
        });
        const slot = wrapper.find('aside[data-slot="profile-completeness"]');
        expect(slot.find('[data-test="widget"]').text()).toBe('72% complete');
        expect(slot.attributes('aria-label')).toBe('Profile completeness');
    });
});

describe('shared workspace', () => {
    it('renders the same shell with navigation and controls for each role', async () => {
        mockWorkspaceReads(USERS.employer);
        const a = await mountApp({ path: '/admin', user: admin });
        const e = await mountApp({ path: '/employer', user: USERS.employer });
        const c = await mountApp({ path: '/candidate', user: USERS.candidate });

        expect(a.wrapper.find('.admin-shell').exists() && !a.wrapper.find('.employer-shell, .candidate-shell').exists()).toBe(true);
        expect(e.wrapper.find('.employer-shell').exists() && !e.wrapper.find('.admin-shell, .candidate-shell').exists()).toBe(true);
        expect(c.wrapper.find('.candidate-shell').exists() && !c.wrapper.find('.admin-shell, .employer-shell').exists()).toBe(true);

        const headings = (w) => w.findAll('[data-section] h2').map((h) => h.text());
        expect(headings(a.wrapper)).toEqual(expect.arrayContaining(['Control', 'Quality & Trust']));
        expect(headings(e.wrapper)).toEqual(expect.arrayContaining(['Hiring', 'Company']));
        expect(headings(c.wrapper)).toEqual(candidateNav.map(itemLabel));
        for (const name of ['Control', 'Quality & Trust', 'Insight & Security', 'Platform']) expect(headings(e.wrapper)).not.toContain(name);
        for (const name of ['Hiring', 'Company', 'Insights']) expect(headings(a.wrapper)).not.toContain(name);

        // navigation landmarks are labelled differently
        const navLabels = (w) => w.findAll('nav').filter((n) => !n.element.closest('header, footer')).map((n) => n.attributes('aria-label'));
        expect(navLabels(a.wrapper)).toEqual(['Admin navigation', 'Breadcrumbs']);
        expect(navLabels(e.wrapper)).toEqual(['Employer navigation', 'Breadcrumbs']);
        expect(navLabels(c.wrapper)).toEqual(['Candidate sections', 'Breadcrumbs', 'Candidate sections (bottom bar)']);

        // The global navigation and focus target are shared by all workspaces.
        for (const [audience, { wrapper }] of [['admin', a], ['employer', e], ['candidate', c]]) {
            const shell = wrapper.get(`.workspace-shell.${audience}-shell`);
            const toggle = shell.get('.workspace-sidebar-toggle');
            const sidebar = shell.get(`#${audience}-sidebar`);
            expect(toggle.attributes('aria-controls')).toBe(sidebar.attributes('id'));
            const expanded = toggle.attributes('aria-expanded') === 'true';
            await toggle.trigger('click');
            expect(toggle.attributes('aria-expanded')).toBe(String(!expanded));
            expect(sidebar.attributes('data-nav-collapsed')).toBe(String(expanded));
            expect(wrapper.findAll('main#main')).toHaveLength(1);
            expect(wrapper.findAll('a[data-test="skip-link"][href="#main"]')).toHaveLength(1);
            expect(wrapper.findAll('header[data-test="site-header"]')).toHaveLength(1);
            expect(wrapper.findAll('footer.site-footer')).toHaveLength(audience === 'admin' ? 0 : 1);
        }
    });

    it('a layout shows the notice the guard left: "not available for your account"', async () => {
        const { router, flash, plugins } = freshApp(USERS.candidate);
        await router.push('/admin');
        expect(router.currentRoute.value.fullPath).toBe('/candidate');
        const wrapper = mount((await import('@/App.vue')).default, { global: { plugins } });
        await flushPromises();
        const notice = wrapper.find('[data-test="flash-item"]');
        expect(notice.text()).toContain('That area is not available for your account');
        expect(notice.attributes('role')).toBe('status');

        await wrapper.find('[data-test="flash-dismiss"]').trigger('click');
        expect(wrapper.find('[data-test="flash-item"]').exists()).toBe(false);
        expect(flash.items).toEqual([]);
        // the live region stays, so the next notice is announced
        expect(wrapper.find('[data-test="flash-notice"]').exists()).toBe(true);
    });

    it('a notice pushed while a cabinet is open appears there', async () => {
        const { wrapper, flash } = await mountApp({ path: '/employer', user: USERS.employer });
        flash.push('Job saved', 'success');
        await flushPromises();
        expect(wrapper.find('[data-test="flash-item"]').text()).toContain('Job saved');
    });
});
