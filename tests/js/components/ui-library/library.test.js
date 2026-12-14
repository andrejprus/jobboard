import { afterEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { createPinia } from 'pinia';
import { h } from 'vue';
import * as ui from '@/components/ui';
import { useAuthStore } from '@/stores/auth';

const componentNames = [
    'Button', 'IconButton', 'Link', 'Heading', 'Text', 'Badge', 'StatusBadge', 'Avatar', 'Card',
    'Container', 'Stack', 'Grid', 'Divider', 'Image', 'Tooltip', 'Popover', 'Dropdown', 'DropdownItem',
    'Tabs', 'Accordion', 'Breadcrumbs', 'Pagination', 'Skeleton', 'Spinner', 'Progress', 'Alert',
    'Toast', 'EmptyState', 'ErrorState', 'Modal', 'ConfirmDialog', 'Drawer', 'Sheet', 'CommandPalette',
    'DataTable', 'Timeline', 'StatCard', 'Chart', 'Calendar', 'KanbanBoard',
];

const wrappers = [];
const render = (component, options = {}) => {
    const wrapper = mount(component, { attachTo: document.body, global: { plugins: [createPinia()] }, ...options });
    wrappers.push(wrapper);
    return wrapper;
};

afterEach(() => {
    wrappers.splice(0).forEach((wrapper) => wrapper.unmount());
    vi.useRealTimers();
    document.body.innerHTML = '';
});

describe('shared UI library', () => {
    it('exports every requested component', () => {
        for (const name of componentNames) expect(ui[`Ui${name}`], name).toBeTruthy();
    });

    it('requests a local avatar at its display size and keeps the company context', async () => {
        const avatar = render(ui.UiAvatar, {
            props: { name: 'Taylor', src: '/api/v1/employer/candidates/25/avatar?company_id=12', size: 'md' },
        });
        const image = avatar.get('img');
        expect(image.attributes('src')).toBe('/api/v1/employer/candidates/25/avatar?company_id=12&w=40');
        expect(image.attributes('srcset')).toContain('company_id=12&w=80 2x');
        expect(image.attributes('width')).toBe('40');
        expect(image.attributes('height')).toBe('40');
        expect(image.attributes('loading')).toBe('lazy');
        await avatar.setProps({ src: null });
        expect(avatar.find('img').exists()).toBe(false);
    });

    it('sets heading sizes by document role and allows a display heading', async () => {
        const heading = render(ui.UiHeading, { props: { as: 'h1' }, slots: { default: 'Job search' } });
        expect(heading.attributes('data-size')).toBe('lg');
        await heading.setProps({ as: 'h2' });
        expect(heading.attributes('data-size')).toBe('md');
        await heading.setProps({ as: 'h3' });
        expect(heading.attributes('data-size')).toBe('sm');
        await heading.setProps({ as: 'h1', size: 'xl' });
        expect(heading.attributes('data-size')).toBe('xl');
    });

    it('blocks activation of a busy or disabled control', async () => {
        const button = render(ui.UiButton, { props: { loading: true, href: '/submit' }, slots: { default: 'Save' } });
        expect(button.element.tagName).toBe('BUTTON');
        expect(button.attributes('aria-busy')).toBe('true');
        expect(button.attributes('disabled')).toBeDefined();
        await button.trigger('click');
        expect(button.emitted('click')).toBeUndefined();

        await button.setProps({ loading: false, href: undefined });
        await button.trigger('click');
        expect(button.emitted('click')).toHaveLength(1);
    });

    it('opens a modal with focus, traps tab and returns focus on Escape', async () => {
        const opener = document.createElement('button');
        opener.textContent = 'Open';
        document.body.append(opener);
        opener.focus();
        const dialog = render(ui.UiModal, {
            props: { open: true, title: 'Review vacancy', 'onUpdate:open': (open) => dialog.setProps({ open }) },
            slots: { default: () => [
                h('button', { 'data-autofocus': '', id: 'apply' }, 'Apply'),
                h('input', { type: 'hidden', value: 'server-managed' }),
                h('div', { hidden: true }, [h('button', 'Hidden action')]),
                h('button', { tabindex: '-1' }, 'Programmatic action'),
            ] },
        });
        await flushPromises();

        const surface = document.querySelector('dialog');
        expect(document.getElementById(surface.getAttribute('aria-labelledby')).textContent).toBe('Review vacancy');
        expect(document.activeElement.id).toBe('apply');
        surface.dispatchEvent(new KeyboardEvent('keydown', { key: 'Tab', bubbles: true, cancelable: true }));
        expect(document.activeElement.getAttribute('aria-label')).toBe('Close dialog');
        surface.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true, cancelable: true }));
        await flushPromises();
        expect(document.querySelector('dialog')).toBeNull();
        expect(document.activeElement).toBe(opener);
    });

    it('keeps the selected panel visible while further navigation is disabled', async () => {
        const tabs = render(ui.UiTabs, {
            props: { items: [{ id: 'list', label: 'List' }, { id: 'tree', label: 'Tree' }], modelValue: 'tree' },
            slots: { tree: 'Editable occupations' },
        });

        await tabs.setProps({ disabled: true });
        expect(tabs.get('[role="tab"][aria-selected="true"]').text()).toBe('Tree');
        expect(tabs.findAll('[role="tabpanel"]')[1].isVisible()).toBe(true);
        await tabs.get('[role="tab"]').trigger('click');
        expect(tabs.emitted('update:modelValue')).toBeUndefined();
        await tabs.setProps({ disabled: false });
        expect(tabs.get('[role="tab"][aria-selected="true"]').text()).toBe('Tree');
    });

    it('supports arrow navigation in tabs without selecting disabled tabs', async () => {
        const tabs = render(ui.UiTabs, {
            props: { items: [{ id: 'active', label: 'Active' }, { id: 'draft', label: 'Draft', disabled: true }, { id: 'closed', label: 'Closed' }] },
            slots: { active: 'Active vacancies', closed: 'Closed vacancies' },
        });

        await flushPromises();
        await tabs.get('[role="tab"][aria-selected="true"]').trigger('keydown', { key: 'ArrowRight' });
        await flushPromises();
        expect(tabs.emitted('update:modelValue').at(-1)).toEqual(['closed']);
        expect(tabs.get('[role="tab"][aria-selected="true"]').text()).toBe('Closed');
        expect(document.activeElement.textContent).toBe('Closed');
    });

    it('follows the reading direction for horizontal tabs inside an RTL region', async () => {
        const tabs = render(ui.UiTabs, {
            attrs: { dir: 'rtl' },
            props: { items: [{ id: 'one', label: 'One' }, { id: 'two', label: 'Two' }, { id: 'three', label: 'Three' }] },
        });

        await flushPromises();
        await tabs.get('[role="tab"][aria-selected="true"]').trigger('keydown', { key: 'ArrowLeft' });
        await flushPromises();
        expect(tabs.emitted('update:modelValue').at(-1)).toEqual(['two']);
        expect(document.activeElement.textContent).toBe('Two');
        await tabs.get('[role="tab"][aria-selected="true"]').trigger('keydown', { key: 'ArrowRight' });
        await flushPromises();
        expect(document.activeElement.textContent).toBe('One');
    });

    it('provides keyboard navigation and meaningful selection in a menu', async () => {
        const menu = render(ui.UiDropdown, {
            props: { label: 'Actions', items: [{ id: 'copy', label: 'Copy' }, { id: 'pause', label: 'Pause', disabled: true }, { id: 'close', label: 'Close vacancy' }] },
        });
        await menu.get('[aria-haspopup="menu"]').trigger('keydown', { key: 'ArrowDown' });
        await flushPromises();
        expect(document.activeElement.textContent).toBe('Copy');
        await menu.get('[role="menu"]').trigger('keydown', { key: 'ArrowDown' });
        expect(document.activeElement.textContent).toBe('Close vacancy');
        await menu.get('[role="menuitem"]:last-child').trigger('click');
        expect(menu.emitted('select')[0][0].id).toBe('close');
        expect(menu.find('[role="menu"]').exists()).toBe(false);
    });

    it('blocks selection through a custom slot while the controlled menu is read-only', async () => {
        const item = { id: 'copy', label: 'Copy' };
        const menu = render(ui.UiDropdown, {
            props: { open: true, readonly: true },
            slots: { default: ({ select }) => h('button', { type: 'button', role: 'menuitem', onClick: () => select(item) }, item.label) },
        });
        expect(menu.get('[aria-haspopup="menu"]').attributes('aria-disabled')).toBe('true');
        await menu.get('[role="menuitem"]').trigger('click');
        expect(menu.emitted('select')).toBeUndefined();
        await menu.setProps({ readonly: false });
        await menu.get('[role="menuitem"]').trigger('click');
        expect(menu.emitted('select')).toEqual([[item]]);
    });

    it('keeps progress attributes valid when a measurement cannot be calculated', async () => {
        const component = render(ui.UiProgress, { props: { value: Number.NaN, max: Number.NaN, showValue: true } });
        expect(component.get('progress').attributes('value')).toBeUndefined();
        expect(component.get('progress').attributes('max')).toBe('100');
        expect(component.text()).not.toContain('NaN');
        await component.setProps({ value: 0, max: 10 });
        expect(component.get('progress').attributes('value')).toBe('0');
        expect(component.text()).toContain('0%');
    });

    it('matches commands by label, moves among results and emits the selected command', async () => {
        const palette = render(ui.UiCommandPalette, { props: { open: true, items: [
            { id: 'jobs', label: 'Manage vacancies' }, { id: 'applicants', label: 'Find applicants' },
        ] } });
        await flushPromises();
        const input = document.querySelector('[role="combobox"]');
        input.value = 'appl';
        input.dispatchEvent(new Event('input', { bubbles: true }));
        await flushPromises();
        expect(document.querySelectorAll('[role="option"]')).toHaveLength(1);
        input.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true }));
        expect(palette.emitted('select')[0][0].id).toBe('applicants');
    });

    it('emits an application move through its select without drag-and-drop', async () => {
        const applicant = { id: 8, label: 'Engineer' };
        const board = render(ui.UiKanbanBoard, {
            props: { columns: [{ key: 'new', name: 'New', applications: [applicant] }, { key: 'review', name: 'Review', applications: [] }] },
        });
        await board.get('select').setValue('review');
        expect(board.emitted('move')).toEqual([[{ item: applicant, from: 'new', to: 'review' }]]);
    });

    it('moves focus into the next month and selects a date from the keyboard', async () => {
        const calendar = render(ui.UiCalendar, { props: { modelValue: '2026-12-31', label: 'Interview calendar' } });
        await calendar.get('[data-date="2026-12-31"]').trigger('keydown', { key: 'ArrowRight' });
        await flushPromises();
        expect(document.activeElement.dataset.date).toBe('2027-01-01');
        await calendar.get('[data-date="2027-01-01"]').trigger('click');
        expect(calendar.emitted('update:modelValue').at(-1)).toEqual(['2027-01-01']);
    });

    it('identifies interview days in text and keeps the date as the button name', async () => {
        const calendar = render(ui.UiCalendar, {
            props: {
                initialMonth: '2026-12-01',
                locale: 'en-GB',
                events: [
                    { date: '2026-12-07', label: 'Portfolio review' },
                    { date: '2026-12-07', label: 'Technical interview' },
                ],
            },
        });
        const day = calendar.get('[data-date="2026-12-07"]');
        expect(day.attributes('aria-label')).toMatch(/^Monday,? 7 December 2026$/);
        expect(day.find('.ui-calendar-event-count').exists()).toBe(false);
        expect(calendar.get('[aria-selected="false"]:has([data-date="2026-12-07"]) .ui-calendar-event-count').text()).toBe('2');
        expect(document.getElementById(day.attributes('aria-describedby'))?.textContent).toContain('Technical interview');
        expect(calendar.get('[data-date="2026-12-08"]').attributes('aria-describedby')).toBeUndefined();
    });

    it('provides different status symbols by default and preserves a custom icon slot', () => {
        const warning = render(ui.UiAlert, { props: { variant: 'warning', message: 'Enter the missing details' } });
        const success = render(ui.UiAlert, { props: { variant: 'success', message: 'Details saved' } });
        expect(warning.get('svg.ui-icon').classes()).toContain('lucide-triangle-alert');
        expect(success.get('svg.ui-icon').classes()).toContain('lucide-circle-check');
        const custom = render(ui.UiAlert, { slots: { icon: '<span data-test="custom-status-icon">!</span>' } });
        expect(custom.find('[data-test="custom-status-icon"]').exists()).toBe(true);
        expect(custom.find('svg').exists()).toBe(false);
    });

    it('preserves the data table slots and pagination events', async () => {
        const table = render(ui.UiDataTable, {
            attrs: { columns: [{ key: 'name', label: 'Candidate' }], rows: [{ id: 2, name: 'Taylor' }], caption: 'Applicants', page: 1, lastPage: 2 },
            slots: { 'cell-name': ({ value }) => h('strong', value) },
        });
        expect(table.get('tbody strong').text()).toBe('Taylor');
        await table.get('[data-test="page-next"]').trigger('click');
        expect(table.emitted('update:page')).toEqual([[2]]);
    });

    it('selects eligible IDs from the server page and confirms the same set', async () => {
        const table = render(ui.UiDataTable, {
            props: {
                columns: [{ key: 'name', label: 'Candidate' }],
                rows: [{ id: 8, name: 'Taylor' }, { id: 2, name: 'Pat' }, { id: 5, name: 'Alex' }],
                caption: 'Applicants', total: 240, lastPage: 80, selectable: true, selectionLimit: 1,
                canSelect: (row) => row.id !== 8, bulkActions: [{ key: 'delete', label: 'Delete' }],
            },
        });
        await table.get('[data-test="select-page"]').setValue(true);
        expect(table.emitted('update:selectedIds')).toEqual([[[2]]]);
        await table.setProps({ selectedIds: [2] });
        await table.get('[data-test="bulk-delete"]').trigger('click');
        expect(document.querySelector('[role="alertdialog"]').textContent).toContain('Records selected: 1');
        expect(table.emitted('bulk-action')).toBeUndefined();
        [...document.querySelectorAll('[role="alertdialog"] button')].find((button) => button.textContent.trim() === 'Delete').click();
        expect(table.emitted('bulk-action')).toEqual([[{ key: 'delete', ids: [2] }]]);
        await table.get('[data-test="bulk-delete"]').trigger('click');
        await table.setProps({ page: 2 });
        expect(document.querySelector('[role="alertdialog"]')).toBeNull();
    });

    it('isolates saved table columns by account and returns to a previous account’s settings', async () => {
        const pinia = createPinia();
        const auth = useAuthStore(pinia);
        const key = 'jobboard:table:v1:1001:test.applicants';
        localStorage.setItem(key, JSON.stringify({ order: ['stage', 'name', 'removed'], hidden: ['name', 'detail'] }));
        auth.user = { id: 1001 };
        try {
            const table = render(ui.UiDataTable, {
                global: { plugins: [pinia] },
                props: {
                    columns: [{ key: 'name', label: 'Candidate' }, { key: 'stage', label: 'Stage' }, { key: 'detail', label: 'Details' }],
                    caption: 'Applicants', tableKey: 'test.applicants',
                },
            });
            const headers = () => table.findAll('th').map((header) => header.text());
            expect(headers()).toEqual(['Stage', 'Candidate', 'Details']);
            auth.user = { id: 1002 };
            await flushPromises();
            expect(headers()).toEqual(['Candidate', 'Stage', 'Details']);
            auth.user = { id: 1001 };
            await flushPromises();
            expect(headers()).toEqual(['Stage', 'Candidate', 'Details']);
        } finally {
            localStorage.removeItem(key);
        }
    });

    it('suspends table actions while loading and exposes a loading slot', async () => {
        const table = render(ui.UiDataTable, {
            props: {
                columns: [{ key: 'name', label: 'Candidate', sortable: true }],
                rows: [{ id: 2, name: 'Taylor' }], caption: 'Applicants', page: 1, lastPage: 2, loading: true,
            },
            slots: { loading: 'Refreshing applicants' },
        });
        expect(table.get('[data-test="sort-button"]').attributes('disabled')).toBeDefined();
        await table.get('[data-test="sort-button"]').trigger('click');
        expect(table.emitted('sort')).toBeUndefined();
        expect(table.text()).toContain('Refreshing applicants');
    });

    it('uses the visible columns to shape table skeleton rows', () => {
        const table = render(ui.UiDataTable, {
            props: { columns: [{ key: 'name', label: 'Candidate' }, { key: 'stage', label: 'Stage' }], caption: 'Applicants', loading: true },
        });
        expect(table.get('table').findAll('thead th')).toHaveLength(2);
        const skeletons = table.findAll('tbody tr[data-test="table-skeleton"]');
        expect(skeletons).toHaveLength(4);
        expect(skeletons.every((row) => row.findAll('td').length === 2)).toBe(true);
        expect(table.get('[role="status"]').text()).toContain('Loading');
    });

    it('retains a loaded page for a transient refresh failure and hides it on denied access', async () => {
        const table = render(ui.UiDataTable, {
            props: { columns: [{ key: 'name', label: 'Candidate' }], rows: [{ id: 1, name: 'Taylor' }],
                caption: 'Applicants', stale: true, error: 'Connection lost', errorState: 'offline' },
        });
        expect(table.get('[data-test="data-row"]').text()).toBe('Taylor');
        expect(table.get('[data-state="stale"]').text()).toContain('Connection lost');
        await table.get('[data-test="state-action"]').trigger('click');
        expect(table.emitted('retry')).toHaveLength(1);
        await table.setProps({ error: 'Access denied', errorState: 'forbidden' });
        expect(table.find('[data-test="data-row"]').exists()).toBe(false);
        expect(table.get('[data-state="forbidden"]').text()).toContain('Access denied');
        expect(table.find('[data-test="state-action"]').exists()).toBe(false);
    });

    it('exposes custom statistic and chart content through the public components', () => {
        const statistic = render(ui.UiStatCard, {
            props: { label: 'Open jobs', value: 3 },
            slots: { value: ({ formatted }) => h('strong', `${formatted} open`) },
        });
        expect(statistic.get('strong').text()).toBe('3 open');

        const chart = render(ui.UiChart, { props: { title: 'Applicants' }, slots: { empty: 'No applications yet' } });
        expect(chart.text()).toContain('No applications yet');
    });
});
