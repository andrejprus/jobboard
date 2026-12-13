import { afterEach, beforeEach, describe, it, expect, vi } from 'vitest';
import { h } from 'vue';
import App from '@/App.vue';
import PublicLayout from '@/components/layouts/PublicLayout.vue';
import { providePlatformUi } from '@/composables/usePlatformUi';
import api from '@/api/client';
import { mountPage, seeker, employer, flushPromises } from './helpers';

vi.mock('@/api/client', async (importOriginal) => ({
    ...(await importOriginal()),
    default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() },
}));

const admin = Object.freeze({ ...seeker, id: 1, name: 'Ada Admin', cabinet: 'admin', abilities: ['admin.users'] });

// jsdom does not evaluate media queries. Reuse the same MediaQueryList across resizes.
function headerViewport(initialWidth) {
    let width = initialWidth;
    const queries = new Map();
    const matches = (media) => {
        const match = /^\(min-width: (\d+)rem\)$/u.exec(media);
        return Boolean(match && width >= Number(match[1]) * 16);
    };
    vi.stubGlobal('matchMedia', (media) => {
        if (!queries.has(media)) queries.set(media, Object.assign(new EventTarget(), { media, matches: matches(media) }));
        return queries.get(media);
    });
    return async (nextWidth) => {
        width = nextWidth;
        for (const query of queries.values()) {
            if (query.matches === matches(query.media)) continue;
            query.matches = matches(query.media);
            query.dispatchEvent(new Event('change'));
        }
        await flushPromises();
    };
}

afterEach(() => vi.unstubAllGlobals());

const menu = (wrapper) => wrapper.find('[role="dialog"]');
const menuOpen = (wrapper) => menu(wrapper).exists();
const openMenu = async (wrapper) => {
    await wrapper.get('button[aria-haspopup="dialog"]').trigger('click');
    await vi.dynamicImportSettled();
};
const PublicShell = {
    setup() {
        providePlatformUi().load();
        return () => h(PublicLayout);
    },
};
const mountPublic = async (options) => {
    const result = await mountPage(PublicShell, { ...options, stubs: { teleport: true } });
    await vi.dynamicImportSettled();
    await flushPromises();
    return result;
};
const desktopLinks = (wrapper) => wrapper.findAll('header nav a').map((a) => a.text());
const openAccount = (wrapper) => wrapper.get('[data-test="public-account-toggle"]').trigger('click');
const accountItems = (wrapper) => wrapper.findAll('[role="menuitem"]').map((item) => item.text().trim());

beforeEach(() => {
    api.get.mockRejectedValue(new Error('No response fixture'));
});

// The public shell moved out of App.vue into layouts/PublicLayout.vue: App is only the host of
// whichever layout the current route uses. These tests keep the shell's behaviour pinned.
describe('App host', () => {
    it('renders nothing of its own: only the current route\'s layout', async () => {
        const { wrapper } = await mountPage(App, { path: '/about', user: null });
        // (the test router's layout record renders its child, a stub page)
        expect(wrapper.html()).toContain('data-test="route-stub"');
        expect(wrapper.find('header').exists()).toBe(false);
        expect(wrapper.find('footer').exists()).toBe(false);
        // the router guard, not the shell, asks who is logged in
        expect(api.get).toHaveBeenCalledExactlyOnceWith('/v1/public/settings');
    });
});

