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

const page = (jobs, meta = {}) => ({ data: jobs, meta: { current_page: 1, last_page: 1, total: jobs.length, ...meta } });
const options = {
    '/v1/public/references/categories': page([{ id: 1, name: 'Engineering' }]),
    '/v1/public/references/employment_types': { data: [{ id: 2, name: 'Full-time' }] },
    '/v1/public/references/work_formats': { data: [{ id: 4, name: 'Hybrid', code: 'hybrid' }] },
};

async function selectCategories(scope, ...ids) {
    await scope.get('#category').trigger('click');
    await vi.dynamicImportSettled();
    for (const id of ids) {
        const selector = `[data-occupation-id="${id}"]`;
        await vi.waitFor(() => expect(scope.find(selector).exists()).toBe(true));
        await scope.get(selector).setValue(true);
    }
    await scope.get('[data-test="occupation-filter-apply"]').trigger('click');
    await flushPromises();
}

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
            '/v1/public/references/categories': ({ params }) => page([{ id: 1, name: params.locale === 'lt' ? 'Inžinerija' : 'Engineering' }]),
            '/jobs': page([]),
        });
        const { wrapper, pinia } = await mountSearch();
        const form = await openFilters(wrapper);
        await selectCategories(form, 1);
        expect(lastSearch()).toEqual({ page: 1, category_ids: ['1'] });

        useLanguageStore(pinia).current = 'lt';
        await flushPromises();
        const category = (await openFilters(wrapper)).get('#category');
        expect(category.text()).toBe('Inžinerija');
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

    it('loads one result set when changing the filters and page together, and ignores a late response', async () => {
        const pending = deferred();
        const calls = [];
        api.get.mockImplementation(async (url, config) => {
            if (url !== '/jobs') return { data: [] };
            calls.push(config);
            if (config.params.q === 'slow') return pending.promise;
            return { data: page([makeJob({ title: 'Current result' })]) };
        });
        const { wrapper, router } = await mountPage(JobIndex, { path: '/jobs?q=slow&page=3' });
        await router.push({ name: 'jobs', query: { q: 'current', 'languages[]': ['lt', 'en'] } });
        await flushPromises();
        expect(calls.map(call => call.params)).toEqual([
            { q: 'slow', page: 3 },
            { q: 'current', languages: ['lt', 'en'], page: 1 },
        ]);
        expect(calls[0].signal.aborted).toBe(true);
        pending.resolve({ data: page([makeJob({ title: 'Stale result' })]) });
        await flushPromises();
        expect(wrapper.text()).toContain('Current result');
        expect(wrapper.text()).not.toContain('Stale result');
        await router.push({ name: 'jobs', query: { ...router.currentRoute.value.query, preview: 'senior-laravel-developer' } });
        await flushPromises();
        expect(calls).toHaveLength(2);
        expect(calls[1].signal.aborted).toBe(false);
        wrapper.unmount();
        expect(calls[1].signal.aborted).toBe(true);
    });

    it('cannot replace the newer address with an obsolete occupation code lookup', async () => {
        const delayed = deferred();
        api.get.mockImplementation(async (url) => {
            if (url.endsWith('references/professions')) return delayed.promise;
            return { data: page([makeJob()]) };
        });
        const { wrapper, router } = await mountPage(JobIndex, { path: '/jobs?profession_code=011002' });
        expect(lastSearch()).toBeUndefined();
        await router.push('/jobs?q=another');
        delayed.resolve({ data: { data: [{ id: 21, code: '011002' }] } });
        await flushPromises();
        expect(router.currentRoute.value.query).toEqual({ q: 'another' });
        expect(lastSearch()).toEqual({ q: 'another', page: 1 });
        wrapper.unmount();
    });

    it('shows loading and error states and bypasses the cache only on retry', async () => {
        const pending = deferred();
        api.get.mockImplementation(async (url) => (url === '/jobs' ? pending.promise : { data: [] }));
        const { wrapper, router } = await mountPage(JobIndex, { path: '/jobs' });
        expect(wrapper.text()).toContain('Loading jobs...');
        vi.spyOn(console, 'error').mockImplementation(() => {});
        pending.reject(httpError(500, { message: 'Server Error' }));
        await flushPromises();
        expect(wrapper.text()).toContain('Server Error');
        expect(wrapper.text()).not.toContain('No jobs found');
        respondByUrl(api.get, { ...options, '/jobs': page([makeJob()]) });
        await wrapper.get('[data-test="state-action"]').trigger('click');
        await flushPromises();
        expect(wrapper.text()).toContain('Senior Laravel Developer');
        await router.push('/jobs?q=another');
        await flushPromises();
        expect(api.get.mock.calls.filter(([url]) => url === '/jobs').map(([, config]) => config.fresh))
            .toEqual([undefined, true, undefined]);
        wrapper.unmount();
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

    it('keeps the active language, links to public searches and omits empty selections', async () => {
        respondByUrl(api.get, { ...options, '/v1/public/home': { data: {
            total_jobs: 18, total_hiring_companies: 0, latest_jobs: [], companies: [], categories: [], cities: [],
            popular_professions: [{ id: 33, name: 'Designer', jobs_count: 7 }],
            quick_counts: { today: 0, week: 11, salary: 5, remote: 0 },
        } } });
        const { wrapper } = await mountPage(HomeView, { path: '/?lang=en' });
        const links = wrapper.findAll('.home-quick-links a');
        expect(links.map(link => link.attributes('href'))).toEqual([
            '/jobs?published_within=7&lang=en', '/jobs?has_salary=1&lang=en',
        ]);
        expect(links.map(link => link.get('strong').text())).toEqual(['11', '5']);
        const role = wrapper.get('a[href="/jobs?profession_id=33&lang=en"]');
        expect(role.text()).toContain('Designer');
        expect(role.get('.sr-only').text()).toBe('7 open vacancies');
        expect(wrapper.find('#home-categories, #home-cities, #home-companies').exists()).toBe(false);
        expect(wrapper.text()).not.toContain('Hiring companies · 0');
    });

    it('accepts a compact search and carries all selected filters into the catalog', async () => {
        vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });
        respondByUrl(api.get, { ...options, '/v1/public/home': { data: { total_jobs: 0, latest_jobs: [], categories: [], companies: [], cities: [] } },
            '/v1/locations/search': { data: [{ id: 4, kind: 'city', name: 'Vilnius', country: { code: 'LT', name: 'Lithuania' }, region: { id: 3, name: 'Vilnius County' } }] },
        });
        const { wrapper, router } = await mountPage(HomeView, { path: '/', stubs: { teleport: true } });
        await vi.dynamicImportSettled();
        await flushPromises();
        expect(wrapper.text()).toContain('No vacancies are open right now.');
        expect(wrapper.find('#home-companies, .home-directories, .home-quick-links').exists()).toBe(false);
        const keyword = wrapper.get('input[name="q"]');
        expect(keyword.attributes('maxlength')).toBe('150');
        await keyword.setValue('API developer');
        await wrapper.get('input[role="combobox"][data-validation-field="location"]').setValue('Viln');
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
        await selectCategories(wrapper, 1);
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

    it('sends multiple categories from the home search as an array', async () => {
        respondByUrl(api.get, {
            ...options,
            '/v1/public/home': { data: { total_jobs: 0, latest_jobs: [], categories: [], companies: [], cities: [] } },
            '/v1/public/references/categories': page([{ id: 1, name: 'Engineering' }, { id: 3, name: 'Education' }]),
        });
        const { wrapper, router } = await mountPage(HomeView, { path: '/', stubs: { teleport: true } });
        await wrapper.get('button[aria-controls="home-job-filters"]').trigger('click');
        await vi.dynamicImportSettled();
        await selectCategories(wrapper, 1, 3);
        expect(wrapper.get('#category').element.value).toBe('1,3');
        await wrapper.get('form').trigger('submit');
        await vi.dynamicImportSettled();
        await flushPromises();
        expect(wrapper.findAll('.form-error').map(field => field.text())).toEqual([]);
        expect(router.currentRoute.value.query['category_ids[]']).toEqual(['1', '3']);
        expect(router.currentRoute.value.query.category_id).toBeUndefined();
    });
});
