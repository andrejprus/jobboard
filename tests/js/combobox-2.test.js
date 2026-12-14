import { describe, expect, it, vi } from 'vitest';
import { computed, ref } from 'vue';
import { mount } from '@vue/test-utils';
import api from '@/api/client';
import { useLanguageStore } from '@/stores/language';
import AdminCatalogLookup from '@/modules/admin/components/AdminCatalogLookup.vue';
import AdminReferenceView from '@/modules/admin/pages/AdminReferenceView.vue';
import { useOccupationLinks } from '@/modules/admin/api/occupationLinks';
import { admin, flushPromises, freshApp } from './audiences/helpers';

vi.mock('@/api/client', async (original) => ({
    ...(await original()),
    default: { get: vi.fn(), patch: vi.fn() },
}));

const ok = (data) => ({ data: { data } });
const page = (data, current = 1, last = current) => ({
    data: { data, meta: { current_page: current, last_page: last, total: data.length } },
});
const path = '/v1/admin/references';
const option = '[role="option"]';
const retry = '[data-input-action="refresh"]';

function lookup(props) {
    const { plugins, auth } = freshApp(admin);
    const wrapper = mount(AdminCatalogLookup, {
        attachTo: document.body, global: { plugins },
        props: { name: 'target_id', 'onUpdate:modelValue': modelValue => wrapper.setProps({ modelValue }), ...props },
    });
    return { wrapper, auth, input: wrapper.get('[role="combobox"]') };
}

