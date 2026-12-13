import { describe, expect, it, vi } from 'vitest';
import { DOMWrapper } from '@vue/test-utils';
import api from '@/api/client';
import { flushPromises, mountApp, USERS } from '../../../../../tests/js/audiences/helpers';

vi.mock('@/api/client', async (importOriginal) => ({
    ...(await importOriginal()),
    default: { get: vi.fn(), post: vi.fn(), patch: vi.fn(), put: vi.fn(), delete: vi.fn() },
}));

const candidate = '/v1/candidate';
const job = { id: 21, slug: 'backend-engineer', title: 'Backend engineer', company: { id: 10, name: 'Orbit' } };

describe('candidate workspace', () => {
    it('renders only the career dashboard from candidate records', async () => {
        api.get.mockImplementation(async (url) => {
            if (url === `${candidate}/dashboard`) return { data: { data: {
                stats: { applications: 2, active_applications: 1, in_review: 1, profile_views: 4, resume_downloads: 1, companies_invited: 1 },
                completion: { percent: 40, missing: ['experience'] },
                latest_applications: [{ id: 1, job, status: 'reviewed', created_at: '2026-12-01T10:00:00Z' }],
                recommendations_enabled: true,
                recommendations: [job], favorites: [], saved_matches: [], interview_invitations: [],
                saved_searches: [{ id: 8, title: 'Find platform roles', filters: { search: 'platform', has_salary: true, skills: [2, 4] }, created_at: '2026-12-01T10:00:00Z' }],
                application_invitations: [{ ...job, company: job.company.name }],
                latest_offers: [{ id: 44, application_id: 1, title: 'Engineering offer', status: 'sent', job: job.title, company: job.company.name }],
                recent_notifications: [{ id: 5, title: 'An interview was updated', read_at: null }],
                resume_guidance: ['choose_default'],
            } } };
            return { data: { data: [] } };
        });
        const { wrapper } = await mountApp({ path: '/candidate', user: USERS.candidate });

        expect(wrapper.find('h1').text()).toContain('Welcome back');
        expect(wrapper.find('progress').attributes('value')).toBe('40');
        expect(wrapper.text()).toContain('Add a role or a portfolio project');
        expect(wrapper.text()).toContain('Under review');
        expect(wrapper.text()).toContain('Invitations to apply');
        expect(wrapper.find('a[href="/jobs/backend-engineer"]').exists()).toBe(true);
        expect(wrapper.find('a[href="/candidate/applications?status_group=active"]').text()).toContain('Active applications');
        expect(wrapper.find('a[href="/candidate/applications?application_id=1"]').text()).toBe(job.title);
        expect(wrapper.find('a[href="/candidate/saved-searches/matches"]').text()).toBe('View new jobs');
        const saved = wrapper.find('a[href^="/candidate/jobs?"][href*="saved_search_id=8"]');
        expect(saved.text()).toBe('Find platform roles');
        const params = new URL(saved.attributes('href'), window.location.origin).searchParams;
        expect(params.get('q')).toBe('platform');
        expect(params.getAll('skills[]')).toEqual(['2', '4']);
        expect(params.get('has_salary')).toBe('1');
        expect(params.get('saved_search_id')).toBe('8');
        expect(wrapper.find('a[href="/candidate/offers?offer_id=44"]').text()).toBe('Engineering offer');
        expect(wrapper.text()).toContain('An interview was updated');
        expect(api.get.mock.calls.some(([url]) => url.startsWith('/v1/admin') || url.startsWith('/v1/employer'))).toBe(false);
    });

    it('sends dashboard application filters to the existing history endpoint and clears a deep link', async () => {
        const application = { id: 91, job, status: 'pending', public_status: 'submitted', can_withdraw: true, created_at: '2026-12-01T10:00:00Z' };
        api.get.mockImplementation(async (url) => ({ data: { data: url === `${candidate}/applications` ? [application] : [] } }));
        const { wrapper, router } = await mountApp({ path: '/candidate/applications?application_id=91', user: USERS.candidate });
        const calls = () => api.get.mock.calls.filter(([url]) => url === `${candidate}/applications`).at(-1)?.[1].params;
        const select = (name) => wrapper.findAll('button').find((button) => button.text() === name);

        expect(calls()).toEqual({ page: 1, application_id: 91 });
        await select('Active applications').trigger('click');
        await flushPromises();
        expect(router.currentRoute.value.query).toEqual({ status_group: 'active' });
        expect(calls()).toEqual({ page: 1, status_group: 'active' });
        expect(select('Active applications').attributes('aria-pressed')).toBe('true');
        await select('All applications').trigger('click');
        await flushPromises();
        expect(calls()).toEqual({ page: 1 });
    });

    it('submits a confirmed withdrawal and updates the visible application', async () => {
        const application = {
            id: 91, job, status: 'reviewed', can_withdraw: true, resume: {},
            created_at: '2026-12-01T10:00:00Z', history: [],
        };
        api.get.mockImplementation(async (url) => ({ data: { data: url === `${candidate}/applications` ? [application] : [] } }));
        api.patch.mockResolvedValue({ data: { data: { ...application, status: 'withdrawn', can_withdraw: false } } });
        const { wrapper } = await mountApp({ path: '/candidate/applications', user: USERS.candidate });
        const button = (label) => wrapper.findAll('button').find((b) => b.text() === label);

        await button('Withdraw application').trigger('click');
        const dialog = new DOMWrapper(document.body).get('[role="alertdialog"]');
        const confirmation = dialog.findAll('button').find((entry) => entry.text() === 'Confirm withdrawal');
        expect(confirmation).toBeDefined();
        await confirmation.trigger('click');
        await flushPromises();

        expect(api.patch).toHaveBeenCalledWith(`${candidate}/applications/91/withdraw`, {}, undefined);
        expect(wrapper.text()).toContain('Application withdrawn.');
        expect(wrapper.text()).toContain('Withdrawn');
        expect(button('Withdraw application')).toBeUndefined();
    });

    it('enables a private profile through its dedicated settings endpoint', async () => {
        const settings = { profile_audience: 'employers', hidden_company_ids: [], visible_contacts: [], show_work_history: true, recommendations_enabled: true };
        api.get.mockImplementation(async (url) => ({ data: { data: url === `${candidate}/privacy` ? settings : [] } }));
        api.patch.mockResolvedValue({ data: { data: { ...settings, profile_audience: 'private' } } });
        const { wrapper } = await mountApp({ path: '/candidate/privacy', user: USERS.candidate });

        await wrapper.find('select').setValue('private');
        await wrapper.find('form').trigger('submit');
        await flushPromises();

        expect(api.patch).toHaveBeenCalledWith(`${candidate}/privacy`, expect.objectContaining({ profile_audience: 'private' }), undefined);
        expect(wrapper.text()).toContain('Privacy preferences saved.');
    });
});
