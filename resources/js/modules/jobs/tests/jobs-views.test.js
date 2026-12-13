import { describe, it, expect, vi } from 'vitest';
import JobIndex from '@/modules/jobs/pages/JobIndex.vue';
import HomeView from '@/modules/public/pages/HomeView.vue';
import { useLanguageStore } from '@/stores/language';
import api from '@/api/client';
import { mountPage, respondByUrl, httpError, deferred, makeJob, flushPromises } from '../../../../../tests/js/helpers';

vi.mock('@/api/client', async (importOriginal) => ({
    ...(await importOriginal()),
    default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() },
}));

const options = {
    '/v1/public/references/categories': { data: [{ id: 1, name: 'Engineering' }] },
    '/v1/public/references/employment_types': { data: [{ id: 2, name: 'Full-time' }] },
    '/v1/public/references/work_formats': { data: [{ id: 4, name: 'Hybrid', code: 'hybrid' }] },
};
const page = (jobs, meta = {}) => ({ data: jobs, meta: { current_page: 1, last_page: 1, total: jobs.length, ...meta } });

describe('JobIndex', () => {
    const lastSearch = () => api.get.mock.calls.filter(([url]) => url === '/jobs').at(-1)?.[1]?.params;
    const mountSearch = () => mountPage(JobIndex, { path: '/jobs', stubs: { teleport: true } });
    const openFilters = async (wrapper) => {
        await wrapper.get('.job-filter-trigger button').trigger('click');
        await vi.dynamicImportSettled();
        await flushPromises();
        return wrapper.get('.job-filter-form');
    };

    it('loads page 1 with the filters and shows the jobs', async () => {
        respondByUrl(api.get, { ...options, '/jobs': page([makeJob(), makeJob({ id: 43, slug: 'other', title: 'Other' })]) });
        const { wrapper } = await mountPage(JobIndex, { path: '/jobs' });
        expect(lastSearch()).toEqual({ page: 1 });
        expect(wrapper.findAll('h3').map((h) => h.text())).toEqual(['Senior Laravel Developer', 'Other']);
        expect(wrapper.text()).not.toContain('No jobs found');
        expect(wrapper.text()).not.toContain('Page 1 of');
    });

    it('regression: the job list always starts at page 1', async () => {
        respondByUrl(api.get, { ...options, '/jobs': page([]) });
        const { wrapper } = await mountPage(JobIndex, { path: '/jobs' });
        const jobCalls = api.get.mock.calls.filter(([url]) => url === '/jobs');
        expect(jobCalls).toHaveLength(1);
        expect(jobCalls[0][1].params.page).toBe(1);
        expect(wrapper.text()).toContain('No vacancies are open right now.');
    });

    it('re-queries from page 1 when the filters change', async () => {
        respondByUrl(api.get, { ...options, '/jobs': page([]) });
        const { wrapper } = await mountPage(JobIndex, { path: '/jobs' });
        await wrapper.find('#search').setValue('vue');
        await wrapper.get('form[role="search"]').trigger('submit');
        await vi.dynamicImportSettled();
        await flushPromises();
        expect(lastSearch()).toEqual({ page: 1, q: 'vue' });
    });

    it('sorts the published amounts in EUR by default and preserves a selected period', async () => {
        respondByUrl(api.get, { ...options, '/jobs': page([]) });
        for (const [path, period] of [['/jobs', 'reported'], ['/jobs?salary_currency=EUR&salary_period=monthly', 'monthly']]) {
            const { wrapper } = await mountPage(JobIndex, { path });
            await wrapper.get('#job-search-sort').setValue('salary_desc');
            await flushPromises();
            expect(lastSearch()).toEqual({ page: 1, salary_currency: 'EUR', salary_period: period, sort: 'salary_desc' });
            wrapper.unmount();
        }
    });

    it('sends date-filter values without translating them', async () => {
        respondByUrl(api.get, { ...options, '/jobs': page([]) });
        const { wrapper } = await mountSearch();
        const form = await openFilters(wrapper);

        const date = form.get('#job-search-published');
        expect(date.get('option[value="7"]').text()).toBe('Last 7 days');
        expect(wrapper.get('#job-search-sort option[value="salary_desc"]').attributes('disabled')).toBeUndefined();
        await date.setValue('7');
        await form.trigger('submit');
        await flushPromises();
        expect(lastSearch()).toEqual({ page: 1, published_within: '7' });
    });

    it('sends stable category IDs and refreshes the label while a filter is active', async () => {
        respondByUrl(api.get, {
            ...options,
            '/v1/public/references/categories': ({ params }) => ({ data: [{ id: 1, name: params.locale === 'lt' ? 'Inžinerija' : 'Engineering' }] }),
            '/jobs': page([]),
        });
        const { wrapper, pinia } = await mountSearch();
        const form = await openFilters(wrapper);
        await form.get('#category').setValue('1');
        await form.trigger('submit');
        await flushPromises();
        expect(lastSearch()).toEqual({ page: 1, category_id: '1' });

        useLanguageStore(pinia).current = 'lt';
        await flushPromises();
        const category = (await openFilters(wrapper)).get('#category');
        expect(category.get('option:checked').text()).toBe('Inžinerija');
        expect(category.element.value).toBe('1');
    });

    it('pages back and forth', async () => {
        respondByUrl(api.get, {
            ...options,
            '/jobs': (config) => page([makeJob()], { current_page: config.params.page, last_page: 3, total: 30 }),
        });
        const { wrapper } = await mountPage(JobIndex, { path: '/jobs' });
        const pageButton = (label) => wrapper.findAll('button').find((button) => button.text() === label);
        const prev = pageButton('Previous');
        const next = pageButton('Next');
        expect(wrapper.text()).toContain('Page 1 of 3');
        expect(prev.attributes('disabled')).toBeDefined();

        await next.trigger('click');
        await flushPromises();
        expect(lastSearch()).toEqual({ page: 2 });
        expect(wrapper.text()).toContain('Page 2 of 3');

        await pageButton('Previous').trigger('click');
        await flushPromises();
        expect(lastSearch()).toEqual({ page: 1 });
    });

    it('shows loading and error states', async () => {
        const pending = deferred();
        api.get.mockImplementation(async (url) => (url === '/jobs' ? pending.promise : { data: [] }));
        const { wrapper } = await mountPage(JobIndex, { path: '/jobs' });
        expect(wrapper.text()).toContain('Loading jobs...');
        vi.spyOn(console, 'error').mockImplementation(() => {});
        pending.reject(httpError(500, { message: 'Server Error' }));
        await flushPromises();
        expect(wrapper.text()).toContain('Server Error');
        expect(wrapper.text()).not.toContain('No jobs found');
    });
});

