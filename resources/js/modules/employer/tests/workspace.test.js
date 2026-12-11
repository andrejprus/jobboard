import { beforeEach, describe, expect, it, vi } from 'vitest';
import api from '@/api/client';
import { USERS, flushPromises, mountApp, mockWorkspaceReads } from '../../../../../tests/js/audiences/helpers';
import { deferred } from '../../../../../tests/js/helpers';

vi.mock('@/api/client', async (importOriginal) => ({
    ...(await importOriginal()),
    default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), patch: vi.fn(), delete: vi.fn() },
}));

beforeEach(() => {
    vi.clearAllMocks();
    mockWorkspaceReads(USERS.employer);
});

describe('employer workspace', () => {
    it('clears unread indicators as soon as the active company changes', async () => {
        const secondInbox = deferred();
        const secondNotices = deferred();
        const fallback = api.get.getMockImplementation();
        api.get.mockImplementation(async (path, config) => {
            const isSecondCompany = String(config?.params?.company_id) === '7';
            if (path === '/v1/employer/companies') return { data: { default_company_id: 11, data: [
                { id: 11, name: 'Acme Corp', abilities: ['jobs.view'], can_create_jobs: false },
                { id: 7, name: 'Second company', abilities: ['jobs.view', 'jobs.manage'], can_create_jobs: true },
            ] } };
            if (path === '/v1/employer/messages') return isSecondCompany ? secondInbox.promise : { data: [], headers: { 'x-unread-count': '8' } };
            if (path === '/v1/employer/notifications') return isSecondCompany ? secondNotices.promise : { data: { data: [], meta: { unread: 2 } } };
            return fallback(path, config);
        });

        const { wrapper, router } = await mountApp({ path: '/employer', user: USERS.employer });
        await vi.dynamicImportSettled();
        await flushPromises();
        const shortcut = () => wrapper.get('[data-test="messages-shortcut"]');
        expect(shortcut().attributes('aria-label')).toBe('Unread messages: 8');
        const companyRequests = api.get.mock.calls.filter(([url]) => url === '/v1/employer/messages');
        expect(companyRequests.map(([, options]) => String(options.params.company_id))).toEqual(['11']);
        expect(wrapper.find('[data-test="post-job"]').exists()).toBe(false);
        await wrapper.get('select[aria-label="Active company"]').setValue('7');
        await flushPromises();
        expect(router.currentRoute.value.query.company_id).toBe('7');
        expect(shortcut().attributes('aria-label')).toBe('Unread messages: 0');
        expect(shortcut().attributes('href')).toBe('/employer/messages?company_id=7');
        expect(wrapper.get('[data-test="post-job"]').attributes('href')).toBe('/employer/jobs/new?company_id=7');

        secondInbox.resolve({ data: [], headers: { 'x-unread-count': '3' } });
        secondNotices.resolve({ data: { data: [], meta: { unread: 1 } } });
        await flushPromises();
        expect(shortcut().attributes('aria-label')).toBe('Unread messages: 3');
        wrapper.unmount();
    });

    it('loads live dashboard aggregates in the selected-company context and preserves it when navigating', async () => {
        const fallback = api.get.getMockImplementation();
        api.get.mockImplementation(async (path, config) => {
            if (path === '/v1/employer/dashboard') return { data: { data: {
                company: { name: config.params.company_id === '7' ? 'Second company' : 'First company', id: 7 },
                metrics: { active_jobs: 3, new_applications: 2, candidates: 8, interviews: 1, offers: 0, accepted_offers: 0, hires: 0, applications: 11 },
                latest_applications: [],
                can_manage_jobs: true,
                vacancies: { active: config.params.company_id === '7' ? 3 : 1, draft: 1, paused: 2, closed: 4 },
                hiring: { new_applications: 2, reviewing: 8, shortlisted: 2, interviews: 1, offers: null, hired: 0 },
                operations: { overdue_tasks: 2, unread_messages: 1 },
                insights: config.params.company_id === '7' ? {
                    application_conversion_rate: 12.5,
                    trend: [{ month: '2026-03', applications: 11, hires: 0, publications: 3 }],
                    jobs: [],
                } : null,
                activity: [],
            } } };
            return fallback(path, config);
        });

        const { wrapper, router } = await mountApp({ path: '/employer?company_id=7', user: USERS.employer });
        expect(wrapper.text()).toContain('Recruitment activity for Second company');
        expect(wrapper.findAll('[data-test="stat-value"]').map((node) => node.text())).toEqual(['3', '1', '2', '4', '2', '8', '2', '1', '0']);
        expect(wrapper.text()).toContain('12.5%');
        await vi.waitFor(() => expect(wrapper.findAll('[data-test="bar-chart"]')).toHaveLength(3));
        const publications = wrapper.get('[data-test="bar-chart"]');
        expect(publications.find('[data-test="chart-legend"]').text()).toBe('Vacancies');
        expect(publications.find('[data-test="chart-bar"] title').text()).toContain('March 2026 · Vacancies 3');
        expect(publications.find('details table').text()).toContain('March 2026');
        expect(wrapper.find('main a[href="/employer/offers?company_id=7"]').exists()).toBe(false);
        expect(wrapper.find('main a[href="/employer/pipeline?company_id=7"]').exists()).toBe(true);
        await router.push('/employer?company_id=2');
        await flushPromises();
        expect(wrapper.text()).toContain('Recruitment activity for First company');
        expect(wrapper.findAll('[data-test="bar-chart"]')).toHaveLength(0);
        wrapper.unmount();
    });

    it('moves an applicant using the keyboard-operable stage selector in the active company', async () => {
        const fallback = api.get.getMockImplementation();
        const application = { id: 21, candidate: { name: 'Taylor Applicant' }, job: { title: 'Engineer' }, allowed_stage_keys: ['review'] };
        let moved = false;
        api.get.mockImplementation(async (path, config) => {
            if (path === '/v1/employer/jobs') return { data: { data: [] } };
            if (path === '/v1/employer/pipeline') return { data: {
                data: [
                    { key: 'new', name: 'New', count: moved ? 0 : 1, applications: moved ? [] : [application] },
                    { key: 'review', name: 'Review', count: moved ? 1 : 0, applications: moved ? [application] : [] },
                ],
                meta: { can_move_cards: true },
            } };
            return fallback(path, config);
        });
        api.patch.mockImplementation(async () => { moved = true; return { data: { data: application } }; });

        const { wrapper } = await mountApp({ path: '/employer/pipeline?company_id=7', user: USERS.employer });
        await wrapper.get('li[draggable="true"] select').setValue('review');
        await flushPromises();
        expect(api.patch).toHaveBeenCalledWith('/v1/employer/applications/21/stage', { stage_key: 'review' }, { params: { company_id: '7' } });
        expect(wrapper.get('[aria-label="Recruitment pipeline"] section:nth-child(2)').text()).toContain('Taylor Applicant');
        wrapper.unmount();
    });
});
