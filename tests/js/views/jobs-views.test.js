import { describe, it, expect, vi } from 'vitest';
import JobCreate from '@/views/Jobs/JobCreate.vue';
import JobIndex from '@/views/Jobs/JobIndex.vue';
import HomeView from '@/views/HomeView.vue';
import { useJobStore } from '@/stores/job';
import api from '@/services/api';
import { mountPage, respondByUrl, httpError, deferred, makeJob, employer, flushPromises } from '../helpers';

vi.mock('@/services/api', async (importOriginal) => ({
    ...(await importOriginal()),
    default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() },
}));

const options = { '/categories': [{ id: 1, name: 'Engineering' }], '/job-types': [{ id: 2, name: 'Full-time' }] };
const page = (jobs, meta = {}) => ({ data: jobs, meta: { current_page: 1, last_page: 1, total: jobs.length, ...meta } });

describe('JobCreate', () => {
    it('prefills the company, loads the options and posts the job with skill ids', async () => {
        vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });
        respondByUrl(api.get, { ...options, '/skills': [{ id: 5, name: 'C++' }] });
        api.post.mockResolvedValue({ data: { data: makeJob({ slug: 'cpp-engineer' }) } });
        const { wrapper, router } = await mountPage(JobCreate, { path: '/jobs/create', user: employer });

        expect(wrapper.find('#company_name').element.value).toBe('Acme Corp');
        expect(wrapper.find('#category').text()).toContain('Engineering');
        expect(wrapper.find('#type').text()).toContain('Full-time');

        await wrapper.find('#title').setValue('C++ Engineer');
        await wrapper.find('#company_name').setValue('Acme Inc');
        await wrapper.find('#category').setValue('1');
        await wrapper.find('#type').setValue('2');
        await wrapper.find('#location').setValue('Berlin');
        await wrapper.find('#salary_range').setValue('€80k');
        await wrapper.find('#description').setValue('Write fast code.');
        await wrapper.find('#job-skills').setValue('C++');
        await vi.advanceTimersByTimeAsync(300);
        await flushPromises();
        expect(api.get).toHaveBeenCalledWith('/skills', { params: { query: 'C++' } });
        await wrapper.find('[role="listbox"] button').trigger('click');

        await wrapper.find('form').trigger('submit');
        await flushPromises();

        expect(api.post).toHaveBeenCalledWith('/jobs', {
            title: 'C++ Engineer',
            company_name: 'Acme Inc',
            category_id: 1,
            job_type_id: 2,
            location: 'Berlin',
            salary_range: '€80k',
            description: 'Write fast code.',
            skills: [5],
        });
        // straight to the new job's page
        expect(router.currentRoute.value.fullPath).toBe('/jobs/cpp-engineer');
    });

    it('goes to the job list when the response has no slug', async () => {
        respondByUrl(api.get, options);
        api.post.mockResolvedValue({ data: {} });
        const { wrapper, router } = await mountPage(JobCreate, { path: '/jobs/create', user: { ...employer, company: null } });
        expect(wrapper.find('#company_name').element.value).toBe('');
        await wrapper.find('form').trigger('submit');
        await flushPromises();
        expect(api.post.mock.calls[0][1].skills).toEqual([]);
        expect(router.currentRoute.value.fullPath).toBe('/jobs');
    });

    it('shows 422 errors under each field', async () => {
        respondByUrl(api.get, options);
        const errors = {};
        for (const field of ['title', 'company_name', 'category_id', 'job_type_id', 'location', 'salary_range', 'description', 'skills']) errors[field] = [`${field} is invalid`];
        api.post.mockRejectedValue(httpError(422, { message: 'Invalid', errors }));
        const { wrapper, router } = await mountPage(JobCreate, { path: '/jobs/create', user: employer });
        await wrapper.find('form').trigger('submit');
        await flushPromises();
        for (const field of Object.keys(errors)) expect(wrapper.text()).toContain(`${field} is invalid`);
        expect(wrapper.find('[data-test="submit-error"]').exists()).toBe(false);
        expect(router.currentRoute.value.fullPath).toBe('/jobs/create');

        api.post.mockRejectedValue(httpError(422, {}));
        await wrapper.find('form').trigger('submit');
        await flushPromises();
        expect(wrapper.text()).not.toContain('title is invalid');
    });

    it('regression: job form shows a general error when posting fails', async () => {
        respondByUrl(api.get, options);
        api.post.mockRejectedValue(httpError(403, { message: 'This action is only available to employers.' }));
        const { wrapper } = await mountPage(JobCreate, { path: '/jobs/create', user: employer });
        await wrapper.find('form').trigger('submit');
        await flushPromises();
        expect(wrapper.find('[data-test="submit-error"]').text()).toBe('This action is only available to employers.');
    });

    it('disables the submit button while posting and reports option load failures', async () => {
        respondByUrl(api.get, { '/categories': httpError(500), '/job-types': [] });
        const pending = deferred();
        api.post.mockReturnValue(pending.promise);
        const { wrapper } = await mountPage(JobCreate, { path: '/jobs/create', user: employer });
        expect(wrapper.find('[data-test="submit-error"]').text()).toBe('Could not load categories and job types.');

        await wrapper.find('form').trigger('submit');
        expect(wrapper.find('button[type="submit"]').attributes('disabled')).toBeDefined();
        pending.resolve({ data: { data: makeJob() } });
        await flushPromises();
    });
});

