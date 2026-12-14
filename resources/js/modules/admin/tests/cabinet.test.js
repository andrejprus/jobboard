import { beforeEach, describe, expect, it, vi } from 'vitest';
import { DOMWrapper } from '@vue/test-utils';
import api from '@/api/client';
import { platformUiDefaults } from '@/composables/usePlatformUi';
import { admin, flushPromises, mountApp } from '../../../../../tests/js/audiences/helpers';

vi.mock('@/api/client', async (importOriginal) => ({
    ...(await importOriginal()),
    default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), patch: vi.fn(), delete: vi.fn() },
}));

async function confirmAction() {
    const prompt = new DOMWrapper(document.body).get('[role="alertdialog"]');
    await prompt.get('.ui-dialog-footer button:last-child').trigger('click');
    await flushPromises();
}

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

function mockModerationRecord() {
    const report = { id: 13, target_type: 'message', target_id: 16, reason: 'spam', status: 'open', history: [] };
    api.get.mockImplementation((path) => {
        if (path === '/v1/admin/moderation') return ok([report]);
        if (path === '/v1/admin/moderation/13') return ok(report);
        return ok([]);
    });
}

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
        const filters = wrapper.get('form[aria-label="Statistics filters"]');
        await filters.get('select[name="period"]').setValue('year');
        await filters.get('[data-test="occupation-filter-open"]').trigger('click');
        await vi.dynamicImportSettled();
        const dialog = new DOMWrapper(document.body).get('[role="dialog"]');
        await vi.waitFor(() => expect(dialog.find('[data-occupation-id="8"]').exists()).toBe(true));
        expect(dialog.find('[data-occupation-kind="subcategories"]').exists()).toBe(false);
        await dialog.get('[data-occupation-id="8"]').setValue(true);
        await dialog.get('[data-test="occupation-filter-apply"]').trigger('click');
        expect(filters.get('[data-test="occupation-filter-open"]').text()).toContain('Engineering');
        await wrapper.find('form[aria-label="Statistics filters"]').trigger('submit');
        await flushPromises();

        expect(api.get).toHaveBeenLastCalledWith('/v1/admin/dashboard', expect.objectContaining({ params: { period: 'year', category: 8 } }));
        expect(wrapper.find('[data-test="placeholder"]').exists()).toBe(false);
        wrapper.unmount();
    });

    it('keeps the active role when searching and sorting, then opens the same status in the record dialog', async () => {
        const user = { id: 21, name: 'Catalog Manager', email: 'manager@example.test', role: 'admin', status: 'active' };
        api.get.mockImplementation((path) => {
            if (path === '/v1/admin/users') return ok([user], { current_page: 1, last_page: 1, total: 1, role_counts: { admin: 1, all: 1 } });
            if (path === '/v1/admin/users/21') return ok(user);
            return ok([]);
        });
        const { wrapper } = await mountApp({ path: '/admin/users', user: admin });
        try {
            const role = wrapper.findAll('.admin-catalog-tabs [role="tab"]').at(-1);
            expect(role.text()).toContain('Administrator');
            await role.trigger('click');
            await flushPromises();
            const table = wrapper.get('[data-test="data-table"]');
            await table.get('input[type="search"]').setValue(user.email);
            await table.get('form').trigger('submit');
            await flushPromises();
            const filters = { role: 'admin', search: user.email };
            const lastParams = () => api.get.mock.calls.filter(([url]) => url === '/v1/admin/users').at(-1)[1].params;
            expect(lastParams()).toMatchObject(filters);
            await table.get('th[data-column="name"] button').trigger('click');
            await flushPromises();
            expect(lastParams()).toMatchObject({ ...filters, sort: 'name' });
            expect(role.attributes('aria-selected')).toBe('true');
            const status = table.get('[data-test="status-badge"]');
            expect(status.attributes('data-tone')).toBe('success');
            await table.get('[data-test="data-row"] button').trigger('click');
            await flushPromises();
            const dialog = new DOMWrapper(document.body).get('[role="dialog"]');
            expect(dialog.get('[data-test="status-badge"]').text()).toBe(status.text());
            expect(dialog.find('.ui-dialog-footer').exists()).toBe(false);
        } finally {
            wrapper.unmount();
        }
    });

    it('keeps allowed record actions in the footer and associates the nested save action with the editor form', async () => {
        mockModerationRecord();
        const { wrapper } = await mountApp({ path: '/admin/moderation', user: admin });
        try {
            await wrapper.get('[data-test="data-row"] button').trigger('click');
            await flushPromises();
            const body = new DOMWrapper(document.body);
            const footer = body.get('[role="dialog"] .ui-dialog-footer');
            const actions = footer.findAll('button');
            expect(actions.map(action => action.text())).toEqual(['Remove', 'Edit']);
            await actions.at(-1).trigger('click');
            await flushPromises();
            const editor = body.findAll('[role="dialog"]').at(-1);
            const save = editor.get('.ui-dialog-footer button[type="submit"]');
            expect(save.element.form).toBe(editor.get('form').element);
            expect(editor.findAll('.ui-editor-group legend')).toHaveLength(2);
        } finally {
            wrapper.unmount();
        }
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

        expect(api.patch).not.toHaveBeenCalled();
        await confirmAction();
        expect(api.patch).toHaveBeenCalledWith('/v1/admin/users/14', { action: 'block', reason: 'Confirmed duplicate spam account' }, undefined);
        expect(details.text()).toContain('Change saved.');
        wrapper.unmount();
    });

    it('keeps sensitive record review controls out of the moderator workspace', async () => {
        mockModerationRecord();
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
        const data = {
            registration_enabled: true, maintenance_banner: null,
            candidate_headline_max: 150, candidate_headline_label: 'headline', public_header_order: ['home', 'jobs', 'locations', 'companies', 'about', 'contact'], ...platformUiDefaults,
            candidate_headline_clearable: true,
            date_formats: { en: 'month_day_year_slash', lt: 'year_month_day_dash' },
            candidate_field_actions: { hide_clear: [], enable_copy: [], variant: 'ghost', clear_icon: 'close', copy_first: false, overrides: [] },
            job_field_actions: { hide_clear: [], enable_copy: [], enable_reset: [], variant: 'ghost', clear_icon: 'close', copy_first: false, overrides: [] },
            public_header_icons: { home: 'home', jobs: 'jobs', locations: 'location', companies: 'companies', about: 'info', contact: 'email' },
            public_header_hidden: [],
            revision: 'a'.repeat(64),
        };
        const updated = { ...data, registration_enabled: false, candidate_headline_clearable: false, ui_density: 'comfortable' };
        const candidate_headline_bounds = { min: 20, max: 150 };
        api.get.mockImplementation((path) => path === '/v1/admin/settings' ? ok({ ...data, candidate_headline_bounds }) : ok([]));
        api.patch.mockResolvedValue({ data: { data: { ...updated, candidate_headline_bounds, revision: 'b'.repeat(64) } } });
        const { wrapper } = await mountApp({ path: '/admin/settings', user: admin });
        await wrapper.find('input[type="checkbox"]').setValue(false);
        await wrapper.get('input[name="candidate_headline_clearable"]').setValue(false);
        await wrapper.get('select[name="ui_density"]').setValue('comfortable');
        await wrapper.find('.admin-main form').trigger('submit');
        await flushPromises();

        expect(api.patch).not.toHaveBeenCalled();
        await confirmAction();
        expect(api.patch).toHaveBeenCalledWith('/v1/admin/settings', updated, undefined);
        expect(wrapper.text()).toContain('Settings saved.');
        wrapper.unmount();
    });

    it('keeps unsaved settings on a conflict and fetches fresh values on reload', async () => {
        const first = { candidate_headline_max: 100, candidate_headline_bounds: { min: 20, max: 150 }, revision: 'a'.repeat(64) };
        const latest = { ...first, candidate_headline_max: 110, revision: 'b'.repeat(64) };
        let current = first;
        api.get.mockImplementation((path) => path === '/v1/admin/settings' ? ok(current) : ok([]));
        api.patch.mockRejectedValue({ response: { status: 409 } });
        const { wrapper } = await mountApp({ path: '/admin/settings', user: admin });
        const headline = () => wrapper.get('input[name="candidate_headline_max"]');
        await headline().setValue('120');
        current = latest;
        await wrapper.find('.admin-main form').trigger('submit');
        await flushPromises();
        expect(headline().element.value).toBe('120');
        expect(wrapper.get('[role="alert"]').text()).toContain('Settings changed in another session.');
        const reload = wrapper.findAll('button').find((button) => button.text() === 'Reload settings');
        await reload.trigger('click');
        await flushPromises();
        expect(headline().element.value).toBe('120');
        await confirmAction();
        expect(api.get).toHaveBeenLastCalledWith('/v1/admin/settings', { fresh: true });
        expect(headline().element.value).toBe('110');
        wrapper.unmount();
    });
});
