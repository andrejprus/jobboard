import { flushPromises, mount } from '@vue/test-utils';
import { defineComponent, h, nextTick, ref } from 'vue';
import { describe, expect, it } from 'vitest';
import {
    FormCheckbox, FormErrorSummary, FormField, FormLocationSelect, FormRadioGroup,
    FormRichTextEditor, FormSkillsSelect, FormSwitch,
} from '@/components/forms';

function field(Component, initial, props = {}, field = {}) {
    const value = ref(initial);
    const wrapper = mount(defineComponent({
        setup: () => () => h(FormField, field, () => h(Component, {
            ...props, modelValue: value.value, 'onUpdate:modelValue': (update) => { value.value = update; },
        })),
    }), { attachTo: document.body });

    return { wrapper, value };
}

describe('form composition', () => {
    it('submits native checkbox and radio state with typed Vue values', async () => {
        const choices = field(FormRadioGroup, 1, { options: [{ value: 1, label: 'First' }, { value: 2, label: 'Second' }] }, { label: 'Choices', required: true });
        const radios = choices.wrapper.findAll('input[type=radio]');
        expect(radios[0].attributes('name')).toBe(radios[1].attributes('name'));
        expect(radios[0].element.required).toBe(true);
        await radios[1].setValue();
        expect(choices.value.value).toBe(2);

        const boxes = field(FormCheckbox, [], { value: 'feature', label: 'Enable feature' });
        await boxes.wrapper.get('input').setValue(true);
        expect(boxes.value.value).toEqual(['feature']);

        const toggle = field(FormSwitch, false, {}, { label: 'Notify me' });
        await toggle.wrapper.get('[role=switch]').setValue(true);
        expect(toggle.value.value).toBe(true);
    });

    it('uses the parent choice and clears stale descendants in a location group', async () => {
        const { wrapper, value } = field(FormLocationSelect, { country: 1, region: 2, city: 3 }, {
            countries: [{ value: 1, label: 'Lithuania' }, { value: 5, label: 'Latvia' }],
            regions: [{ value: 2, label: 'Vilnius County', parent_id: 1 }, { value: 6, label: 'Riga Region', parent_id: 5 }],
            cities: [{ value: 3, label: 'Vilnius', parent_id: 2 }, { value: 7, label: 'Riga', parent_id: 6 }],
        }, { label: 'Location', name: 'place', required: true });
        const [country, region, city] = wrapper.findAll('select');
        expect(city.element.value).toBe('3');
        expect(country.attributes('name')).toBe('place[country]');
        await country.setValue('5');
        expect(value.value).toEqual({ country: 5, region: null, city: null });
        expect(region.text()).toContain('Riga Region');
        expect(region.text()).not.toContain('Vilnius County');
        await region.setValue('6');
        expect(city.text()).toContain('Riga');
    });

    it('selects and removes skills without submitting the search text', async () => {
        const { wrapper, value } = field(FormSkillsSelect, [], { options: [{ id: 21, name: 'Vue' }] }, { label: 'Skills', name: 'skills[]', required: true });
        const search = wrapper.get('[role=combobox]');
        await search.setValue('Vu');
        await search.trigger('keydown', { key: 'Enter' });
        expect(value.value).toEqual([{ id: 21, name: 'Vue' }]);
        expect(wrapper.get('input[type=hidden]').attributes('name')).toBe('skills[]');
        expect(wrapper.get('input[type=hidden]').element.value).toBe('21');
        expect(search.element.validationMessage).toBe('');
        await wrapper.get('button[aria-label="Remove Vue"]').trigger('click');
        expect(value.value).toEqual([]);
        expect(search.element.validationMessage).not.toBe('');
    });

    it('links an announced validation summary to the actual input', async () => {
        const wrapper = mount(defineComponent({
            setup: () => () => h('form', [
                h(FormErrorSummary, { errors: { email: ['Enter an email.'] }, fieldIds: { email: 'summary-email' }, focusOnError: true }),
                h('input', { id: 'summary-email' }),
            ]),
        }), { attachTo: document.body });
        await flushPromises();

        expect(document.activeElement).toBe(wrapper.get('h2').element);
        await wrapper.get('a').trigger('click');
        expect(document.activeElement).toBe(wrapper.get('input').element);
    });

    it('renders Tiptap with its field label and prevents unsafe rich-text content', async () => {
        const { wrapper, value } = field(FormRichTextEditor,
            '<p>Build <strong>products</strong></p><script>doNotInclude()</script><a href="javascript:doNotInclude()">Unsafe address</a>',
            { placeholder: 'Describe the work' }, { label: 'Job description', name: 'description', required: true });
        await flushPromises();
        const body = wrapper.get('[role=textbox]');
        expect(body.attributes('aria-labelledby')).toBe(wrapper.get('label').attributes('id'));
        expect(body.find('strong').text()).toBe('products');
        expect(body.find('script').exists()).toBe(false);
        expect(body.find('a').exists()).toBe(false);

        const rich = wrapper.findComponent(FormRichTextEditor).vm.editor;
        rich.commands.setContent('<h2>Engineering</h2><ul><li>Ship features</li></ul>');
        await nextTick();
        expect(value.value).toContain('<h2>Engineering</h2>');
        expect(value.value).toContain('<li><p>Ship features</p></li>');
        expect(wrapper.get('input[type=hidden]').element.value).toBe(value.value);

        rich.commands.clearContent();
        await nextTick();
        const validation = wrapper.get('input[required]');
        await validation.trigger('invalid');
        expect(wrapper.get('[role=alert]').text()).toContain('Enter a description.');
    });

    it('sets valid and reversible ARIA states on the Tiptap editor', async () => {
        const flags = {
            'aria-required': false, 'aria-readonly': false, 'aria-busy': false, 'aria-disabled': false, 'aria-invalid': false,
        };
        const wrapper = mount(FormRichTextEditor, { attrs: { 'aria-label': 'Vacancy description' } });
        await flushPromises();
        const input = wrapper.get('[role=textbox]');
        for (const [attribute, state] of Object.entries(flags)) expect(input.attributes(attribute)).toBe(String(state));
        for (const attribute of ['aria-describedby', 'aria-labelledby', 'aria-errormessage']) expect(input.attributes(attribute)).toBeUndefined();
        expect(input.attributes('aria-label')).toBe('Vacancy description');

        await wrapper.setProps({ required: true, readonly: true, loading: true, invalid: true });
        for (const attribute of Object.keys(flags)) expect(input.attributes(attribute)).toBe('true');
        expect(input.attributes('contenteditable')).toBe('false');
        expect(input.attributes('tabindex')).toBe('-1');

        await wrapper.setProps({ required: false, readonly: false, loading: false, invalid: false });
        for (const attribute of Object.keys(flags)) expect(input.attributes(attribute)).toBe('false');
        expect(input.attributes('contenteditable')).toBe('true');
        expect(input.attributes('tabindex')).toBe('0');
        wrapper.unmount();
    });
});
