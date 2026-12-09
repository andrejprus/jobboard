import { beforeEach, describe, expect, it, vi } from 'vitest';
import api from '@/services/api';
import { USERS, flushPromises, mountApp, mockWorkspaceReads } from '../helpers';

vi.mock('@/services/api', async (importOriginal) => ({
    ...(await importOriginal()),
    default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), patch: vi.fn(), delete: vi.fn() },
}));

beforeEach(() => {
    vi.clearAllMocks();
    mockWorkspaceReads(USERS.employer);
});

describe('employer workspace', () => {
    it('loads live dashboard aggregates in the selected-company context and preserves it when navigating', async () => {
        const fallback = api.get.getMockImplementation();
        api.get.mockImplementation(async (path, config) => {
            if (path === '/v1/employer/dashboard') return { data: { data: {
                company: { name: config.params.company_id === '7' ? 'Second company' : 'First company', id: 7 },
                metrics: { active_jobs: 3, new_applications: 2, candidates: 8, interviews: 1, offers: 0, hires: 0, applications: 11 },
                latest_applications: [],
                can_manage_jobs: true,
            } } };
            return fallback(path, config);
        });

        const { wrapper, router } = await mountApp({ path: '/employer?company_id=7', user: USERS.employer });
        expect(wrapper.text()).toContain('Recruitment activity for Second company');
        expect(wrapper.findAll('[data-test="stat-value"]').map((node) => node.text())).toEqual(['3', '2', '8', '1', '0', '0']);
        expect(wrapper.find('main a[href="/employer/pipeline?company_id=7"]').exists()).toBe(true);
        await router.push('/employer?company_id=2');
        await flushPromises();
        expect(wrapper.text()).toContain('Recruitment activity for First company');
        wrapper.unmount();
    });

    it('moves an applicant using the keyboard-operable stage selector in the active company', async () => {
        const fallback = api.get.getMockImplementation();
        const application = { id: 21, candidate: { name: 'Taylor Applicant' }, job: { title: 'Engineer' } };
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
        expect(wrapper.get('[aria-label="Hiring stages"] section:nth-child(2)').text()).toContain('Taylor Applicant');
        wrapper.unmount();
    });
});
