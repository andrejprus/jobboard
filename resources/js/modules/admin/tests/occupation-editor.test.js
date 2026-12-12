import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import api from '@/api/client';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import { admin, flushPromises, freshApp, visit } from '../../../../../tests/js/audiences/helpers';
import AdminReferenceView from '../pages/AdminReferenceView.vue';

vi.mock('@/api/client', async (importOriginal) => ({
    ...(await importOriginal()),
    default: { get: vi.fn(), post: vi.fn(), patch: vi.fn() },
}));

const path = '/v1/admin/references';
const route = '/admin/references';
const groups = ['categories', 'subcategories', 'professions', 'legal_forms', 'application_statuses'];
const ok = (data, meta) => Promise.resolve({ data: { data, meta } });
const page = (rows) => ok(rows, { current_page: 1, last_page: 1, total: rows.length });
const category = {
    id: 8, registry_id: 84, code: 'technology', name: 'Technology', parent_id: null, lpk: true, active: true,
    labels: { en: 'Technology', lt: 'Technologijos', ru: 'Технологии' }, missing_locales: ['pt', 'fr-CA'], sort_order: 2,
};
const profession = {
    id: 135, registry_id: 135, code: '251203', name: 'Programinės įrangos kūrėjas', active: true, lpk: true, sort_order: 0,
    labels: { en: 'Software developer', lt: 'Programinės įrangos kūrėjas', ru: 'Разработчик ПО' },
    missing_locales: [], parent_id: 85, parent_name: 'Software developers',
};
const custom = { ...profession, id: 140, registry_id: 140, lpk: false, code: 'custom-role', name: 'Custom role', labels: { en: 'Custom role' } };
let wrapper;

function reads(url, options = {}) {
    if (url === path) return ok(groups);
    if (url === path + '/categories') return page([category]);
    if (url === path + '/professions') return page([
        { ...profession, parent_name: options.params.locale === 'lt' ? 'Programinės įrangos kūrėjai' : profession.parent_name },
        custom,
    ]);
    if (url.endsWith('/links/essential_skill') || url.endsWith('/links/category')) {
        return ok({ revision: 'a'.repeat(64), entries: [] });
    }
    if (url === path + '/skills') return page([{ registry_id: 19, name: 'Design', active: true, labels: { lt: 'Dizainas' } }]);
    if (url === '/v1/public/references/categories') {
        return ok([{ ...category, name: 'Technology' }], { last_page: 50 });
    }
    return page([]);
}

beforeEach(() => {
    vi.clearAllMocks();
    api.get.mockImplementation(reads);
    api.patch.mockResolvedValue({ data: { data: profession } });
});

afterEach(() => { wrapper?.unmount(); wrapper = undefined; });

const selectKind = async (value) => {
    await wrapper.get('select[name="kind"]').setValue(value);
    await flushPromises();
};
const open = async (kind = 'categories') => {
    const { router, plugins } = freshApp(admin);
    await router.push(route);
    await router.isReady();
    wrapper = mount(AdminReferenceView, { attachTo: document.body, global: { plugins } });
    await flushPromises();
    if (kind !== 'categories') await selectKind(kind);
};
const edit = async (id) => {
    await wrapper.get(`#reference-edit-${id}`).trigger('click');
    await vi.dynamicImportSettled();
    await flushPromises();
};
const title = (code) => wrapper.get(`textarea[name="labels.${code}"]`);
const form = () => wrapper.get('form[aria-labelledby="reference-title"]');
const submit = async () => { await form().trigger('submit'); await flushPromises(); };

