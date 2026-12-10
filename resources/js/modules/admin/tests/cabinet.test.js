import { beforeEach, describe, expect, it, vi } from 'vitest';
import { DOMWrapper } from '@vue/test-utils';
import api from '@/api/client';
import { platformUiDefaults } from '@/composables/usePlatformUi';
import { admin, flushPromises, mountApp } from '../../../../../tests/js/audiences/helpers';

vi.mock('@/api/client', async (importOriginal) => ({
    ...(await importOriginal()),
    default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), patch: vi.fn(), delete: vi.fn() },
}));

const ok = (data, meta) => Promise.resolve({ data: { data, meta } });
const stats = {
    metrics: {
        users: 9, candidates: 6, employers: 2, users_active: 8, users_blocked: 1, companies: 2, companies_pending: 1,
        jobs_active: 3, jobs_closed: 1, jobs_expired: 0, jobs_archived: 0, jobs_draft: 0, jobs_paused: 0,
        applications: 11, submitted_resumes: 10, managed_resumes: 2, hires: 1, reports_open: 3, average_days_to_close: null,
    },
    registrations: { today: 2, week: 3, month: 4, year: 7 },
    registration_trend: [{ label: 'Dec', value: 4 }],
    occupations: [{ label: 'Engineering', value: 3 }],
    skills: [], countries: [], cities: [], languages: [],
};

beforeEach(() => {
    vi.clearAllMocks();
    api.get.mockImplementation((path) => {
        if (path === '/v1/admin/dashboard') return ok(stats);
        if (path === '/v1/admin/dashboard-filters') return ok({ categories: [{ id: 8, name: 'Engineering' }], companies: [] });
        return ok([]);
    });
});

describe('admin screens', () => {
    it('renders actual dashboard figures and applies API filters', async () => {
        const { wrapper } = await mountApp({ path: '/admin', user: admin });
        expect(wrapper.findAll('[data-test="stat-card"]').map((card) => card.text())).toEqual([
            'Users9', 'Companies2', 'Active jobs3', 'Applications11', 'Open complaints3',
        ]);
        expect(wrapper.find('.admin-main').text()).toContain('Engineering');
        const selects = wrapper.find('form[aria-label="Statistics filters"]').findAll('select');
        await selects[0].setValue('year');
        await selects[1].setValue('8');
        await wrapper.find('form[aria-label="Statistics filters"]').trigger('submit');
        await flushPromises();

        expect(api.get).toHaveBeenLastCalledWith('/v1/admin/dashboard', expect.objectContaining({ params: { period: 'year', category: 8 } }));
        expect(wrapper.find('[data-test="placeholder"]').exists()).toBe(false);
        wrapper.unmount();
    });

    it('opens a user and sends only the selected account action', async () => {
        const user = { id: 14, name: 'Fixture Candidate', email: 'fixture@example.com', role: 'candidate', status: 'active' };
        api.get.mockImplementation((path) => {
            if (path === '/v1/admin/users') return ok([user], { current_page: 1, last_page: 1, total: 1 });
            if (path === '/v1/admin/users/14') return ok({ ...user, history: [], active_sessions: { available: true, sessions: [] } });
            return ok([]);
        });
        api.patch.mockResolvedValue({ data: { data: user } });
        const { wrapper } = await mountApp({ path: '/admin/users', user: admin });
        await wrapper.find('[data-test="data-row"] button').trigger('click');
        await flushPromises();

        const details = new DOMWrapper(document.body).get('[role="dialog"]');
        expect(details.text()).toContain('Fixture Candidate');
        expect(details.text()).not.toContain('Change role');
        await details.find('select').setValue('block');
        await details.get('input[name="reason"]').setValue('Confirmed duplicate spam account');
        await details.find('form').trigger('submit');
        await flushPromises();

        expect(api.patch).toHaveBeenCalledWith('/v1/admin/users/14', { action: 'block', reason: 'Confirmed duplicate spam account' }, undefined);
        expect(details.text()).toContain('Change saved.');
        wrapper.unmount();
    });

    it('keeps sensitive record review controls out of the moderator workspace', async () => {
        const report = { id: 13, target_type: 'message', target_id: 16, reason: 'spam', status: 'open', history: [] };
        api.get.mockImplementation((path) => {
            if (path === '/v1/admin/moderation') return ok([report]);
            if (path === '/v1/admin/moderation/13') return ok(report);
            return ok([]);
        });
        const { wrapper } = await mountApp({ path: '/admin/moderation', user: admin });
        await wrapper.find('[data-test="data-row"] button').trigger('click');
        await flushPromises();

        const details = new DOMWrapper(document.body).get('[role="dialog"]');
        expect(details.text()).toContain('Resolve complaint');
        expect(details.text()).not.toContain('Review reported message');
        expect(api.post).not.toHaveBeenCalled();
        wrapper.unmount();
    });

    it('renders settings and persists the admin form endpoint', async () => {
        const data = { registration_enabled: true, maintenance_banner: null, max_active_jobs_per_employer: 0, ...platformUiDefaults };
        const updated = { ...data, registration_enabled: false, ui_density: 'comfortable' };
        api.get.mockImplementation((path) => path === '/v1/admin/settings' ? ok(data) : ok([]));
        api.patch.mockResolvedValue({ data: { data: updated } });
        const { wrapper } = await mountApp({ path: '/admin/settings', user: admin });
        await wrapper.find('input[type="checkbox"]').setValue(false);
        await wrapper.get('select[name="ui_density"]').setValue('comfortable');
        await wrapper.find('.admin-main form').trigger('submit');
        await flushPromises();

        expect(api.patch).toHaveBeenCalledWith('/v1/admin/settings', updated, undefined);
        expect(wrapper.text()).toContain('Settings saved.');
        wrapper.unmount();
    });
});
