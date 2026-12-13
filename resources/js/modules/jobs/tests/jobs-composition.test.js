import { describe, expect, it, vi } from 'vitest';
import api from '@/api/client';
import JobDetailView from '@/modules/jobs/pages/JobDetailView.vue';
import JobDiscoveryView from '@/modules/jobs/pages/JobDiscoveryView.vue';
import JobsView from '@/modules/jobs/pages/JobsView.vue';
import { employer, flushPromises, makeJob, mountPage, respondByUrl } from '../../../../../tests/js/helpers';

vi.mock('@/api/client', async (importOriginal) => ({
    ...(await importOriginal()),
    default: { get: vi.fn(), post: vi.fn(), patch: vi.fn() },
}));

describe('Job page components', () => {
    it('links directory sections to the selected category, skill, company and profession', async () => {
        respondByUrl(api.get, {
            '/v1/public/job-discovery/categories/4': { data: {
                root: 'categories', kind: 'categories', page: 1, last_page: 1, jobs_count: 1,
                hierarchy: [{ id: 4, name: 'Engineering', kind: 'categories' }],
                filters: { category_id: 4 }, children: [], cities: [], categories: [],
                popular_professions: [{ id: 9, name: 'Engineer', jobs_count: 1 }],
                skills: [{ id: 8, name: 'Welding' }],
                companies: [{ id: 7, name: 'Industry', slug: 'industry', jobs_count: 1, verified: true }],
                latest_jobs: [makeJob()],
            } },
        });
        const { wrapper } = await mountPage(JobDiscoveryView, {
            path: '/job-categories/categories/4?lang=en', props: { root: 'categories' }, stubs: { OccupationPicker: true },
        });
        expect(wrapper.get('[aria-labelledby="job-discovery-roles"] a').attributes('href')).toBe('/job-categories/professions/9?lang=en');
        const target = new URL(wrapper.get('[aria-labelledby="job-discovery-skills"] a').attributes('href'), window.location.origin);
        expect(Object.fromEntries(target.searchParams)).toEqual({ lang: 'en', category_id: '4', skills: '8' });
        expect(wrapper.get('[aria-labelledby="job-discovery-companies"] a').attributes('href')).toBe('/companies/industry');
        expect(wrapper.get('[aria-labelledby="job-discovery-openings"] h3').text()).toBe('Senior Laravel Developer');
        wrapper.unmount();
    });

    it('keeps company scope across management filters, sorting and card layout', async () => {
        const job = makeJob({ actions: [], lifecycle: 'active', priority: 'normal', salary: null });
        respondByUrl(api.get, { '/v1/employer/jobs': { data: [job], meta: { total: 1, current_page: 1, last_page: 1 } } });
        const { wrapper, router } = await mountPage(JobsView, { user: employer, path: '/employer/jobs?company_id=11' });
        await wrapper.get('#job-management-search').setValue('Developer');
        await wrapper.get('#job-management-status').setValue('active');
        await wrapper.get('form').trigger('submit');
        await flushPromises();
        await wrapper.get('#job-management-sort').setValue('title');
        await flushPromises();
        expect(router.currentRoute.value.query).toMatchObject({ company_id: '11', search: 'Developer', lifecycle: 'active', sort: 'title' });
        await wrapper.findAll('button[aria-pressed]').find((item) => item.text() === 'Cards').trigger('click');
        const card = wrapper.get('[data-test="job-management-card"]');
        expect(card.get('h2 a').attributes('href')).toBe('/employer/jobs/42?company_id=11');
        expect(card.find('input[type="checkbox"]').exists()).toBe(false);
        wrapper.unmount();
    });

    it('submits the selected recruiter and vacancy count, then reads the updated targets', async () => {
        const endpoint = '/v1/employer/jobs/42/recruitment';
        const targets = { assigned_to: null, openings: 1, priority: 'normal', can_manage: true, remaining: 1 };
        respondByUrl(api.get, {
            '/v1/employer/jobs/42': { data: makeJob({ lifecycle: 'active', actions: ['assign', 'pause'] }) },
            [endpoint]: () => ({ data: { ...targets } }),
            '/v1/employer/team/eligible': { data: [{ id: 7, name: 'Recruiter' }] },
        });
        api.patch.mockImplementation(async (_, values) => {
            Object.assign(targets, values);
            return { data: { data: targets } };
        });
        const { wrapper } = await mountPage(JobDetailView, {
            user: employer, path: '/employer/jobs/42?company_id=11', stubs: { RecruitmentDocuments: true },
        });
        await wrapper.get('[name="assigned_to"]').setValue('7');
        await wrapper.get('[name="openings"]').setValue('3');
        await wrapper.findAll('form').find((form) => form.find('[name="openings"]').exists()).trigger('submit');
        await flushPromises();
        expect(api.patch).toHaveBeenCalledWith(endpoint, { assigned_to: 7, priority: 'normal', openings: 3 }, { params: { company_id: '11' } });
        expect(api.get.mock.calls.filter(([url]) => url === endpoint)).toHaveLength(2);
        expect(wrapper.get('[name="openings"]').element.value).toBe('3');
        wrapper.unmount();
    });
});