describe('HomeView', () => {
    it('shows the public snapshot and guides without a decorative banner', async () => {
        respondByUrl(api.get, { ...options, '/v1/public/home': { data: {
            total_jobs: 8, latest_jobs: [makeJob()],
            categories: [{ id: 1, name: 'Engineering', jobs_count: 7 }],
            companies: [{ id: 2, name: 'Acme Corp', slug: 'acme', jobs_count: 5 }],
            cities: [{ name: 'Vilnius', country: 'LT', jobs_count: 2 }],
        } } });
        const { wrapper } = await mountPage(HomeView, { path: '/' });
        expect(wrapper.get('h1').text()).toBe('Find your next job');
        expect(wrapper.find('img[src*="hero_background"]').exists()).toBe(false);
        expect(wrapper.get('section[aria-labelledby="home-latest"] h3').text()).toBe('Senior Laravel Developer');
        expect(wrapper.get('a[href="/jobs?category_id=1"]').text()).toContain('Engineering');
        expect(wrapper.get('a[href="/jobs?city=Vilnius&country=LT"]').text()).toContain('Vilnius');
        expect(wrapper.get('a[href="/companies/acme"]').text()).toContain('Acme Corp');
        const links = wrapper.findAll('a').map((link) => link.attributes('href'));
        expect(links).toEqual(expect.arrayContaining(['/register/candidate', '/register/employer']));
        expect(wrapper.get('#home-faq').text()).toBe('Frequently asked questions');
    });

    it('accepts a compact search and carries all selected filters into the catalog', async () => {
        vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });
        respondByUrl(api.get, { ...options, '/v1/public/home': { data: { total_jobs: 0, latest_jobs: [], categories: [], companies: [], cities: [] } },
            '/v1/locations/search': { data: [{ id: 4, kind: 'city', name: 'Vilnius', country: { code: 'LT', name: 'Lithuania' }, region: { id: 3, name: 'Vilnius County' } }] },
        });
        const { wrapper, router } = await mountPage(HomeView, { path: '/' });
        await vi.dynamicImportSettled();
        await flushPromises();
        expect(wrapper.text()).toContain('No vacancies are open right now.');
        expect(wrapper.find('#home-companies').exists()).toBe(false);
        const keyword = wrapper.get('input[name="q"]');
        expect(keyword.attributes('maxlength')).toBe('150');
        await keyword.setValue('API developer');
        await wrapper.get('input[role="combobox"]').setValue('Viln');
        await vi.advanceTimersByTimeAsync(250);
        await vi.dynamicImportSettled();
        await flushPromises();
        await wrapper.get('[role="option"]').trigger('click');
        const revealFilters = wrapper.get('button[aria-controls="home-job-filters"]');
        expect(revealFilters.attributes('aria-expanded')).toBe('false');
        expect(wrapper.find('#category').exists()).toBe(false);
        await revealFilters.trigger('click');
        await vi.dynamicImportSettled();
        await flushPromises();
        expect(revealFilters.attributes('aria-expanded')).toBe('true');
        await wrapper.get('#category').setValue('1');
        await wrapper.get('#type').setValue('2');
        await wrapper.get('#work-mode').setValue('hybrid');
        await revealFilters.trigger('click');
        await revealFilters.trigger('click');
        await vi.dynamicImportSettled();
        await flushPromises();
        expect(wrapper.get('#category').element.value).toBe('1');
        await wrapper.get('form').trigger('submit');
        await flushPromises();
        expect(router.currentRoute.value.query).toEqual({
            q: 'API developer', category_id: '1', employment_type: '2', work_mode: 'hybrid',
            country_code: 'LT', region_id: '3', city_id: '4',
        });
    });
});
