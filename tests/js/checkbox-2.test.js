import { mount } from '@vue/test-utils';
import { focusManager } from '@tanstack/vue-query';
import { createPinia } from 'pinia';
import { h, provide, ref } from 'vue';
import { describe, expect, it, vi } from 'vitest';
import api from '@/api/client';
import UiDataTable from '@/components/tables/UiDataTable.vue';
import AdminTranslationWorkspace from '@/modules/admin/pages/AdminTranslationWorkspace.vue';
import JobsView from '@/modules/jobs/pages/JobsView.vue';
import { useAuthStore } from '@/stores/auth';
import { deferred, employer, flushPromises, makeJob, mountPage, respondByUrl } from './helpers';

const parent = 'input[type="checkbox"][data-checkbox-parent]';
const rowCheckbox = '[data-test="data-row"] input[type="checkbox"]';
const button = (wrapper, text) => wrapper.findAll('button').find(item => item.text() === text);

function directory(props = {}) {
    return mount(UiDataTable, {
        attachTo: document.body,
        global: { plugins: [createPinia()] },
        props: {
            caption: 'Directory',
            columns: [{ key: 'name', label: 'Name' }],
            selectable: true,
            canSelect: row => !row.locked,
            rows: [{ id: 0, name: 'First' }, { id: 1, name: 'Restricted', locked: true },
                { id: 'key.2', name: 'Second' }, { name: 'Unknown' }],
            ...props,
        },
    });
}

