import { flushPromises, mount } from '@vue/test-utils';
import { createPinia } from 'pinia';
import { describe, expect, it } from 'vitest';
import UiTabs from '@/components/navigation/UiTabs.vue';
import UiPagination from '@/components/navigation/UiPagination.vue';
import UiDisclosure from '@/components/ui/UiDisclosure.vue';
import UiAccordion from '@/components/ui/UiAccordion.vue';
import UiEditorFields from '@/components/editors/UiEditorFields.vue';
import { languageFields, languageFlags } from '@/modules/admin/languageFields';

const render = (component, props, slots = {}) => mount(component, {
    props, slots, attachTo: document.body, global: { plugins: [createPinia()] },
});

describe('Reka composition across page templates', () => {
    it('keeps the existing table connected to each trigger and emits one selection', async () => {
        const items = [{ id: 'list', label: 'List' }, { id: 'tree', label: 'Tree' }];
        const tabs = render(UiTabs, { items }, { shared: '<input value="draft">' });
        await flushPromises();
        const panel = tabs.get('[role=tabpanel]');
        const controls = tabs.findAll('[role=tab]');
        for (const button of controls) expect(button.attributes('aria-controls')).toBe(panel.attributes('id'));
        await controls[1].trigger('mousedown', { button: 0 });
        await controls[1].trigger('click');
        expect(tabs.emitted('change')).toEqual([[items[1]]]);
        expect(panel.attributes('aria-labelledby')).toBe(controls[1].attributes('id'));
        expect(tabs.get('input').element).toBe(panel.get('input').element);
    });

    it('preserves numeric ids, state from other FAQ groups and inactive inputs', async () => {
        const items = [{ id: 0, label: 'A' }, { id: 2, label: 'B' }];
        const group = render(UiAccordion, { items, multiple: true, modelValue: ['elsewhere'] }, { 0: '<input value="draft">' });
        await flushPromises();
        await group.get('button').trigger('click');
        expect(group.emitted('update:modelValue')).toEqual([[['elsewhere', 0]]]);
        expect(group.get('input').element.value).toBe('draft');
        const single = render(UiAccordion, { items });
        await flushPromises();
        for (const index of [0, 1, 1]) await single.findAll('button')[index].trigger('click');
        expect(single.emitted('update:modelValue')).toEqual([[0], [2], [null]]);
    });

    it('renders a localized page range and blocks changes while loading', async () => {
        const pager = render(UiPagination, { page: 5, lastPage: 18, pageLabel: number => 'Item ' + number });
        const active = pager.get('[aria-current=page]');
        expect(active.attributes('aria-label')).toBe('Item 5');
        await pager.get('[aria-label="Item 6"]').trigger('click');
        expect(pager.emitted('change')).toEqual([[6]]);
        await pager.setProps({ loading: true });
        expect(pager.findAll('button').every(button => button.element.disabled)).toBe(true);
    });

    it('syncs a native disclosure opened by form error handling', async () => {
        const wrapper = render(UiDisclosure, { summary: 'Details' }, { default: '<input>' });
        wrapper.element.open = true;
        await wrapper.trigger('toggle');
        expect(wrapper.get('summary').attributes('aria-expanded')).toBe('true');
        await wrapper.get('summary').trigger('click');
        expect(wrapper.element.open).toBe(false);
    });

    it('builds localized editor fields with the original keys, typed values and server errors', async () => {
        const t = key => key;
        const fields = [...languageFields(t, [{ value: 'rtl', label: 'RTL' }], []), ...languageFlags(t)];
        const editor = render(UiEditorFields, { fields, values: { active: true }, errors: { name: 'Required' } });
        await editor.get('[name=name]').setValue('  French  ');
        await editor.get('[name=sort_order]').setValue('7');
        await editor.get('[name=direction]').setValue('rtl');
        await editor.get('[name=active]').setValue(false);
        expect(editor.emitted('change')).toEqual([['name', 'French'], ['sort_order', 7], ['direction', 'rtl'], ['active', false]]);
        await editor.setProps({ errors: { native_name: 'Invalid label' }, busy: true });
        expect(editor.text()).toContain('Invalid label');
        expect(editor.get('[name=native_name]').element.disabled).toBe(true);
    });
});
