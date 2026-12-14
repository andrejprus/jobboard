import { DOMWrapper } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import api from '@/api/client';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import { admin, flushPromises, mountApp } from '../../../../../tests/js/audiences/helpers';

vi.mock('@/api/client', async (importOriginal) => ({
    ...(await importOriginal()),
    default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), patch: vi.fn(), delete: vi.fn() },
}));

function overview(users, occupation) {
    return {
        metrics: {
            users, candidates: 3, employers: 2, users_active: users - 1, users_blocked: 1, companies: 2, companies_pending: 1,
            jobs_active: 5, jobs_closed: 1, jobs_expired: 0, jobs_archived: 0, jobs_draft: 0, jobs_paused: 0,
            applications: 11, submitted_resumes: 10, managed_resumes: 2, hires: 1, reports_open: 3, average_days_to_close: null,
        },
        registrations: { today: 2, week: 3, month: 4, year: 7 },
        registration_trend: [{ label: '2026-02-01', value: 4 }],
        occupations: [{ label: occupation, value: 5 }],
        skills: [], countries: [], cities: [], languages: [],
    };
}

const dashboard = vi.fn();
const filters = vi.fn();
const pendingNotice = 'Apply the filters to update the statistics.';
const destinations = ['users', 'companies', 'jobs', 'applications', 'moderation', 'monitoring', 'verification'];
const locations = {
    '/v1/countries': [{ code: 'LT', name: 'Lithuania', regions_count: 1 }],
    '/v1/countries/LT/regions': [{ id: 71, name: 'Kaunas County' }],
    '/v1/regions/71/cities': [{ id: 144, name: 'Kaunas', region_id: 71 }],
};

beforeEach(() => {
    vi.clearAllMocks();
    dashboard.mockReset().mockResolvedValue(overview(41, 'Surveying'));
    filters.mockReset().mockResolvedValue({ categories: [{ id: 8, name: 'Engineering' }], companies: [{ id: 17, name: 'Atlas Group' }] });
    api.get.mockImplementation(async (path, options) => {
        if (path === '/v1/admin/dashboard') return { data: { data: await dashboard(options.params) } };
        if (path === '/v1/admin/dashboard-filters') return { data: { data: await filters() } };
        return { data: { data: locations[path] ?? [] } };
    });
});

async function openDashboard(path = '/admin', user = admin) {
    const { wrapper, pinia } = await mountApp({ path, user, attachTo: document.body });
    useLanguageStore(pinia).languages = [
        { code: 'en', name: 'English', native_name: 'English' },
        { code: 'lt', name: 'Lithuanian', native_name: 'Lietuvių' },
    ];
    await flushPromises();
    return wrapper.get('.admin-main');
}

async function chooseCategory(form) {
    await form.get('[data-test="occupation-filter-open"]').trigger('click');
    await vi.dynamicImportSettled();
    const dialog = new DOMWrapper(document.body).get('[role="dialog"]');
    await vi.waitFor(() => expect(dialog.find('[data-occupation-id="8"]').exists()).toBe(true));
    await dialog.get('[data-occupation-id="8"]').setValue(true);
    await dialog.get('[data-test="occupation-filter-apply"]').trigger('click');
    expect(form.get('[data-test="occupation-filter-open"]').text()).toContain('Engineering');
}

async function click(button) {
    await button.trigger('click');
    await flushPromises();
}

function retry(main) {
    return click(main.findAll('button').find((button) => button.text() === 'Retry'));
}

