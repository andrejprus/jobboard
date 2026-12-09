import { describe, it, expect, vi } from 'vitest';
import { h } from 'vue';
import JobCard from '@/components/job/JobCard.vue';
import JobFilters from '@/components/job/JobFilters.vue';
import Footer from '@/components/layout/Footer.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import api from '@/services/api';
import { mountPage, makeJob, respondByUrl, httpError } from '../helpers';

vi.mock('@/services/api', async (importOriginal) => ({
    ...(await importOriginal()),
    default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() },
}));

describe('JobCard', () => {
    it('shows the job and links to its details page', async () => {
        const { wrapper } = await mountPage(JobCard, { props: { job: makeJob() } });
        expect(wrapper.text()).toContain('Senior Laravel Developer');
        expect(wrapper.text()).toContain('Acme Corp');
        expect(wrapper.text()).toContain('Remote');
        expect(wrapper.text()).toContain('Full-time');
        expect(wrapper.text()).toContain('$100k - $120k');
        expect(wrapper.text()).toContain('2 hours ago');
        const links = wrapper.findAll('a');
        expect(links).toHaveLength(2);
        for (const link of links) expect(link.attributes('href')).toBe('/jobs/senior-laravel-developer');
        // initial instead of a logo
        expect(wrapper.text()).toContain('A');
        // the title's group-hover colour needs a `group` ancestor
        expect(wrapper.classes()).toContain('group');
    });

    it('shows the company logo and a salary placeholder', async () => {
        const job = makeJob({ salary_range: null, company: { id: 1, name: 'Logo Inc', logo: '/logo.png' } });
        const { wrapper } = await mountPage(JobCard, { props: { job } });
        expect(wrapper.find('img').attributes('src')).toBe('/logo.png');
        expect(wrapper.text()).toContain('Salary not specified');
    });

    it('regression: job card adds an ellipsis only when the description was cut', async () => {
        const short = await mountPage(JobCard, { props: { job: makeJob({ description: '<p>Short <b>text</b></p>' }) } });
        expect(short.wrapper.text()).toContain('Short text');
        expect(short.wrapper.text()).not.toContain('...');

        const long = await mountPage(JobCard, { props: { job: makeJob({ description: 'x'.repeat(200) }) } });
        expect(long.wrapper.text()).toContain(`${'x'.repeat(150)}...`);
        expect(long.wrapper.text()).not.toContain('x'.repeat(151));

        const empty = await mountPage(JobCard, { props: { job: makeJob({ description: null }) } });
        expect(empty.wrapper.text()).toContain('Senior Laravel Developer');
    });
});

describe('JobFilters', () => {
    const options = { '/categories': [{ id: 1, name: 'Engineering' }], '/job-types': { data: [{ id: 2, name: 'Contract' }] } };

    it('loads categories and job types (plain arrays or {data}) into the selects', async () => {
        respondByUrl(api.get, options);
        const { wrapper } = await mountPage(JobFilters);
        expect(api.get).toHaveBeenCalledWith('/categories');
        expect(api.get).toHaveBeenCalledWith('/job-types');
        expect(wrapper.find('#category').text()).toContain('Engineering');
        expect(wrapper.find('#type').text()).toContain('Contract');
    });

    it('logs and keeps empty options when they cannot be loaded', async () => {
        const consoleError = vi.spyOn(console, 'error').mockImplementation(() => {});
        api.get.mockRejectedValue(httpError(500));
        const { wrapper } = await mountPage(JobFilters);
        expect(consoleError).toHaveBeenCalledWith('Error fetching filter options', expect.any(Error));
        expect(wrapper.findAll('#category option')).toHaveLength(1);
    });

    it('emits the filters 300 ms after the last change (debounced)', async () => {
        vi.useFakeTimers();
        respondByUrl(api.get, options);
        const { wrapper } = await mountPage(JobFilters, { props: { initialFilters: { search: 'php', category_id: '', type: '' } } });
        expect(wrapper.find('#search').element.value).toBe('php');

        await wrapper.find('#search').setValue('laravel');
        await wrapper.find('#category').setValue('1');
        await wrapper.find('#type').setValue('2');
        vi.advanceTimersByTime(299);
        expect(wrapper.emitted('update:filters')).toBeUndefined();
        vi.advanceTimersByTime(1);

        const events = wrapper.emitted('update:filters');
        expect(events).toHaveLength(1);
        expect(events[0][0]).toEqual({ search: 'laravel', category_id: 1, type: 2 });
    });

    it('regression: job filters cancel a pending update on unmount', async () => {
        vi.useFakeTimers();
        respondByUrl(api.get, options);
        const { wrapper } = await mountPage(JobFilters);
        await wrapper.find('#search').setValue('vue');
        const emitted = wrapper.emitted();
        wrapper.unmount();
        vi.advanceTimersByTime(1000);
        expect(emitted['update:filters']).toBeUndefined();
    });
});

describe('Footer', () => {
    it('links to the main pages', async () => {
        const { wrapper } = await mountPage(Footer);
        const hrefs = wrapper.findAll('a').map((a) => a.attributes('href'));
        expect(hrefs).toEqual(expect.arrayContaining(['/', '/jobs', '/about', '/contact']));
        expect(wrapper.text()).toContain('Job Board, Inc.');
    });
});

describe('StatusBadge', () => {
    it.each([
        ['pending', 'bg-yellow-100'],
        ['reviewed', 'bg-blue-100'],
        ['rejected', 'bg-red-100'],
        ['hired', 'bg-green-100'],
        ['archived', 'bg-gray-100'],
    ])('styles %s applications', async (status, cls) => {
        const { wrapper } = await mountPage({ render: () => h(StatusBadge, { status }) });
        const badge = wrapper.find('[data-test="status-badge"]');
        expect(badge.text()).toBe(status);
        expect(badge.classes()).toContain(cls);
    });

    it('regression: reviewed applications get their own badge style', async () => {
        const { wrapper } = await mountPage({ render: () => h(StatusBadge, { status: 'reviewed' }) });
        const badge = wrapper.find('[data-test="status-badge"]');
        expect(badge.classes()).toEqual(expect.arrayContaining(['bg-blue-100', 'text-blue-800']));
        expect(badge.classes()).not.toContain('bg-gray-100');
    });
});