describe('Page checkbox', () => {
    it('synchronizes eligible rows in both layouts and clears selection when the page changes', async () => {
        const table = directory({ lastPage: 2 });
        const all = table.get(parent);
        expect(all.attributes('data-test')).toBe('select-page');
        expect(all.element.closest('label').textContent).toContain('Select records on this page');
        expect(document.getElementById(all.attributes('aria-controls'))?.querySelector('table')).toBeTruthy();
        expect(all.element.checked).toBe(false);
        expect(all.element.indeterminate).toBe(false);
        expect(table.findAll(rowCheckbox)).toHaveLength(2);
        await table.get(rowCheckbox).trigger('click');
        expect(all.element.indeterminate).toBe(true);
        expect(all.attributes('aria-checked')).toBe('mixed');
        await all.trigger('click');
        expect(all.element.checked).toBe(true);
        expect(all.element.indeterminate).toBe(false);
        expect(table.emitted('update:selectedIds').at(-1)).toEqual([[0, 'key.2']]);
        await table.setProps({ layout: 'cards' });
        expect(document.getElementById(all.attributes('aria-controls'))?.querySelector('ul')).toBeTruthy();
        const cards = table.findAll('.ui-table-card input[type="checkbox"]');
        expect(cards.map(item => item.element.checked)).toEqual([true, true]);
        await cards[1].trigger('click');
        expect(all.element.indeterminate).toBe(true);
        await all.trigger('click');
        await all.trigger('click');
        expect(cards.map(item => item.element.checked)).toEqual([false, false]);
        await all.trigger('click');
        await table.setProps({ page: 2 });
        expect(table.emitted('update:selectedIds').at(-1)).toEqual([[]]);
        expect(all.element.checked).toBe(false);
        expect(all.element.indeterminate).toBe(false);
    });

    it.each([{ refreshing: true }, { disabled: true }, { stale: true, error: 'Offline' }])(
        'blocks changes to both the page and its rows while %o', async locked => {
            const table = directory(locked);
            for (const selector of [parent, rowCheckbox]) {
                const checkbox = table.get(selector);
                expect(checkbox.element.disabled).toBe(true);
                checkbox.element.click();
            }
            expect(table.emitted('update:selectedIds')).toBeUndefined();
        },
    );

    it('does not render a group when there are no eligible records', async () => {
        const table = directory({ canSelect: () => false });
        expect(table.find(parent).exists()).toBe(false);
        expect(table.find(rowCheckbox).exists()).toBe(false);
        await table.setProps({ canSelect: () => true });
        expect(table.find(parent).exists()).toBe(true);
        await table.setProps({ rows: [] });
        expect(table.find(parent).exists()).toBe(false);
    });

    it('respects the table selection limit when a later row is chosen first', async () => {
        const table = directory({ selectionLimit: 1 });
        const rows = table.findAll(rowCheckbox);
        await rows[1].trigger('click');
        const all = table.get('[data-test="select-page"]');
        expect(all.element.checked).toBe(true);
        expect(rows[0].element.disabled).toBe(true);
        await all.trigger('click');
        expect(table.emitted('update:selectedIds')).toEqual([[['key.2']], [[]]]);
        expect(rows[0].element.disabled).toBe(false);
    });

    it('does not merge a string row key and a numeric row key with the same spelling', async () => {
        const table = directory({ rows: [{ id: 8, name: 'First' }, { id: '8', name: 'Second' }] });
        const rows = table.findAll(rowCheckbox);
        await rows[1].trigger('click');
        expect(rows[0].element.checked).toBe(false);
        expect(table.get(parent).element.indeterminate).toBe(true);
        await table.get(parent).trigger('click');
        expect(table.emitted('update:selectedIds')).toEqual([[['8']], [[8, '8']]]);
    });

    it('selects only actionable vacancies and keeps the selected jobs across table and card views', async () => {
        const job = makeJob({ id: 1, title: 'Writer', lifecycle: 'active', priority: 'normal', actions: ['pause', 'extend'] });
        const data = [job, { ...job, id: 2, title: 'Editor', actions: ['pause'] }, { ...job, id: 3, actions: ['edit'] }];
        respondByUrl(vi.spyOn(api, 'get'), { '/v1/employer/jobs': { data } });
        const company = ref({ ...employer.company, abilities: ['jobs.manage'] });
        const { wrapper, router } = await mountPage({
            setup() {
                provide('selectedEmployerCompany', company);
                return () => h(JobsView);
            },
        }, { user: employer, path: '/employer/jobs?company_id=11', attachTo: document.body });
        const all = wrapper.get(parent);
        expect(all.element.closest('label').textContent).toContain('Select vacancies on this page');
        expect(wrapper.findAll(rowCheckbox)).toHaveLength(2);
        await wrapper.get(rowCheckbox).trigger('click');
        expect(all.element.indeterminate).toBe(true);
        await button(wrapper, 'Cards').trigger('click');
        await all.trigger('click');
        const cards = wrapper.findAll('[data-test="job-management-card"] input[type="checkbox"]');
        expect(cards.map(item => item.element.checked)).toEqual([true, true]);
        expect(wrapper.text()).toContain('Selected vacancies: 2');
        expect(wrapper.findAll('#job-management-bulk option').map(option => option.element.value)).toEqual(['', 'pause']);
        await cards[1].trigger('click');
        expect(all.element.indeterminate).toBe(true);
        await router.push({ query: { company_id: '12' } });
        await flushPromises();
        expect(wrapper.get(parent).element.indeterminate).toBe(false);
        expect(wrapper.find('#job-management-bulk').exists()).toBe(false);
        company.value.abilities = [];
        await flushPromises();
        expect(wrapper.find(parent).exists()).toBe(false);
    });
});

const workspace = '/v1/admin/translation-workspace';
const draft = { key: 'jobs.first', locale: 'lt', domain: 'frontend', status: 'draft', revision: 3, published_text: null };
const translations = [draft, { ...draft, key: 'jobs.next', revision: 4 }, { ...draft, key: 'jobs.last', status: 'missing', revision: 0 }];

async function openWorkspace(abilities, data = translations) {
    respondByUrl(vi.spyOn(api, 'get'), {
        [workspace + '/overview']: { data: {
            groups: ['jobs'], languages: [{ code: 'lt', name: 'Lietuvių', is_default: true, coverage: {} }],
        } },
        [workspace]: () => ({ data: [...data], meta: { current_page: 1, last_page: 2, total: 6 } }),
    });
    const { wrapper } = await mountPage(AdminTranslationWorkspace, {
        user: { id: 8, cabinet: 'admin', abilities: ['translations.view', ...abilities] },
        path: '/admin/translations', attachTo: document.body, stubs: { TranslationCoverage: true },
    });
    await vi.waitFor(() => expect(wrapper.find('[data-test="translation-open"]').exists()).toBe(true));
    return wrapper;
}