describe('administrative comboboxes', () => {
    it('replaces a label for the same ID when the source or language changes and discards late lists', async () => {
        const late = Promise.withResolvers();
        let stale;
        api.get.mockImplementation(async (url, { signal }) => {
            if (url === '/v1/admin/companies/7') return ok({ id: 7, name: 'Original company' });
            if (url === '/v1/admin/companies') {
                stale = signal;
                return late.promise;
            }
            if (url === '/v1/admin/jobs/7') return ok({ id: 7, title: useLanguageStore().current === 'lt' ? 'Vertėjas' : 'Translator' });
            if (url === '/v1/admin/jobs') return page([{ id: 9, title: 'Receptionist' }]);
            throw new Error(url);
        });
        const { wrapper, auth, input } = lookup({ modelValue: 7 });
        await flushPromises();
        expect(input.element.value).toBe('Original company');
        await input.trigger('focus');
        await vi.waitFor(() => expect(stale).toBeDefined());
        await wrapper.setProps({ source: 'jobs' });
        await vi.waitFor(() => expect(wrapper.find(option).text()).toBe('Receptionist'));
        expect(input.element.value).toBe('Translator');
        expect(stale.aborted).toBe(true);
        late.resolve(page([{ id: 8, name: 'Obsolete company' }]));
        await flushPromises();
        expect(wrapper.get(option).text()).toBe('Receptionist');
        await input.trigger('keydown', { key: 'Escape' });
        useLanguageStore().current = 'lt';
        await flushPromises();
        expect(input.element.value).toBe('Vertėjas');
        expect(wrapper.get('[type="hidden"]').element.value).toBe('7');
        auth.setUser({ ...admin, abilities: [] });
        await flushPromises();
        expect(input.element.value).not.toBe('Vertėjas');
        expect(input.element.disabled).toBe(true);
        expect(wrapper.emitted('update:modelValue')).toBeUndefined();
    });

    it('retries the saved label, filters moderator pages and commits the numeric result by keyboard', async () => {
        let detail = 0;
        api.get.mockImplementation(async (url, { params }) => {
            if (url === '/v1/admin/users/11') {
                if (!detail++) throw new Error('offline');
                return ok({ id: 11, name: 'Assigned moderator' });
            }
            if (url === '/v1/admin/users' && params.page === 1) return page([{ id: 8, admin_level: 'analyst', name: 'Other' }], 1, 2);
            if (url === '/v1/admin/users' && params.page === 2) return page([{ id: 19, admin_level: 'moderator', name: 'Next moderator' }], 2);
            throw new Error(url);
        });
        const { wrapper, input } = lookup({ source: 'users', moderators: true, modelValue: 11 });
        await vi.waitFor(() => expect(wrapper.find(retry).exists()).toBe(true));
        expect(wrapper.get('[type="hidden"]').element.value).toBe('11');
        await wrapper.get(retry).trigger('click');
        await vi.waitFor(() => expect(input.element.value).toBe('Assigned moderator'));
        await input.trigger('focus');
        await vi.waitFor(() => expect(wrapper.find(option).text()).toBe('Next moderator'));
        expect(wrapper.findAll(option)).toHaveLength(1);
        expect(api.get).toHaveBeenCalledWith('/v1/admin/users', expect.objectContaining({
            params: expect.objectContaining({ page: 2, role: 'admin', status: 'active' }),
        }));
        await input.trigger('keydown', { key: 'ArrowDown' });
        await input.trigger('keydown', { key: 'Enter' });
        await flushPromises();
        expect(wrapper.emitted('update:modelValue')).toEqual([[19]]);
        expect(input.element.value).toBe('Next moderator');
        expect(wrapper.get('[type="hidden"]').element.value).toBe('19');
        expect(api.get.mock.calls.some(([url]) => url.endsWith('/19'))).toBe(false);
    });

    it('can replace an unavailable owner with a record from a later page without losing the ID on Escape', async () => {
        api.get.mockImplementation(async (url, { params }) => {
            if (url === '/v1/admin/users/1') return ok(null);
            if (url !== '/v1/admin/users') throw new Error(url);
            if (params.search) return page([]);
            return params.page === 1 ? page([{ id: 2, name: 'Owner' }], 1, 2)
                : page([{ id: 3, name: 'Another owner', email: 'account@example.test' }], 2);
        });
        const { wrapper, input } = lookup({ owners: true, modelValue: 1 });
        await flushPromises();
        await input.setValue('unknown');
        expect(input.attributes('aria-busy')).toBe('true');
        await vi.waitFor(() => expect(input.attributes('aria-busy')).toBeUndefined());
        expect(wrapper.get('[role="status"]').text()).toBe(useLanguageStore().text('components.ui.no-matching-options'));
        await input.trigger('keydown', { key: 'Escape' });
        expect(wrapper.get('[type="hidden"]').element.value).toBe('1');
        await input.trigger('click');
        await vi.waitFor(() => expect(wrapper.find('.form-option-panel button').exists()).toBe(true));
        await wrapper.get('.form-option-panel button').trigger('click');
        await vi.waitFor(() => expect(wrapper.findAll(option)).toHaveLength(2));
        await wrapper.findAll(option)[1].trigger('click');
        expect(input.element.value).toBe('Another owner · account@example.test');
        expect(wrapper.emitted('update:modelValue')).toEqual([[3]]);
        expect(api.get).toHaveBeenCalledWith('/v1/admin/users', expect.objectContaining({
            params: expect.objectContaining({ page: 2, role: 'employer', status: 'active' }),
        }));
    });

    it('reports the group request state, retries and searches localized group names with the keyboard', async () => {
        const deferred = Promise.withResolvers();
        let attempts = 0;
        api.get.mockImplementation(async url => {
            if (url !== path) return page([]);
            return attempts++ ? ok(['categories', 'positions']) : deferred.promise;
        });
        const { router, plugins } = freshApp(admin);
        await router.push('/admin/references');
        await router.isReady();
        const wrapper = mount(AdminReferenceView, { attachTo: document.body, global: { plugins } });
        const group = wrapper.get('select[name="kind"]');
        await group.trigger('click');
        expect(group.attributes('aria-busy')).toBe('true');
        deferred.reject(new Error('offline'));
        await vi.waitFor(() => expect(wrapper.find('.form-select-search ' + retry).exists()).toBe(true));
        await wrapper.get('.form-select-search ' + retry).trigger('click');
        await flushPromises();
        const input = wrapper.get('.form-select-search [role="combobox"]');
        await input.setValue(group.get('option[value="positions"]').text());
        await input.trigger('keydown', { key: 'Enter' });
        await flushPromises();
        expect(group.element.value).toBe('positions');
        expect(api.get).toHaveBeenCalledWith(path + '/positions', expect.objectContaining({ params: expect.objectContaining({ page: 1 }) }));
    });

    it('loads more parent choices on demand, retries the failed page, relabels by native ID and saves the registry ID', async () => {
        const position = {
            id: 21, registry_id: 210, name: 'Analyst', labels: { en: 'Analyst' }, sort_order: 0, active: true,
            parent_id: null, description_labels: {},
        };
        let next = 0;
        api.get.mockImplementation(async (url, { params } = {}) => {
            if (url === path) return ok(['categories', 'positions']);
            if (url === path + '/positions') return page([position]);
            if (url === path + '/professions') return page([{ id: 17, registry_id: 170, name: 'Engineer', labels: { lt: 'Inžinierius' } }]);
            if (url === '/v1/public/references/professions') {
                if (params.page === 1) return page([
                    { id: 21, registry_id: 210, name: 'Self' }, { id: 16, registry_id: 160, name: 'Designer' },
                ], 1, 2);
                if (!next++) throw new Error('offline');
                return page([{ id: 17, registry_id: 170, name: 'Engineer' }], 2);
            }
            return page([]);
        });
        api.patch.mockResolvedValue(ok(position));
        const { router, plugins } = freshApp(admin);
        await router.push('/admin/references');
        await router.isReady();
        const wrapper = mount(AdminReferenceView, { attachTo: document.body, global: { plugins } });
        await flushPromises();
        await wrapper.get('select[name="kind"]').setValue('positions');
        await flushPromises();
        await wrapper.get('#reference-edit-21').trigger('click');
        await vi.dynamicImportSettled();
        const parent = wrapper.get('#reference-parent-profession');
        const panel = wrapper.get('#reference-parent-profession-listbox').element.parentElement;
        await parent.trigger('focus');
        await vi.waitFor(() => expect(panel.querySelector(option)?.textContent).toBe('Designer'));
        expect(next).toBe(0);
        panel.dispatchEvent(new Event('scroll'));
        const box = () => parent.element.closest('.form-combobox');
        await vi.waitFor(() => expect(box().querySelector(retry)).toBeTruthy());
        expect(panel.querySelector(option)?.textContent).toBe('Designer');
        box().querySelector(retry).click();
        await vi.waitFor(() => expect(panel.querySelectorAll(option)).toHaveLength(2));
        panel.querySelectorAll(option)[1].click();
        await flushPromises();
        expect(parent.element.value).toBe('Engineer');
        useLanguageStore().current = 'lt';
        await vi.waitFor(() => expect(parent.element.value).toBe('Inžinierius'));
        expect(api.get).toHaveBeenCalledWith(path + '/professions', expect.objectContaining({
            params: { ids: [17], per_page: 1, locale: 'lt' },
        }));
        await wrapper.get('form[aria-labelledby="reference-title"]').trigger('submit');
        await vi.waitFor(() => expect(api.patch).toHaveBeenCalledWith(path + '/positions/21', { parent_id: 170 }, undefined));
    });

    it('keeps pages scoped to the current occupation link search and cancels the previous page', async () => {
        const late = Promise.withResolvers();
        let stale;
        api.get.mockImplementation(async (url, { params, signal }) => {
            if (url.endsWith('/links/essential_skill')) return ok({ revision: 'a'.repeat(64), entries: [] });
            if (url !== path + '/skills') throw new Error(url);
            if (params.q === 'new') return page([{ registry_id: 27, name: 'New' }]);
            if (params.page === 2) {
                stale = signal;
                return late.promise;
            }
            return page([{ registry_id: 25, name: 'Old' }], 1, 2);
        });
        const { plugins } = freshApp(admin);
        let links;
        mount({
            setup() {
                links = useOccupationLinks(() => 12, computed(() => ({ value: 'essential_skill', catalogs: ['skills'] })), ref(true));
                return () => null;
            },
        }, { global: { plugins } });
        await flushPromises();
        expect(links.hasMore.value).toBe(true);
        links.loadMore();
        await vi.waitFor(() => expect(stale).toBeDefined());
        links.search.value = 'new';
        await vi.waitFor(() => expect(stale.aborted).toBe(true));
        await vi.waitFor(() => expect(links.results.value?.[0]?.name).toBe('New'));
        late.resolve(page([{ registry_id: 26, name: 'Stale' }], 2));
        await flushPromises();
        expect(links.results.value.map(row => row.name)).toEqual(['New']);
        expect(links.hasMore.value).toBe(false);
    });
});
