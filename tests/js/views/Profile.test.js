import { describe, it, expect, vi } from 'vitest';
import Profile from '@/views/Seeker/Profile.vue';
import api from '@/services/api';
import { mountPage, respondByUrl, httpError, deferred, seeker, employer, flushPromises } from '../helpers';

vi.mock('@/services/api', async (importOriginal) => ({
    ...(await importOriginal()),
    default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() },
}));

const PHP = { id: 1, name: 'PHP' };
const VUE = { id: 2, name: 'Vue' };
const seekerWithSkills = { ...seeker, skills: [PHP, VUE] };

const applications = [
    {
        id: 10,
        job_id: 42,
        status: 'reviewed',
        cover_letter: null,
        created_at: '2026-12-01T10:00:00.000000Z',
        job: { id: 42, title: 'Senior Laravel Developer', slug: 'senior-laravel-developer', location: 'Remote', company: { id: 11, name: 'Acme Corp', slug: 'acme' } },
    },
    { id: 11, job_id: 50, status: 'pending', cover_letter: 'Hi', created_at: '2026-12-02T10:00:00.000000Z', job: null },
];

function serve(overrides = {}) {
    respondByUrl(api.get, { '/user': seekerWithSkills, '/seeker/applications': applications, ...overrides });
}

const chips = (wrapper) => wrapper.findAll('[data-test="skills"] span.rounded-full').map((s) => s.text().replace('×', '').trim());