describe('Translation page checkbox', () => {
    it('sends only available translation keys with their revisions and locks selection during the request', async () => {
        const saving = deferred();
        const post = vi.spyOn(api, 'post').mockReturnValueOnce(saving.promise);
        const panel = await openWorkspace(['translations.edit']);
        const all = panel.get(parent);
        expect(all.attributes('id')).toBe('translation-select-page');
        expect(all.element.closest('label').textContent).toContain('Select translations on this page');
        expect(document.getElementById(all.attributes('aria-controls'))?.querySelector('table')).toBeTruthy();
        const rows = panel.findAll(rowCheckbox);
        expect(rows[2].element.disabled).toBe(true);
        await rows[1].trigger('click');
        expect(all.element.indeterminate).toBe(true);
        await all.trigger('click');
        expect(rows.map(item => item.element.checked)).toEqual([true, true, false]);
        expect(panel.text()).toContain('Selected translations: 2');
        await button(panel, 'Request review').trigger('click');
        const confirm = [...document.querySelectorAll('[role="alertdialog"] button')].find(item => item.textContent.trim() === 'Confirm');
        confirm.click();
        await flushPromises();
        expect(post).toHaveBeenCalledExactlyOnceWith(workspace + '/bulk', {
            locale: 'lt', transition: 'review', items: [{ key: 'jobs.first', expected_revision: 3 }, { key: 'jobs.next', expected_revision: 4 }],
        }, expect.anything());
        expect(all.element.disabled).toBe(true);
        expect(rows.every(item => item.element.disabled)).toBe(true);
        saving.resolve({ data: { data: [] } });
        await flushPromises();
        expect(panel.get(parent).element.checked).toBe(false);
    });

    it('does not confirm a batch if a selected revision changes during a background refresh', async ({ onTestFinished }) => {
        onTestFinished(() => focusManager.setFocused(undefined));
        const data = [...translations];
        const panel = await openWorkspace(['translations.edit'], data);
        await panel.get(parent).trigger('click');
        await button(panel, 'Request review').trigger('click');
        const dialog = () => document.querySelector('[role="alertdialog"]');
        expect(dialog()).not.toBeNull();
        focusManager.setFocused(false);
        data[0] = { ...draft, revision: 5, text: 'Updated' };
        focusManager.setFocused(true);
        await vi.waitFor(() => expect(panel.text()).toContain('Updated'));
        expect(dialog()).toBeNull();
        expect(panel.get(parent).element.checked).toBe(true);
    });

    it('keeps missing keys available for translation tasks and resets the selection on pagination', async () => {
        const panel = await openWorkspace(['translations.edit', 'translations.machine_translate']);
        const missing = panel.get('input[id="translation-select-jobs.last"]');
        await missing.trigger('click');
        expect(panel.get(parent).element.indeterminate).toBe(true);
        await panel.get('[data-test="page-next"]').trigger('click');
        await flushPromises();
        expect(panel.get(parent).element.indeterminate).toBe(false);
        expect(panel.findAll(rowCheckbox).every(item => !item.element.checked)).toBe(true);
    });

    it('drops unavailable keys on a permission change and never carries selection to another account', async () => {
        const panel = await openWorkspace(['translations.edit', 'translations.machine_translate']);
        await panel.get(parent).trigger('click');
        expect(panel.text()).toContain('Select translations that share an available action.');
        const auth = useAuthStore();
        auth.setUser({ ...auth.user, abilities: ['translations.view', 'translations.machine_translate'] });
        await flushPromises();
        expect(panel.findAll(rowCheckbox).map(item => item.element.checked)).toEqual([false, false, true]);
        expect(panel.get(parent).element.checked).toBe(true);
        expect(panel.text()).not.toContain('Select translations that share an available action.');
        auth.setUser({ ...auth.user, id: 9 });
        await flushPromises();
        expect(panel.get(parent).element.checked).toBe(false);
    });

    it('does not expose bulk selection to read-only translators', async () => {
        const panel = await openWorkspace([]);
        expect(panel.find(parent).exists()).toBe(false);
        expect(panel.find(rowCheckbox).exists()).toBe(false);
    });
});
