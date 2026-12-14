import { mount, flushPromises } from '@vue/test-utils';
import { createPinia } from 'pinia';
import { h, nextTick } from 'vue';
import { afterEach, describe, expect, it } from 'vitest';
import UiDataTable from '@/components/tables/UiDataTable.vue';
import { useAuthStore } from '@/stores/auth';
import { tablePreferenceKey } from '@/components/tables/tableViewPreferences';

const columns = [{ key: 'name', label: 'Candidate' }, { key: 'stage', label: 'Stage', align: 'right' }];
const rows = [{ id: 8, name: 'Taylor', stage: 'Review' }];
const storageKey = tablePreferenceKey(301, 'test.directory');
const layout = { order: ['stage', 'name'], density: 'compact', pinned: 'stage', sizes: { stage: 'wide' } };

function render(props = {}, slots = {}) {
    const pinia = createPinia();
    const account = useAuthStore(pinia);
    account.user = { id: 301 };
    const table = mount(UiDataTable, {
        attachTo: document.body,
        global: { plugins: [pinia] },
        props: { caption: 'Directory', columns, rows, tableKey: 'test.directory', ...props },
        slots,
    });
    return { table, account };
}

afterEach(() => {
    localStorage.removeItem(storageKey);
});

describe('table presentation and data ownership', () => {
    it('applies saved preferences when permitted columns arrive after the initial render', async () => {
        localStorage.setItem(storageKey, JSON.stringify(layout));
        const { table } = render({ columns: [columns[0]], loading: true });
        expect(table.find('[data-pinned]').exists()).toBe(false);
        await table.setProps({ columns, loading: false });
        expect(table.get('th[data-pinned]').text()).toBe('Stage');
        expect(table.get('td[data-pinned]').attributes('data-column-width')).toBe('wide');
        await table.setProps({ columns: [columns[0]] });
        expect(table.text()).not.toContain('Review');
        expect(table.find('[data-pinned]').exists()).toBe(false);
    });

    it('synchronizes width and pinning across tabs and clears them after a storage reset', async () => {
        const { table } = render();
        localStorage.setItem(storageKey, JSON.stringify(layout));
        window.dispatchEvent(new StorageEvent('storage', { key: 'unrelated' }));
        await nextTick();
        expect(table.attributes('data-density')).toBe('comfortable');

        window.dispatchEvent(new StorageEvent('storage', { key: storageKey }));
        await nextTick();
        expect(table.attributes('data-density')).toBe('compact');
        for (const tag of ['th', 'td']) {
            const cell = table.get(tag);
            expect(cell.classes()).toContain('text-right');
            expect(cell.attributes('data-pinned')).toBe('true');
            expect(cell.attributes('data-column-width')).toBe('wide');
        }

        localStorage.removeItem(storageKey);
        window.dispatchEvent(new StorageEvent('storage', { key: null }));
        await nextTick();
        expect(table.find('[data-pinned]').exists()).toBe(false);
        expect(table.find('[data-column-width]').exists()).toBe(false);
        expect(table.get('th').text()).toBe('Candidate');
    });

    it('resets unsent drafts on account and table changes while preserving the original query', async () => {
        const query = { search: 'Initial', filters: { status: 'active' } };
        const { table, account } = render({ query }, {
            filters: ({ filters, setFilter }) => h('button', {
                type: 'button', class: 'filter-status', onClick: () => setFilter('status', 'inactive'),
            }, filters.status),
        });
        const search = () => table.get('input[type="search"]');
        const status = () => table.get('.filter-status');
        await search().setValue('Draft');
        await status().trigger('click');
        expect(status().text()).toBe('inactive');
        account.user = { id: 302 };
        await nextTick();
        expect(search().element.value).toBe('Initial');
        expect(status().text()).toBe('active');
        await search().setValue('Another draft');
        await table.setProps({ tableKey: 'test.other' });
        expect(search().element.value).toBe('Initial');

        await search().setValue('  Taylor  ');
        await status().trigger('click');
        await table.get('form').trigger('submit');
        await flushPromises();
        expect(table.emitted('apply-query')).toEqual([[{ search: 'Taylor', filters: { status: 'inactive' } }]]);
        expect(query).toEqual({ search: 'Initial', filters: { status: 'active' } });
        await table.setProps({ disabled: true });
        await table.get('form').trigger('submit');
        await flushPromises();
        expect(table.emitted('apply-query')).toHaveLength(1);
    });

    it('keeps unsent filters and custom cell rendering through layout changes', async () => {
        localStorage.setItem(storageKey, JSON.stringify(layout));
        const { table } = render({ query: { search: '' } }, {
            'cell-stage': ({ row, value, disabled }) => h('button', { disabled, class: 'stage' }, row.name + ' ' + value),
        });
        await table.get('input[type="search"]').setValue('draft');
        expect(table.get('td[data-pinned] .stage').text()).toBe('Taylor Review');
        await table.setProps({ layout: 'cards', stale: true, error: 'Updating', errorState: 'offline' });
        expect(table.get('dd .stage').text()).toBe('Taylor Review');
        expect(table.get('dd .stage').element.disabled).toBe(true);
        expect(table.find('table').exists()).toBe(false);
        await table.setProps({ layout: 'table', stale: false, error: '', errorState: 'error' });
        expect(table.get('td[data-pinned] .stage').element.disabled).toBe(false);
        expect(table.get('input[type="search"]').element.value).toBe('draft');
    });

    it('lets a primary filter own the submit button when there is no search field', async () => {
        const { table } = render({ query: { filters: { status: 'active' } } }, {
            'primary-filter': ({ filters, setFilter }) => h('button', {
                type: 'submit', onClick: () => setFilter('status', 'inactive'),
            }, filters.status),
        });
        expect(table.findAll('form button[type="submit"]')).toHaveLength(1);
        await table.get('form button[type="submit"]').trigger('click');
        await flushPromises();
        expect(table.emitted('apply-query')).toEqual([[{ search: undefined, filters: { status: 'inactive' } }]]);
    });

    it('keeps selection, highlighting and field names when the table becomes a card list', async () => {
        const { table } = render({ layout: 'table', selectable: true });
        expect(table.get('.ui-table-selected-count').classes()).toContain('sr-only');
        await table.setProps({ selectedIds: [8] });
        expect(table.get('.ui-table-toolbar').attributes('data-selecting')).toBe('true');
        expect(table.get('.ui-table-selected-count').classes()).not.toContain('sr-only');
        expect(table.get('tbody tr').attributes('data-selected')).toBe('true');
        await table.setProps({ layout: 'cards' });
        const card = table.get('details.ui-table-card');
        expect(card.attributes('data-selected')).toBe('true');
        expect(card.get('[data-column="stage"] dt').text()).toBe('Stage');
        expect(card.get('[data-column="stage"] dd').text()).toBe('Review');
        await table.setProps({ selectedIds: [] });
        expect(card.attributes('data-selected')).toBeUndefined();
        expect(table.get('.ui-table-toolbar').attributes('data-selecting')).toBeUndefined();
    });

    it('preserves custom mobile cards and blocks selection while rows are stale', async () => {
        const { table } = render({ layout: 'cards', selectable: true }, {
            card: ({ row, selectable, selected, disabled, selectionDisabled, toggle }) => h('button', {
                class: 'custom-card',
                disabled: !selectable || disabled || selectionDisabled,
                onClick: () => toggle(!selected),
            }, row.name),
        });
        const card = () => table.get('.custom-card');
        expect(card().text()).toBe('Taylor');
        expect(table.find('.ui-table-card').exists()).toBe(false);
        await card().trigger('click');
        expect(table.emitted('update:selectedIds')).toEqual([[[8]]]);
        await table.setProps({ stale: true, error: 'Offline', errorState: 'offline' });
        expect(card().element.disabled).toBe(true);
        await card().trigger('click');
        expect(table.emitted('update:selectedIds')).toHaveLength(1);
    });

    it.each(['cards', 'table'])('handles custom states and access loss in the %s layout', async (mode) => {
        const { table } = render({ layout: mode, total: 1, selectable: true, selectedIds: [8] }, {
            loading: () => h('span', 'Loading directory'),
            empty: () => h('span', 'Nothing selected'),
            error: ({ retry, message, disabled }) => h('button', { class: 'retry', onClick: retry, disabled }, message),
        });
        expect(table.text()).toContain('Taylor');
        await table.setProps({ stale: true, error: 'Access denied', errorState: 'forbidden' });
        expect(table.text()).not.toContain('Taylor');
        expect(table.find('[data-test="pagination"]').exists()).toBe(false);
        expect(table.get('.retry').element.disabled).toBe(true);
        expect(table.emitted('update:selectedIds')).toEqual([[[]]]);
        await table.setProps({ errorState: 'offline', error: 'Failed', stale: false });
        await table.get('.retry').trigger('click');
        expect(table.emitted('retry')).toHaveLength(1);
        await table.setProps({ error: '', loading: true });
        expect(table.text()).toContain('Loading directory');
        expect(table.find('[data-test="table-skeleton"]').exists()).toBe(false);
        await table.setProps({ rows: [], loading: false });
        expect(table.text()).toContain('Nothing selected');
    });

    it.each(['account', 'permission', 'eligibility'])('cancels a pending confirmation after a change in %s', async (change) => {
        const action = { key: 'export', label: 'Export' };
        const { table, account } = render({ selectable: true, selectedIds: [8], bulkActions: [action] });
        await table.get('[data-test="bulk-export"]').trigger('click');
        const dialog = () => document.querySelector('[role="alertdialog"]');
        expect(dialog()).not.toBeNull();
        if (change === 'account') account.user = { id: 302 };
        if (change === 'permission') await table.setProps({ bulkActions: [{ ...action, disabled: true }] });
        if (change === 'eligibility') await table.setProps({ canSelect: () => false });
        await flushPromises();
        expect(dialog()).toBeNull();
        expect(table.emitted('bulk-action')).toBeUndefined();
    });
});
