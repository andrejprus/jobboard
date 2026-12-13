import { describe, it, expect, vi } from 'vitest';
import { h } from 'vue';
import JobCard from '@/components/jobs/JobCard.vue';
import JobFilters from '@/modules/jobs/components/JobFilters.vue';
import Footer from '@/components/navigation/Footer.vue';
import english from '@/localization/locales/en.json';
import UiStatusBadge from '@/components/data-display/UiStatusBadge.vue';
import api from '@/api/client';
import { mountPage, makeJob, respondByUrl, httpError, flushPromises } from '../helpers';

vi.mock('@/api/client', async (importOriginal) => ({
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

    it('falls back to a monogram and leaves unverified and unpaid cards free of badges', async () => {
        const job = makeJob({ salary_range: null, company: { id: 1, name: 'Logo Inc', logo: '/logo.png', verified: false } });
        const { wrapper } = await mountPage(JobCard, { props: { job } });
        expect(wrapper.find('img').attributes('src')).toBe('/logo.png');
        await wrapper.get('img').trigger('error');
        expect(wrapper.get('.ui-avatar').text()).toBe('LI');
        expect(wrapper.text()).not.toMatch(/unverified|verified/i);
        expect(wrapper.find('[data-test="job-salary"]').exists()).toBe(false);
    });

    it('shows the existing application instead of the apply action and keeps controls independent', async () => {
        const job = makeJob({ company: { id: 1, name: 'Logo Inc', verified: true } });
        const { wrapper } = await mountPage(JobCard, { props: {
            job, favorite: true, showApply: true, application: { id: 42, status: 'interview' },
        } });
        expect(wrapper.get('[data-test="job-application-status"]').text()).toContain('Interview');
        expect(wrapper.get('[data-test="job-apply"]').text()).toBe('View application');
        expect(wrapper.text()).toContain('Verified');
        expect(wrapper.find('a button, a a, button a, button button').exists()).toBe(false);
        await wrapper.get('[data-test="job-favorite"]').trigger('click');
        expect(wrapper.emitted('favorite')).toHaveLength(1);
    });

    it('sends guests to sign in only for applications submitted on the platform', async () => {
        const job = makeJob();
        const { wrapper } = await mountPage(JobCard, { props: {
            job, favoriteLink: { name: 'login' }, showApply: true,
        } });
        const apply = wrapper.get('[data-test="job-apply"]');
        expect(apply.text()).toBe('Log in to apply');
        const redirect = new URL(apply.attributes('href'), 'https://jobboard.test');
        expect(redirect.pathname).toBe('/login');
        expect(redirect.searchParams.get('redirect')).toBe('/jobs/senior-laravel-developer?action=apply');
        await wrapper.setProps({ job: { ...job, card: { external_application: true } } });
        expect(apply.text()).toBe('Apply on the company website');
        expect(apply.attributes('href')).toBe('/jobs/senior-laravel-developer?action=apply');
        await wrapper.setProps({ job: { ...job, card: { application_deadline_passed: true } } });
        expect(wrapper.find('[data-test="job-apply"]').exists()).toBe(false);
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
    const categories = '/v1/public/references/categories';
    const employment = '/v1/public/references/employment_types';
    const options = {
        [categories]: { data: [{ id: 1, name: 'Engineering' }], meta: { current_page: 1, last_page: 1, total: 1 } },
        [employment]: { data: [{ id: 2, name: 'Contract' }] },
        '/v1/public/references/work_formats': { data: [] },
    };
    const mountFilters = (filters = {}) => mountPage(JobFilters, { props: { filters }, stubs: { teleport: true } });
    const open = async (wrapper) => {
        await wrapper.get('#category').trigger('click');
        await vi.dynamicImportSettled();
        await vi.waitFor(() => expect(wrapper.find('[data-occupation-id="1"]').exists()).toBe(true));
        await flushPromises();
    };

    it('loads localized categories on opening the dialog and job types in the select', async () => {
        respondByUrl(api.get, options);
        const { wrapper } = await mountFilters();
        const request = expect.objectContaining({ params: expect.objectContaining({ locale: 'en', page: 1, per_page: 50 }) });
        expect(api.get).toHaveBeenCalledWith(employment, request);
        expect(wrapper.find('#type').text()).toContain('Contract');
        expect(api.get).not.toHaveBeenCalledWith(categories, expect.anything());
        await open(wrapper);
        expect(api.get).toHaveBeenCalledWith(categories, expect.objectContaining({
            params: expect.objectContaining({ locale: 'en', page: 1, per_page: 20 }),
        }));
        expect(wrapper.get('dialog').text()).toContain('Engineering');
        wrapper.unmount();
    });

    it('keeps the selection empty after a failed request and allows retrying in the dialog', async () => {
        api.get.mockRejectedValue(httpError(500));
        const { wrapper } = await mountFilters();
        expect(wrapper.find('[role="alert"]').text()).toContain('Could not load catalog options.');
        await wrapper.get('#category').trigger('click');
        await vi.dynamicImportSettled();
        await vi.waitFor(() => expect(wrapper.find('dialog section button').exists()).toBe(true));
        expect(wrapper.findAll('dialog input[type=checkbox]')).toHaveLength(0);
        respondByUrl(api.get, options);
        await wrapper.get('dialog section button').trigger('click');
        await flushPromises();
        expect(wrapper.get('[data-occupation-id="1"]').element.checked).toBe(false);
        expect(wrapper.get('#category').element.value).toBe('');
        wrapper.unmount();
    });

    it('applies the selected filters as one update', async () => {
        respondByUrl(api.get, options);
        const { wrapper } = await mountFilters({ q: 'php' });

        await wrapper.get('#type').setValue('2');
        await open(wrapper);
        await wrapper.get('[data-occupation-id="1"]').setValue(true);
        await flushPromises();
        expect(wrapper.emitted('apply')).toBeUndefined();
        await wrapper.get('[data-test="occupation-filter-apply"]').trigger('click');
        await flushPromises();
        expect(wrapper.emitted('apply')).toEqual([[{ q: 'php', category_ids: ['1'], employment_type: '2' }]]);
        wrapper.unmount();
    });

    it('restores applied filters from navigation and discards unapplied changes on closing', async () => {
        respondByUrl(api.get, options);
        const { wrapper } = await mountFilters({ category_id: '1' });
        expect(wrapper.get('#category').element.value).toBe('1');
        await open(wrapper);
        expect(wrapper.get('[data-occupation-id="1"]').element.checked).toBe(true);
        await wrapper.get('[data-test="occupation-filter-clear"]').trigger('click');
        await flushPromises();
        expect(wrapper.get('[data-occupation-id="1"]').element.checked).toBe(false);
        await wrapper.get('[data-test="occupation-filter-cancel"]').trigger('click');
        expect(wrapper.get('#category').element.value).toBe('1');
        await wrapper.setProps({ filters: { category_ids: ['1'], employment_type: '2' } });
        expect(wrapper.get('#category').element.value).toBe('1');
        expect(wrapper.get('#type').element.value).toBe('2');
        await wrapper.get('#type').setValue('');
        const emitted = wrapper.emitted();
        wrapper.unmount();
        expect(emitted.apply).toBeUndefined();
    });
});

describe('Footer', () => {
    it('links to the main pages', async () => {
        const { wrapper } = await mountPage(Footer);
        const hrefs = wrapper.findAll('a').map((a) => a.attributes('href'));
        expect(hrefs).toEqual(expect.arrayContaining(['/jobs', '/companies', '/about', '/contact']));
        expect(wrapper.text()).not.toContain('GitHub');
        expect(wrapper.text()).toContain(english['navigation.footer.copyright'].replace('{appName}', 'Portal Fixture'));
    });
});

describe('UiStatusBadge', () => {
    it.each([
        ['pending', 'warning'],
        ['reviewed', 'info'],
        ['rejected', 'danger'],
        ['hired', 'success'],
        ['archived', 'neutral'],
    ])('styles %s applications', async (status, cls) => {
        const { wrapper } = await mountPage({ render: () => h(UiStatusBadge, { status }) });
        const badge = wrapper.find('[data-test="status-badge"]');
        expect(badge.text()).toBe(status[0].toUpperCase() + status.slice(1));
        expect(badge.attributes('data-tone')).toBe(cls);
    });

    it('regression: reviewed applications get their own badge style', async () => {
        const { wrapper } = await mountPage({ render: () => h(UiStatusBadge, { status: 'reviewed' }) });
        const badge = wrapper.find('[data-test="status-badge"]');
        expect(badge.attributes('data-tone')).toBe('info');
        expect(badge.text()).toBe('Reviewed');
    });

    it('shows a decorative glyph alongside a localized status label', async () => {
        const { wrapper } = await mountPage({
            render: () => h(UiStatusBadge, { status: 'paused', label: 'Приостановлена', icon: 'pause', variant: 'warning' }),
        });
        const badge = wrapper.get('[data-test="status-badge"]');
        expect(badge.text()).toBe('Приостановлена');
        expect(badge.attributes('data-tone')).toBe('warning');
        expect(badge.get('svg').attributes('aria-hidden')).toBe('true');
        expect(badge.find('.ui-badge-dot').exists()).toBe(false);
    });
});
