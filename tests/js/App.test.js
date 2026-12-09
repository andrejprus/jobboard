import { describe, it, expect, vi } from 'vitest';
import App from '@/App.vue';
import api from '@/services/api';
import { mountPage, httpError, seeker, employer, flushPromises } from './helpers';

vi.mock('@/services/api', async (importOriginal) => ({
    ...(await importOriginal()),
    default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() },
}));

const menu = (wrapper) => wrapper.find('[role="dialog"]');
const menuOpen = (wrapper) => menu(wrapper).element.style.display !== 'none';
const openMenu = (wrapper) => wrapper.find('button[type="button"]').trigger('click');
const desktopLinks = (wrapper) => wrapper.findAll('nav a').map((a) => a.text());

describe('App shell', () => {
    it('shows guests the main navigation with log in and register', async () => {
        const { wrapper } = await mountPage(App, { path: '/', user: null });
        expect(desktopLinks(wrapper)).toEqual(expect.arrayContaining(['Job Board', 'Home', 'Find Jobs', 'About Us', 'Contact Us', 'Log in', 'Register']));
        expect(desktopLinks(wrapper)).not.toContain('Profile');
        expect(wrapper.find('[data-test="route-stub"]').exists()).toBe(true);
        expect(wrapper.find('footer').exists()).toBe(true);
        // the router guard, not the shell, asks who is logged in
        expect(api.get).not.toHaveBeenCalled();
    });

    it('shows employers their name, profile, messages, dashboard and post-a-job links', async () => {
        const { wrapper } = await mountPage(App, { path: '/', user: employer });
        const links = desktopLinks(wrapper);
        expect(links).toEqual(expect.arrayContaining(['Profile', 'Messages', 'Dashboard', 'Post a Job']));
        expect(links).not.toContain('Log in');
        expect(wrapper.find('nav').text()).toContain('Erin Employer');
    });

    it('hides employer links from seekers', async () => {
        const { wrapper } = await mountPage(App, { path: '/', user: seeker });
        const links = desktopLinks(wrapper);
        expect(links).toEqual(expect.arrayContaining(['Profile', 'Messages']));
        expect(links).not.toContain('Dashboard');
        expect(links).not.toContain('Post a Job');
    });

    it('logs out from the header and returns home', async () => {
        api.post.mockResolvedValue({ data: {} });
        const { wrapper, router, auth } = await mountPage(App, { path: '/profile', user: seeker });
        await wrapper.findAll('nav button').find((b) => b.text() === 'Log out').trigger('click');
        await flushPromises();
        expect(api.post).toHaveBeenCalledWith('/logout');
        expect(auth.isAuthenticated).toBe(false);
        expect(router.currentRoute.value.fullPath).toBe('/');
    });

    it('opens and closes the mobile menu, and every mobile link closes it (guest)', async () => {
        const { wrapper, router } = await mountPage(App, { path: '/', user: null });
        expect(menuOpen(wrapper)).toBe(false);

        await openMenu(wrapper);
        expect(menuOpen(wrapper)).toBe(true);
        await menu(wrapper).find('button[type="button"]').trigger('click');
        expect(menuOpen(wrapper)).toBe(false);

        const labels = menu(wrapper).findAll('a').map((a) => a.text()).filter((t) => t !== 'Job Board');
        expect(labels).toEqual(['Home', 'Find Jobs', 'About Us', 'Contact Us', 'Log in', 'Register']);
        for (const label of labels) {
            await openMenu(wrapper);
            await menu(wrapper).findAll('a').find((a) => a.text() === label).trigger('click');
            await flushPromises();
            expect(menuOpen(wrapper), label).toBe(false);
        }
        expect(router.currentRoute.value.fullPath).toBe('/register');
    });

    it('every mobile link closes the menu and Log out signs out (employer)', async () => {
        api.post.mockRejectedValue(httpError(500));
        vi.spyOn(console, 'error').mockImplementation(() => {});
        const { wrapper, router, auth } = await mountPage(App, { path: '/jobs', user: employer });

        await openMenu(wrapper);
        expect(menu(wrapper).text()).toContain('Erin Employer');
        const labels = ['Profile', 'Messages', 'Dashboard', 'Post a Job'];
        for (const label of labels) {
            await openMenu(wrapper);
            await menu(wrapper).findAll('a').find((a) => a.text() === label).trigger('click');
            await flushPromises();
            expect(menuOpen(wrapper), label).toBe(false);
        }
        expect(router.currentRoute.value.fullPath).toBe('/jobs/create');

        await openMenu(wrapper);
        await menu(wrapper).findAll('button').find((b) => b.text() === 'Log out').trigger('click');
        await flushPromises();
        expect(menuOpen(wrapper)).toBe(false);
        // even a failed logout request signs the user out locally
        expect(auth.isAuthenticated).toBe(false);
        expect(router.currentRoute.value.fullPath).toBe('/');
    });
});