describe('Profile', () => {
    it('regression: profile shows the skills returned by /api/user and saves them', async () => {
        serve();
        api.post.mockResolvedValue({ data: { message: 'Skills updated successfully', skills: [VUE] } });
        const { wrapper, auth } = await mountPage(Profile, { path: '/profile', user: seeker });

        expect(api.get).toHaveBeenCalledWith('/user');
        expect(chips(wrapper)).toEqual(['PHP', 'Vue']);

        await wrapper.find('button[aria-label="Remove PHP"]').trigger('click');
        // editing does not touch the store until saved
        expect(auth.user.skills).toEqual([PHP, VUE]);

        await wrapper.find('[data-test="skills"] button.inline-flex').trigger('click');
        await flushPromises();

        expect(api.post).toHaveBeenCalledWith('/profile/skills', { skills: [2] });
        expect(chips(wrapper)).toEqual(['Vue']);
        expect(auth.user.skills).toEqual([VUE]);
        expect(wrapper.find('[role="status"]').text()).toBe('Skills updated successfully');
    });

    it('keeps the selection when the server answers without skills, with a default message', async () => {
        serve();
        api.post.mockResolvedValue({ data: {} });
        const { wrapper } = await mountPage(Profile, { path: '/profile', user: seeker });
        await wrapper.find('[data-test="skills"] button.inline-flex').trigger('click');
        await flushPromises();
        expect(api.post).toHaveBeenCalledWith('/profile/skills', { skills: [1, 2] });
        expect(chips(wrapper)).toEqual(['PHP', 'Vue']);
        expect(wrapper.find('[role="status"]').text()).toBe('Profile updated successfully.');
    });

    it('shows a save failure and re-enables the button', async () => {
        serve();
        const pending = deferred();
        api.post.mockReturnValue(pending.promise);
        const { wrapper } = await mountPage(Profile, { path: '/profile', user: seeker });
        const button = wrapper.find('[data-test="skills"] button.inline-flex');
        await button.trigger('click');
        expect(button.attributes('disabled')).toBeDefined();
        pending.reject(httpError(500));
        await flushPromises();
        expect(wrapper.find('[data-test="skills"] [role="alert"]').text()).toBe('Failed to update profile.');
        expect(button.attributes('disabled')).toBeUndefined();
    });

    it('sends an empty skills list when every skill is removed', async () => {
        serve({ '/user': { ...seeker, skills: [PHP] } });
        api.post.mockResolvedValue({ data: { message: 'Skills updated successfully', skills: [] } });
        const { wrapper } = await mountPage(Profile, { path: '/profile', user: seeker });
        await wrapper.find('button[aria-label="Remove PHP"]').trigger('click');
        await wrapper.find('[data-test="skills"] button.inline-flex').trigger('click');
        await flushPromises();
        expect(api.post).toHaveBeenCalledWith('/profile/skills', { skills: [] });
        expect(wrapper.text()).toContain('No skills added yet.');
    });

    it('starts with an empty skill list when the user has none', async () => {
        serve({ '/user': { ...seeker, skills: undefined } });
        const { wrapper } = await mountPage(Profile, { path: '/profile', user: seeker });
        expect(wrapper.text()).toContain('No skills added yet.');
    });

    it('regression: seekers see the applications they sent on their profile', async () => {
        serve();
        const { wrapper } = await mountPage(Profile, { path: '/profile', user: seeker });

        expect(api.get).toHaveBeenCalledWith('/seeker/applications');
        const rows = wrapper.findAll('[data-test="application"]');
        expect(rows).toHaveLength(2);
        const link = rows[0].find('a');
        expect(link.text()).toBe('Senior Laravel Developer');
        expect(link.attributes('href')).toBe('/jobs/senior-laravel-developer');
        expect(rows[0].text()).toContain('Acme Corp');
        expect(rows[0].text()).toContain('Remote');
        expect(rows[0].find('[data-test="status-badge"]').text()).toBe('reviewed');
        expect(rows[0].find('[data-test="status-badge"]').attributes('data-tone')).toBe('info');
        expect(rows[0].find('time').attributes('datetime')).toBe('2026-12-01T10:00:00.000000Z');
        expect(rows[0].find('time').text()).toMatch(/^Applied .*2026/);
        // an application whose job was deleted
        expect(rows[1].text()).toContain('Job no longer available');
        expect(rows[1].find('[data-test="status-badge"]').text()).toBe('pending');
    });

    it('shows the applications loading, empty and error states', async () => {
        const pending = deferred();
        api.get.mockImplementation(async (url) => (url === '/user' ? { data: seekerWithSkills } : pending.promise));
        const loading = await mountPage(Profile, { path: '/profile', user: seeker });
        expect(loading.wrapper.find('[data-test="applications"]').text()).toContain('Loading applications...');
        pending.resolve({ data: [] });
        await flushPromises();
        const empty = loading.wrapper.find('[data-test="applications"]');
        expect(empty.text()).toContain("You haven't applied to any jobs yet.");
        expect(empty.find('a').attributes('href')).toBe('/jobs');

        serve({ '/seeker/applications': httpError(500) });
        const failed = await mountPage(Profile, { path: '/profile', user: seeker });
        expect(failed.wrapper.find('[data-test="applications"] [role="alert"]').text()).toBe('Failed to load your applications.');
    });

    it('shows employers their account and employer links instead of seeker sections', async () => {
        serve({ '/user': { ...employer } });
        const { wrapper } = await mountPage(Profile, { path: '/profile', user: employer });
        expect(wrapper.find('[data-test="account"]').text()).toContain('Employer at Acme Corp');
        expect(wrapper.findAll('[data-test="employer-links"] a').map((a) => a.attributes('href'))).toEqual([
            '/employer/dashboard', '/jobs/create', '/employer/search', '/employer/alerts',
        ]);
        expect(wrapper.find('[data-test="skills"]').exists()).toBe(false);
        expect(wrapper.find('[data-test="applications"]').exists()).toBe(false);
        expect(api.get).not.toHaveBeenCalledWith('/seeker/applications');

        serve({ '/user': { ...employer, company: null } });
        const noCompany = await mountPage(Profile, { path: '/profile', user: employer });
        expect(noCompany.wrapper.find('[data-test="account"]').text()).not.toContain(' at ');
    });
});
