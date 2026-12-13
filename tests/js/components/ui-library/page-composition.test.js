import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import { h } from 'vue';
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiRecordList from '@/components/data-display/UiRecordList.vue';
import UiMatrix from '@/components/tables/UiMatrix.vue';
import UiDisclosure from '@/components/ui/UiDisclosure.vue';
import FormGroup from '@/components/forms/FormGroup.vue';

describe('page composition', () => {
    it('forwards the accessible name, keyboard focus and events to the chosen landmark', async () => {
        const region = mount(UiRegion, {
            attachTo: document.body,
            props: { as: 'section', layout: 'toolbar' },
            attrs: { 'aria-label': 'Actions', tabindex: -1 },
            slots: { default: 'Save' },
        });
        try {
            expect(region.get('section[aria-label="Actions"]').text()).toBe('Save');
            region.vm.focus({ preventScroll: true });
            expect(document.activeElement).toBe(region.element);
            expect(region.vm.element).toBe(region.element);
            await region.trigger('keydown', { key: 'Enter' });
            expect(region.emitted('keydown')).toHaveLength(1);
        } finally {
            region.unmount();
        }
    });

    it('keeps form state with the correct record after sorting', async () => {
        const items = [{ id: 2 }, { id: 4 }];
        const list = mount(UiRecordList, {
            props: { ordered: true, idPrefix: 'item-', items },
            slots: { default: ({ item, index }) => h('input', { 'aria-label': item.id + '-' + index }) },
        });
        await list.get('#item-2 input').setValue('unsaved');
        await list.setProps({ items: [...items].reverse() });
        expect(list.get('ol > li:first-child').attributes('id')).toBe('item-4');
        expect(list.get('#item-2 input').attributes('aria-label')).toBe('2-1');
        expect(list.get('#item-2 input').element.value).toBe('unsaved');
        expect(list.get('#item-4 input').element.value).toBe('');
    });

    it('keeps row and column headers and distinguishes zero from an empty cell', () => {
        const table = mount(UiMatrix, {
            props: { caption: 'Pipeline', columns: [{ label: 'Count' }], rowHeading: 'Team', rows: ['A', 'B'] },
            slots: { default: ({ row }) => row === 'A' ? 0 : null },
        });
        expect(table.get('caption').text()).toBe('Pipeline');
        expect(table.findAll('th[scope="col"]').map(cell => cell.text())).toEqual(['Team', 'Count']);
        expect(table.findAll('th[scope="row"]').map(cell => cell.text())).toEqual(['A', 'B']);
        expect(table.findAll('td').map(cell => cell.text())).toEqual(['0', '']);
    });

    it('renders a native disclosure and preserves disabled fieldset semantics', async () => {
        const panel = mount(UiDisclosure, {
            props: { summary: 'Options' },
            slots: { default: () => h(FormGroup, { legend: 'Permissions', disabled: true }, () => h('input')) },
        });
        expect(panel.element.open).toBe(false);
        await panel.get('summary').trigger('click');
        expect(panel.element.open).toBe(true);
        expect(panel.get('fieldset[disabled] > legend').text()).toBe('Permissions');
        expect(panel.get('input').element.matches(':disabled')).toBe(true);
    });
});