describe('PublicLayout shell', () => {
    it('shows guests the main navigation with log in and register', async () => {
        const { wrapper } = await mountPublic({ user: null });
        expect(desktopLinks(wrapper)).toEqual(expect.arrayContaining(['Portal Fixture', 'Home', 'Find Jobs', 'About Us', 'Contact Us', 'Log in', 'Register']));
        expect(desktopLinks(wrapper)).not.toContain('Profile');
        expect(wrapper.find('[data-test="route-stub"]').exists()).toBe(true);
        expect(wrapper.find('footer').exists()).toBe(true);
        // the router guard, not the shell, asks who is logged in
        expect(api.get).not.toHaveBeenCalledWith('/user');
        expect(api.get).toHaveBeenCalledWith('/v1/public/settings');
    });

    it('shows an employer their account and cabinet, with company actions gated until membership is confirmed', async () => {
        const { wrapper } = await mountPublic({ user: employer });
        const links = desktopLinks(wrapper);
        expect(links).toEqual(expect.arrayContaining(['Employer cabinet']));
        for (const gated of ['Candidate search', 'Post a job']) expect(links).not.toContain(gated);
        expect(links).not.toContain('Log in');
        expect(wrapper.find('nav').text()).toContain('Erin Employer');
    });

    it('labels the one link by cabinet and points it at the cabinet home', async () => {
        const expected = [[seeker, 'My cabinet', '/candidate'], [employer, 'Employer cabinet', '/employer'], [admin, 'Admin panel', '/admin']];
        for (const [user, label, home] of expected) {
            const { wrapper } = await mountPage(PublicLayout, { path: '/', user });
            const link = wrapper.find('[data-test="cabinet-link"]');
            expect(link.text(), label).toBe(label);
            expect(link.attributes('href'), label).toBe(home);
        }
    });

    it('links to an allowed company when the default employer company cannot publish', async () => {
        api.get.mockImplementation(async (path) => {
            if (path === '/v1/employer/companies') return { data: { default_company_id: 11, data: [
                { id: 11, name: 'Acme Corp', can_create_jobs: false },
                { id: 12, name: 'Second company', can_create_jobs: true },
            ] } };
            if (path === '/v1/public/settings') return { data: { data: {} } };
            throw new Error(`Unexpected GET ${path}`);
        });
        const resize = headerViewport(1280);
        const { wrapper } = await mountPublic({ user: employer });
        const path = '/employer/jobs/new?company_id=12';
        expect(wrapper.get(`header nav a[href="${path}"]`).text()).toBe('Post a job');
        await resize(390);
        await openMenu(wrapper);
        expect(menu(wrapper).get(`a[href="${path}"]`).text()).toBe('Post a job');
    });

    it('updates links according to the explicitly selected membership and clears it when the session changes', async () => {
        api.get.mockImplementation(async (path) => {
            if (path === '/v1/employer/companies') return { data: { default_company_id: 11, data: [
                { id: 11, name: 'Acme Corp', abilities: ['candidates.search'], can_create_jobs: true },
                { id: 12, name: 'Viewer company', abilities: ['jobs.view'], can_create_jobs: false },
            ] } };
            if (path === '/v1/public/settings') return { data: { data: {} } };
            throw new Error(`Unexpected GET ${path}`);
        });
        const { wrapper, auth } = await mountPublic({ user: employer });
        expect(wrapper.find('header a[href="/employer/candidate-search"]').exists()).toBe(true);
        const selector = wrapper.get('header select[aria-label="Active company"]');
        await selector.setValue('12');
        expect(wrapper.get('[data-test="cabinet-link"]').attributes('href')).toBe('/employer?company_id=12');
        expect(wrapper.find('header a[href="/employer/messages?company_id=12"]').exists()).toBe(true);
        expect(wrapper.find('header a[href^="/employer/candidate-search"]').exists()).toBe(false);
        expect(wrapper.find('header a[href^="/employer/jobs/new"]').exists()).toBe(false);

        auth.setUser(seeker);
        await flushPromises();
        expect(auth.navigationCompanyId).toBe(null);
        expect(wrapper.find('header select[aria-label="Active company"]').exists()).toBe(false);
        expect(wrapper.find('header a[href="/candidate/messages"]').exists()).toBe(true);
    });

    it.each([
        ['guest', null, 640],
        ['candidate', seeker, 1024],
        ['employer', employer, 1024],
    ])('switches the %s header from a one-column drawer to inline navigation at its breakpoint', async (_, user, breakpoint) => {
        const resize = headerViewport(1280);
        const { wrapper } = await mountPublic({ path: '/', user });
        const header = wrapper.get('header');
        const trigger = 'button[aria-haspopup="dialog"]';
        const links = () => header.findAll('.public-navigation-tabs a');
        const labels = links().map((link) => link.text());
        expect(labels).toEqual(expect.arrayContaining(['Home', 'Find Jobs', 'Companies', 'About Us', 'Contact Us']));
        expect(header.find(trigger).exists()).toBe(false);
        for (const link of links()) {
            expect(link.attributes('title')).toBe(link.text());
            expect(link.find('.wrap-anywhere').exists()).toBe(true);
        }

        await resize(breakpoint - 1);
        expect(links()).toHaveLength(0);
        expect(header.get(trigger).attributes('aria-expanded')).toBe('false');
        await openMenu(wrapper);
        expect(header.get(trigger).attributes('aria-expanded')).toBe('true');
        expect(menu(wrapper).get('nav').classes()).toContain('grid-cols-1');
        expect(menu(wrapper).findAll('.public-navigation-link').map((link) => link.text())).toEqual(labels);

        await resize(breakpoint);
        expect(menuOpen(wrapper)).toBe(false);
        expect(header.find(trigger).exists()).toBe(false);
        expect(links().map((link) => link.text())).toEqual(labels);
        if (!user) expect(desktopLinks(wrapper)).toEqual(expect.arrayContaining(['Log in', 'Register']));
    });

    it('allows long account names to wrap and keeps the full name on the trigger', async () => {
        const name = 'Erin Employer with a very long company account name';
        const { wrapper } = await mountPublic({ user: { ...employer, name } });
        const trigger = wrapper.get('[data-test="public-account-toggle"]');
        expect(trigger.attributes('title')).toBe(name);
        expect(trigger.get('.whitespace-normal.wrap-anywhere').text()).toBe(name);
    });

    it('exposes matching profile, security and logout actions in the account menu and mobile drawer', async () => {
        const resize = headerViewport(1280);
        const { wrapper } = await mountPublic({ path: '/', user: employer });
        await openAccount(wrapper);
        expect(accountItems(wrapper)).toEqual(['Profile settings', 'Active sessions', 'Log out']);
        await openAccount(wrapper);
        await resize(390);
        await openMenu(wrapper);
        expect(menu(wrapper).findAll('a, button').map((item) => item.text().trim()).slice(-4))
            .toEqual(['Employer cabinet', 'Profile settings', 'Active sessions', 'Log out']);

        await resize(1280);
        const asSeeker = await mountPublic({ user: seeker });
        await openAccount(asSeeker.wrapper);
        expect(accountItems(asSeeker.wrapper)).toEqual(['Profile settings', 'Active sessions', 'Log out']);
        expect(asSeeker.wrapper.findAll('a').some((item) => item.attributes('href')?.startsWith('/employer'))).toBe(false);
    });

    it('regression: the page shell is a full-height flex column whose main area grows, so the footer sits at the bottom', async () => {
        const { wrapper } = await mountPage(PublicLayout, { path: '/about', user: null });
        const root = wrapper.element;
        expect([...root.classList]).toEqual(expect.arrayContaining(['flex', 'flex-col', 'min-h-screen']));
        // header, main and footer are the column's items, and only main grows
        expect([...root.children].map((el) => el.tagName)).toEqual(['HEADER', 'MAIN', 'FOOTER']);
        expect(wrapper.find('main').classes()).toContain('grow');
        expect(wrapper.find('header').classes()).not.toContain('grow');
        expect(wrapper.find('footer').classes()).not.toContain('grow');
    });

    it('has a skip link to the one main area', async () => {
        const { wrapper } = await mountPage(PublicLayout, { path: '/about', user: null });
        expect(wrapper.findAll('main')).toHaveLength(1);
        expect(wrapper.find('main').attributes('id')).toBe('main');
        expect(wrapper.find('a[data-test="skip-link"][href="#main"]').exists()).toBe(true);
    });

    it('uses fragment-free footer destinations and follows the company navigation setting', async () => {
        api.get.mockImplementation(async (path) => {
            if (path === '/v1/public/settings') return { data: { data: { ui_company_navigation: false } } };
            throw new Error(`Unexpected GET ${path}`);
        });
        const { wrapper } = await mountPublic({ path: '/?section=candidate', user: null });
        const footer = wrapper.get('footer');
        expect(footer.find('a[href="/companies"]').exists()).toBe(false);
        expect(footer.get('a[href="/faq"]').attributes('aria-current')).toBeUndefined();
        expect(footer.get('a[href="/?section=candidate"]').attributes('aria-current')).toBe('location');
        expect(footer.get('a[href="/?section=employer"]').attributes('aria-current')).toBeUndefined();
        expect(footer.findAll('a[href*="#"]')).toHaveLength(0);
    });

    it('logs out from the header and returns home', async () => {
        api.post.mockResolvedValue({ data: {} });
        const { wrapper, router, auth } = await mountPage(PublicLayout, { path: '/profile', user: seeker });
        await openAccount(wrapper);
        await wrapper.findAll('[role="menuitem"]').find((b) => b.text().trim() === 'Log out').trigger('click');
        await flushPromises();
        expect(api.post).toHaveBeenCalledWith('/v1/auth/logout');
        expect(auth.isAuthenticated).toBe(false);
        expect(router.currentRoute.value.fullPath).toBe('/');
    });

    it('opens and closes the mobile menu, and every mobile link closes it (guest)', async () => {
        headerViewport(390);
        const { wrapper, router } = await mountPublic({ path: '/', user: null });
        expect(menuOpen(wrapper)).toBe(false);

        await openMenu(wrapper);
        expect(menuOpen(wrapper)).toBe(true);
        const labels = menu(wrapper).findAll('a').map((a) => a.text());
        await menu(wrapper).find('button[type="button"]').trigger('click');
        expect(menuOpen(wrapper)).toBe(false);

        expect(labels).toEqual(['Home', 'Find Jobs', 'Jobs by location', 'Companies', 'About Us', 'Contact Us', 'Log in', 'Register']);
        for (const label of labels) {
            await openMenu(wrapper);
            await menu(wrapper).findAll('a').find((a) => a.text() === label).trigger('click');
            await flushPromises();
            expect(menuOpen(wrapper), label).toBe(false);
        }
        expect(router.currentRoute.value.fullPath).toBe('/register');
    });

    it('every mobile link closes the menu and Log out signs out (employer)', async () => {
        headerViewport(390);
        api.post.mockResolvedValue({ data: {} });
        const { wrapper, router, auth } = await mountPublic({ path: '/jobs', user: employer });

        await openMenu(wrapper);
        expect(menu(wrapper).text()).toContain('Erin Employer');
        const destinations = menu(wrapper).findAll('a').map((link) => link.attributes('href'));
        expect(destinations).toEqual(expect.arrayContaining(['/jobs', '/employer', '/account/sessions']));
        for (const href of destinations) {
            if (!menuOpen(wrapper)) await openMenu(wrapper);
            await menu(wrapper).get(`a[href="${href}"]`).trigger('click');
            await flushPromises();
            expect(menuOpen(wrapper), href).toBe(false);
            expect(router.currentRoute.value.fullPath).toBe(href);
        }

        await openMenu(wrapper);
        await menu(wrapper).findAll('button').find((b) => b.text() === 'Log out').trigger('click');
        await flushPromises();
        expect(menuOpen(wrapper)).toBe(false);
        expect(auth.isAuthenticated).toBe(false);
        expect(auth.logoutPending).toBe(false);
        expect(router.currentRoute.value.fullPath).toBe('/');
    });
});
