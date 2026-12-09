import { afterEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { h } from 'vue';
import * as ui from '@/components/ui';

const componentNames = [
    'Button', 'IconButton', 'Link', 'Heading', 'Text', 'Badge', 'StatusBadge', 'Avatar', 'Card',
    'Container', 'Stack', 'Grid', 'Divider', 'Image', 'Tooltip', 'Popover', 'Dropdown', 'DropdownItem',
    'Tabs', 'Accordion', 'Breadcrumbs', 'Pagination', 'Skeleton', 'Spinner', 'Progress', 'Alert',
    'Toast', 'EmptyState', 'ErrorState', 'Modal', 'ConfirmDialog', 'Drawer', 'Sheet', 'CommandPalette',
    'DataTable', 'Timeline', 'StatCard', 'Chart', 'Calendar', 'KanbanBoard',
];

const wrappers = [];
const render = (component, options = {}) => {
    const wrapper = mount(component, { attachTo: document.body, ...options });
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
            slots: { default: () => h('button', { 'data-autofocus': '', id: 'apply' }, 'Apply') },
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

    it('supports arrow navigation in tabs without selecting disabled tabs', async () => {
        const tabs = render(ui.UiTabs, {
            props: { items: [{ id: 'active', label: 'Active' }, { id: 'draft', label: 'Draft', disabled: true }, { id: 'closed', label: 'Closed' }] },
            slots: { active: 'Active vacancies', closed: 'Closed vacancies' },
        });

        await tabs.get('[role="tab"][aria-selected="true"]').trigger('keydown', { key: 'ArrowRight' });
        expect(tabs.emitted('update:modelValue').at(-1)).toEqual(['closed']);
        expect(tabs.get('[role="tab"][aria-selected="true"]').text()).toBe('Closed');
        expect(document.activeElement.textContent).toBe('Closed');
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

    it('preserves the data table slots and pagination events', async () => {
        const table = render(ui.UiDataTable, {
            attrs: { columns: [{ key: 'name', label: 'Candidate' }], rows: [{ id: 2, name: 'Taylor' }], caption: 'Applicants', page: 1, lastPage: 2 },
            slots: { 'cell-name': ({ value }) => h('strong', value) },
        });
        expect(table.get('tbody strong').text()).toBe('Taylor');
        await table.get('[data-test="page-next"]').trigger('click');
        expect(table.emitted('update:page')).toEqual([[2]]);
    });
});