describe('occupation references', () => {
    it('requires the reference permission and keeps read-only dictionaries read-only', async () => {
        expect(await visit({ ...admin, abilities: ['admin.overview'] }, route)).toMatchObject({ name: 'admin.dashboard' });
        await open('application_statuses');
        expect(wrapper.find('#reference-add').exists()).toBe(false);
        expect(wrapper.find('[id^="reference-edit-"]').exists()).toBe(false);
    });

    it('dismisses the editor and its cached rows after access is revoked', async () => {
        await open('professions');
        await edit(profession.id);
        const pending = Promise.withResolvers();
        api.patch.mockReturnValueOnce(pending.promise);
        await title('en').setValue('Updated title');
        await submit();
        await vi.waitFor(() => expect(api.patch).toHaveBeenCalledOnce());
        useAuthStore().setUser({ ...admin, abilities: ['admin.overview'] });
        await flushPromises();
        pending.resolve(await ok(profession));
        await flushPromises();
        expect(wrapper.find('#reference-title').exists()).toBe(false);
        expect(wrapper.find('#reference-add').exists()).toBe(false);
        expect(wrapper.find('[data-test="data-row"]').exists()).toBe(false);
        expect(wrapper.text()).not.toContain('Change saved.');
    });

    it('lists missing locales without fallback and submits only the changed names of a source category', async () => {
        await open();
        expect(wrapper.get('[data-test="data-row"]').text()).toContain('Missing in: PT, FR-CA');
        await edit(category.id);
        expect(form().element).toBe(document.activeElement);
        expect(wrapper.get('textarea[name="name"]').element.readOnly).toBe(true);
        expect(wrapper.get('input[name="code"]').element.readOnly).toBe(true);
        expect(wrapper.find('#reference-parent').exists()).toBe(false);
        expect(title('lt').element.readOnly).toBe(true);
        expect(title('pt').element.value).toBe('');
        expect(title('fr-CA').attributes('lang')).toBe('fr-CA');
        await title('pt').setValue('  Tecnologia  ');
        await title('ru').setValue('  ');
        expect(title('ru').element.required).toBe(true);
        await submit();
        expect(api.patch).not.toHaveBeenCalled();
        expect(title('ru').attributes('aria-invalid')).toBe('true');
        await title('ru').setValue(category.labels.ru);
        await flushPromises();
        expect(title('ru').attributes('aria-invalid')).toBeUndefined();
        await submit();
        await vi.waitFor(() => expect(api.patch).toHaveBeenCalledWith(
            path + '/categories/8', { labels: { pt: 'Tecnologia' } }, undefined,
        ));
        expect(wrapper.text()).toContain('Change saved.');
        expect(document.activeElement).toBe(wrapper.get('#reference-edit-8').element);
    });

    it('keeps unsaved translations while refreshing the localized parent and prevents additional source branches', async () => {
        await open('professions');
        await edit(profession.id);
        expect(wrapper.get('#reference-parent').element.readOnly).toBe(true);
        expect(wrapper.get('#reference-parent').element.value).toBe(profession.parent_name);
        expect(wrapper.text()).toContain('Translated');
        await title('en').setValue('Edited developer');
        const links = () => wrapper.findAll('button').find((button) => button.text() === 'Occupation links');
        await vi.waitFor(() => expect(links()).toBeTruthy());
        await links().trigger('click');
        await vi.waitFor(() => expect(wrapper.find('#occupation-link-targets').exists()).toBe(true));
        expect(wrapper.find('#occupation-link-kind option[value="category"]').exists()).toBe(false);
        expect(wrapper.get('#occupation-link-kind').element.value).toBe('essential_skill');
        expect(api.get.mock.calls.some(([url]) => url.endsWith('/links/category') || url.startsWith('/v1/public/references/'))).toBe(false);
        useLanguageStore().current = 'lt';
        await flushPromises();
        expect(wrapper.get('#reference-parent').element.value).toBe('Programinės įrangos kūrėjai');
        expect(title('en').element.value).toBe('Edited developer');
        expect(api.get.mock.calls.filter(([url]) => url === path)).toHaveLength(1);
        expect(api.get.mock.calls.some(([url, options]) => url === path + '/professions' && options.params.ids)).toBe(false);
        expect(api.get).toHaveBeenCalledWith(path + '/professions', expect.objectContaining({
            cache: false, params: expect.objectContaining({ locale: 'lt', per_page: 20 }),
        }));
        await submit();
        await vi.waitFor(() => expect(api.patch).toHaveBeenCalledWith(
            path + '/professions/135', { labels: { en: 'Edited developer' } }, undefined,
        ));
    });

    it('retains the original link revision and unsaved skill selection during a language switch', async () => {
        await open('professions');
        await edit(profession.id);
        const links = () => wrapper.findAll('button').find((button) => button.text() === 'Occupation links');
        await vi.waitFor(() => expect(links()).toBeTruthy());
        await links().trigger('click');
        await vi.waitFor(() => expect(wrapper.find('#occupation-link-targets-listbox [role="option"]').exists()).toBe(true));
        await wrapper.get('#occupation-link-targets').trigger('focus');
        await wrapper.get('#occupation-link-targets-listbox [role="option"]').trigger('click');
        await flushPromises();
        expect(wrapper.get('#reference-add').element.disabled).toBe(true);
        expect(wrapper.get('#occupation-link-kind').element.disabled).toBe(true);
        api.get.mockImplementation((url, options) => url.endsWith('/links/essential_skill')
            ? ok({ revision: 'b'.repeat(64), entries: [] }) : reads(url, options));
        useLanguageStore().current = 'lt';
        await flushPromises();
        expect(wrapper.get('.form-chip').text()).toContain('Dizainas');
        api.patch.mockResolvedValueOnce({ data: { data: { revision: 'c'.repeat(64), entries: [{ id: 19, name: 'Dizainas' }] } } });
        const linkForm = wrapper.findAll('form').find((form) => form.find('#occupation-link-targets').exists());
        await linkForm.trigger('submit');
        await vi.waitFor(() => expect(api.patch).toHaveBeenCalledWith(
            path + '/professions/135/links/essential_skill', { reference_ids: [19], revision: 'a'.repeat(64) }, undefined,
        ));
        expect(wrapper.get('#reference-add').element.disabled).toBe(false);
    });

    it('resolves a legal form country outside the first page without eagerly fetching all countries', async () => {
        api.get.mockImplementation((url, options) => {
            if (url === path + '/legal_forms') return page([{ ...custom, parent_id: null, country_id: 220 }]);
            if (url === path + '/countries') return page([{ id: 220, name: 'Uruguay', labels: { lt: 'Urugvajus' } }]);
            return reads(url, options);
        });
        await open('legal_forms');
        await edit(custom.id);
        expect(wrapper.get('#reference-parent').element.value).toBe('Uruguay');
        expect(api.get).toHaveBeenCalledWith(path + '/countries', expect.objectContaining({
            params: { ids: [220], per_page: 1, locale: 'en' },
        }));
        expect(api.get.mock.calls.some(([url]) => url === '/v1/public/references/countries')).toBe(false);
    });

    it('keeps the edited label and clears a server validation error when corrected', async () => {
        await open('professions');
        await edit(custom.id);
        expect(wrapper.get('input[name="name"]').element.readOnly).toBe(false);
        expect(wrapper.get('#reference-parent').attributes('role')).toBe('combobox');
        api.patch.mockRejectedValueOnce({ response: { status: 422, data: { errors: { 'labels.en': ['Check this translation.'] } } } });
        await title('en').setValue('Rejected title');
        await submit();
        await vi.waitFor(() => expect(title('en').attributes('aria-invalid')).toBe('true'));
        expect(title('en').element.value).toBe('Rejected title');
        expect(form().text()).toContain('Check this translation.');
        await title('en').setValue('Corrected title');
        await flushPromises();
        expect(form().text()).not.toContain('Check this translation.');
        await submit();
        expect(api.patch).toHaveBeenLastCalledWith(path + '/professions/140', { labels: { en: 'Corrected title' } }, undefined);
    });

    it('limits parent suggestions to a single page of roots, requires a parent and saves its registry ID', async () => {
        await open('subcategories');
        await wrapper.get('#reference-add').trigger('click');
        await wrapper.get('input[name="name"]').setValue('New subcategory');
        expect(wrapper.get('#reference-parent').element.required).toBe(true);
        await submit();
        expect(api.post).not.toHaveBeenCalled();
        const parent = wrapper.get('#reference-parent');
        await parent.trigger('focus');
        await parent.setValue('technology');
        await vi.waitFor(() => expect(wrapper.find('#reference-parent-listbox [role="option"]').exists()).toBe(true));
        const calls = api.get.mock.calls.filter(([url]) => url.startsWith('/v1/public/references/'));
        expect(calls.every(([url, { params }]) => url.endsWith('/categories') && params.page === 1)).toBe(true);
        await parent.trigger('keydown', { key: 'Enter' });
        api.post.mockResolvedValueOnce({ data: { data: { code: 'new-subcategory' } } });
        await submit();
        expect(api.post).toHaveBeenCalledWith(path + '/subcategories', expect.objectContaining({ parent_id: 84 }), undefined);
        expect(wrapper.get('#reference-search').element.value).toBe('new-subcategory');
    });

    it('ignores a late result and preserves leading zeros in a bounded query', async () => {
        const late = Promise.withResolvers();
        let stale;
        api.get.mockImplementation((url, options) => {
            if (url === path + '/professions' && options.params.q === '2512') {
                stale = options.signal;
                return late.promise;
            }
            if (url === path + '/professions' && options.params.q === '011001') return page([{ ...profession, code: '011001' }]);
            return reads(url, options);
        });
        await open('professions');
        const search = wrapper.get('#reference-search');
        await search.setValue('2512');
        await vi.waitFor(() => expect(stale).toBeDefined());
        await search.setValue('  011001  ');
        await vi.waitFor(() => expect(stale.aborted).toBe(true));
        await vi.waitFor(() => expect(wrapper.find('[data-test="data-row"]').exists()).toBe(true));
        late.resolve(await page([profession]));
        await flushPromises();
        expect(wrapper.get('[data-test="data-row"]').text()).toContain('011001');
        expect(wrapper.get('[data-test="data-row"]').text()).not.toContain('251203');
        expect(api.get).toHaveBeenCalledWith(path + '/professions', expect.objectContaining({
            params: { q: '011001', page: 1, per_page: 20, locale: 'en' },
        }));
    });
});