describe('JobIndex', () => {
    it('loads page 1 with the filters and shows the jobs', async () => {
        respondByUrl(api.get, { ...options, '/jobs': page([makeJob(), makeJob({ id: 43, slug: 'other', title: 'Other' })]) });
        const { wrapper } = await mountPage(JobIndex, { path: '/jobs' });
        expect(api.get).toHaveBeenCalledWith('/jobs', { params: { page: 1, search: '', category_id: '', type: '' } });
        expect(wrapper.findAll('h3').map((h) => h.text())).toEqual(['Senior Laravel Developer', 'Other']);
        expect(wrapper.text()).not.toContain('No jobs found');
        expect(wrapper.text()).not.toContain('Page 1 of');
    });

    it('regression: the job list always starts at page 1', async () => {
        respondByUrl(api.get, { ...options, '/jobs': page([]) });
        // the store is still on page 4 from an earlier visit
        const { wrapper } = await mountPage(JobIndex, { path: '/jobs', before: () => { useJobStore().pagination.currentPage = 4; } });
        const jobCalls = api.get.mock.calls.filter(([url]) => url === '/jobs');
        expect(jobCalls).toHaveLength(1);
        expect(jobCalls[0][1].params.page).toBe(1);
        expect(wrapper.text()).toContain('No jobs found matching your criteria.');
    });

    it('re-queries from page 1 when the filters change', async () => {
        vi.useFakeTimers();
        respondByUrl(api.get, { ...options, '/jobs': page([]) });
        const { wrapper } = await mountPage(JobIndex, { path: '/jobs' });
        await wrapper.find('#search').setValue('vue');
        vi.advanceTimersByTime(300);
        await flushPromises();
        expect(api.get).toHaveBeenLastCalledWith('/jobs', { params: { page: 1, search: 'vue', category_id: '', type: '' } });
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
        expect(api.get).toHaveBeenLastCalledWith('/jobs', { params: { page: 2, search: '', category_id: '', type: '' } });
        expect(wrapper.text()).toContain('Page 2 of 3');

        await pageButton('Previous').trigger('click');
        await flushPromises();
        expect(api.get).toHaveBeenLastCalledWith('/jobs', { params: { page: 1, search: '', category_id: '', type: '' } });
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
    it('shows up to eight featured jobs from page 1', async () => {
        const jobs = Array.from({ length: 10 }, (_, i) => makeJob({ id: i + 1, slug: `job-${i + 1}`, title: `Job ${i + 1}` }));
        api.get.mockResolvedValue({ data: page(jobs) });
        const { wrapper } = await mountPage(HomeView, { path: '/', before: () => { useJobStore().pagination.currentPage = 3; } });
        expect(api.get).toHaveBeenCalledWith('/jobs', { params: { page: 1 } });
        expect(wrapper.findAll('h3')).toHaveLength(8);
        expect(wrapper.find('h1').text()).toBe('Find Your Dream Job Today');
        expect(wrapper.get('img[src*="hero_background"]').attributes('alt')).toBe('');
        expect(new Set(wrapper.findAll('a[href^="/jobs/job-"]').map((link) => link.attributes('href'))).size).toBe(8);
        expect(wrapper.findAll('a').map((a) => a.attributes('href'))).toEqual(expect.arrayContaining(['/jobs', '/register']));
    });
});