describe('admin dashboard filters', () => {
    it.each([
        ['/admin', 'Platform dashboard'],
        ['/admin/analytics', 'Analytics'],
    ])('applies the draft only on submit and immediately resets the results on %s', async (path, heading) => {
        const main = await openDashboard(path);
        expect(main.get('h1').text()).toBe(heading);
        const form = main.get('form[data-test="dashboard-filters"]');
        const period = form.get('select[name="period"]');
        const locale = form.get('select[name="locale"]');
        const company = form.get('select[name="company"]');
        expect([...period.element.options].map((option) => option.value)).toEqual(['all', 'today', 'week', 'month', 'year']);
        expect([...locale.element.options].map((option) => option.value)).toEqual(['', 'en', 'lt']);
        expect(form.get('[data-test="dashboard-reset"]').element.disabled).toBe(true);
        expect(main.get('[data-test="stat-card"]').text()).toBe('Users41');
        expect(main.text()).toContain('Surveying');

        await period.setValue('week');
        await locale.setValue('lt');
        await company.setValue('17');
        await chooseCategory(form);
        expect(form.text()).toContain(pendingNotice);
        expect(dashboard.mock.calls).toEqual([[{ period: 'all' }]]);
        dashboard.mockResolvedValueOnce(overview(12, 'Aviation'));
        await click(form.get('[data-test="dashboard-apply"]'));
        expect(dashboard).toHaveBeenLastCalledWith({ period: 'week', locale: 'lt', company: 17, category: 8 });
        expect(form.text()).not.toContain(pendingNotice);
        expect(main.get('[data-test="stat-card"]').text()).toBe('Users12');
        expect(main.text()).toContain('Aviation');
        expect(main.text()).not.toContain('Surveying');

        await click(form.get('[data-test="dashboard-reset"]'));
        expect(dashboard).toHaveBeenCalledTimes(3);
        expect(dashboard).toHaveBeenLastCalledWith({ period: 'all' });
        expect(period.element.value).toBe('all');
        expect(locale.element.value).toBe('');
        expect(company.element.value).toBe('');
        expect(form.get('[data-test="occupation-filter-open"]').text()).not.toContain('Engineering');
        expect(form.get('[data-test="dashboard-reset"]').element.disabled).toBe(true);
        expect(main.get('[data-test="stat-card"]').text()).toBe('Users41');
        expect(main.text()).not.toContain('Aviation');
    });

    it('sends the selected location identifiers and clears the whole location on reset', async () => {
        const main = await openDashboard();
        const form = main.get('form[data-test="dashboard-filters"]');
        const inputs = form.findAll('input[role="combobox"]');
        for (const [index, label] of ['Lithuania', 'Kaunas County', 'Kaunas'].entries()) {
            inputs[index].element.focus();
            await flushPromises();
            const list = form.get(`[id="${inputs[index].attributes('aria-controls')}"]`);
            const option = list.get('[role="option"]');
            expect(option.text()).toContain(label);
            await click(option);
        }
        expect(dashboard).toHaveBeenCalledTimes(1);
        await click(form.get('[data-test="dashboard-apply"]'));
        expect(dashboard).toHaveBeenLastCalledWith({ period: 'all', country_code: 'LT', region_id: 71, city_id: 144 });
        await click(form.get('[data-test="dashboard-reset"]'));
        expect(dashboard).toHaveBeenLastCalledWith({ period: 'all' });
        expect(inputs.map((input) => input.element.value)).toEqual(['', '', '']);
    });

    it('keeps results during refresh and retries the failed submission independently of subsequent edits', async () => {
        const main = await openDashboard('/admin/analytics');
        const form = main.get('form[data-test="dashboard-filters"]');
        const period = form.get('select[name="period"]');
        const pending = Promise.withResolvers();
        dashboard.mockReturnValueOnce(pending.promise);
        await period.setValue('month');
        await click(form.get('[data-test="dashboard-apply"]'));
        expect(dashboard).toHaveBeenLastCalledWith({ period: 'month' });
        expect(form.get('[data-test="dashboard-reset"]').element.disabled).toBe(true);
        expect(main.get('[data-test="stat-card"]').text()).toBe('Users41');
        pending.reject({ response: { status: 503, data: { message: 'Statistics temporarily unavailable' } } });
        await flushPromises();
        expect(main.get('[role="alert"]').text()).toContain('Statistics temporarily unavailable');
        await period.setValue('year');
        expect(dashboard).toHaveBeenCalledTimes(2);
        dashboard.mockResolvedValueOnce(overview(27, 'Logistics'));
        await retry(main);
        expect(dashboard.mock.calls).toEqual([[{ period: 'all' }], [{ period: 'month' }], [{ period: 'month' }]]);
        expect(main.text()).not.toContain('Statistics temporarily unavailable');
        expect(main.get('[data-test="stat-card"]').text()).toBe('Users27');
        expect(period.element.value).toBe('year');
        expect(form.text()).toContain(pendingNotice);
        await click(form.get('[data-test="dashboard-apply"]'));
        expect(dashboard).toHaveBeenLastCalledWith({ period: 'year' });
    });

    it('retries the filter options independently without resubmitting the draft', async () => {
        filters.mockRejectedValueOnce({ response: { status: 503, data: { message: 'Options temporarily unavailable' } } });
        const main = await openDashboard();
        expect(main.text()).toContain('Options temporarily unavailable');
        expect(main.get('[data-test="stat-card"]').text()).toBe('Users41');
        const form = main.get('form[data-test="dashboard-filters"]');
        await form.get('select[name="period"]').setValue('today');
        await retry(main);
        expect(filters).toHaveBeenCalledTimes(2);
        expect(main.text()).not.toContain('Options temporarily unavailable');
        expect(form.get('select[name="company"]').text()).toContain('Atlas Group');
        expect(form.get('select[name="period"]').element.value).toBe('today');
        expect(dashboard.mock.calls).toEqual([[{ period: 'all' }]]);
    });

    it('refreshes labels and results for a new interface language without applying a pending profile language', async () => {
        const main = await openDashboard();
        const form = main.get('form[data-test="dashboard-filters"]');
        await form.get('select[name="period"]').setValue('today');
        await click(form.get('[data-test="dashboard-apply"]'));
        const locale = form.get('select[name="locale"]');
        await locale.setValue('en');
        filters.mockResolvedValueOnce({ categories: [], companies: [{ id: 17, name: 'Atlas grupė' }] });
        dashboard.mockResolvedValueOnce(overview(12, 'Geodezija'));
        useLanguageStore().current = 'lt';
        await flushPromises();
        expect(dashboard.mock.calls).toEqual([[{ period: 'all' }], [{ period: 'today' }], [{ period: 'today' }]]);
        expect(filters).toHaveBeenCalledTimes(2);
        expect(form.get('select[name="company"]').text()).toContain('Atlas grupė');
        expect(main.text()).toContain('Geodezija');
        expect(locale.element.value).toBe('en');
    });

    it.each(['/admin', '/admin/analytics'])('does not request statistics or options without overview access on %s', async (path) => {
        const main = await openDashboard(path, { ...admin, abilities: ['admin.users'] });
        expect(main.text()).toContain('Dashboard access is restricted');
        expect(main.find('form[data-test="dashboard-filters"]').exists()).toBe(false);
        expect(main.find('[data-test="stat-card"]').exists()).toBe(false);
        expect(filters).not.toHaveBeenCalled();
        expect(dashboard).not.toHaveBeenCalled();
    });

    it('removes results and cancels pending requests if overview access is revoked', async () => {
        dashboard.mockResolvedValueOnce({
            ...overview(41, 'Surveying'),
            technical: { database: { status: 'ok' }, storage: { status: 'ok' }, api_requests: 371, error_requests: 2 },
        });
        const main = await openDashboard();
        expect(main.text()).toContain('System health');
        expect(main.text()).toContain('API errors');
        for (const target of destinations) expect(main.find(`a[href="/admin/${target}"]`).exists()).toBe(true);

        const pending = Promise.withResolvers();
        dashboard.mockReturnValueOnce(pending.promise);
        await main.get('select[name="period"]').setValue('today');
        await click(main.get('[data-test="dashboard-apply"]'));
        const [, { signal }] = api.get.mock.calls.findLast(([path]) => path === '/v1/admin/dashboard');
        expect(signal.aborted).toBe(false);
        useAuthStore().setUser({ ...admin, abilities: ['admin.overview'] });
        await flushPromises();
        expect(main.text()).toContain('Surveying');
        expect(main.text()).not.toContain('System health');
        expect(main.text()).not.toContain('API errors');
        expect(signal.aborted).toBe(false);
        useAuthStore().setUser({ ...admin, abilities: ['admin.users'] });
        await flushPromises();
        expect(signal.aborted).toBe(true);
        expect(main.text()).not.toContain('System health');
        expect(main.text()).not.toContain('Surveying');
        pending.resolve(overview(33, 'Logistics'));
        await flushPromises();
        expect(main.text()).toContain('Dashboard access is restricted');
        expect(main.text()).not.toContain('Logistics');
        expect(main.find('[data-test="stat-card"]').exists()).toBe(false);
    });

    it('keeps statistics available without links to protected sections for overview-only administrators', async () => {
        const main = await openDashboard('/admin', { ...admin, abilities: ['admin.overview'] });
        expect(main.get('[data-test="stat-card"]').text()).toBe('Users41');
        expect(main.text()).not.toContain('System health');
        for (const target of destinations) expect(main.find(`a[href="/admin/${target}"]`).exists()).toBe(false);
    });
});
