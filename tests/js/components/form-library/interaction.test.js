import { flushPromises, mount } from '@vue/test-utils';
import { defineComponent, h, nextTick, ref } from 'vue';
import { describe, expect, it } from 'vitest';
import { createPinia } from 'pinia';
import {
    FormCheckbox, FormErrorSummary, FormField, FormRadioGroup,
    FormFileUpload, FormMultiSelect, FormRichTextEditor, FormSkillsSelect, FormSwitch,
} from '@/components/forms';

function field(Component, initial, props = {}, field = {}) {
    const value = ref(initial);
    const wrapper = mount(defineComponent({
        setup: () => () => h(FormField, field, () => h(Component, {
            ...props, modelValue: value.value, 'onUpdate:modelValue': (update) => { value.value = update; },
        })),
    }), { attachTo: document.body, global: { plugins: [createPinia()] } });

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

    it('preserves numeric choices and submitted names in a readonly multiple select', async () => {
        const wrapper = mount(FormMultiSelect, {
            props: {
                name: 'job_ids[]', modelValue: [1],
                options: [{ value: 1, label: 'First' }, { value: 2, label: 'Second' }],
            },
            attrs: { 'aria-label': 'Vacancies' },
        });
        const select = wrapper.get('select');
        expect(select.element.options[0].selected).toBe(true);
        await select.setValue(['1', '2']);
        expect(wrapper.emitted('update:modelValue')).toEqual([[[1, 2]]]);
        await wrapper.setProps({ modelValue: [1, 2], readonly: true });
        expect(select.element.disabled).toBe(true);
        expect(wrapper.findAll('input[name="job_ids[]"]').map((input) => input.element.value)).toEqual(['1', '2']);
        wrapper.unmount();
    });

    it('emits selected files to the owner of the draft in picker mode', async () => {
        const wrapper = mount(FormFileUpload, { props: { multiple: true, picker: true }, global: { plugins: [createPinia()] } });
        const input = wrapper.get('input');
        const file = new File(['sample'], 'example.pdf', { type: 'application/pdf' });
        Object.defineProperty(input.element, 'files', { value: [file] });
        await input.trigger('change');
        expect(wrapper.emitted('pick')).toEqual([[[file]]]);
        expect(wrapper.emitted('update:modelValue')).toBeUndefined();
        wrapper.unmount();
    });

    it('focuses the invalid input when the summary is announced and keeps the summary actionable', async () => {
        const wrapper = mount(defineComponent({
            setup: () => () => h('form', [
                h(FormErrorSummary, { errors: { email: ['Enter an email.'] }, fieldIds: { email: 'summary-email' }, focusOnError: true }),
                h('input', { id: 'summary-email' }),
            ]),
        }), { attachTo: document.body, global: { plugins: [createPinia()] } });
        await flushPromises();

        expect(document.activeElement).toBe(wrapper.get('input').element);
        expect(wrapper.find('a').exists()).toBe(false);
        await wrapper.get('button[type="button"]').trigger('click');
        expect(document.activeElement).toBe(wrapper.get('input').element);
    });

    it('resolves nested error paths within the current form in document order', async () => {
        const wrapper = mount(defineComponent({
            setup: () => () => h('div', [
                h('form', [h('input', { name: 'title' })]),
                h('form', [
                    h(FormErrorSummary, {
                        errors: { 'skills.0': ['Choose a skill.'], 'company.title': ['Enter a title.'] },
                        focusOnError: true,
                    }),
                    h('input', { name: 'company[title]' }),
                    h('select', { name: 'skills[]', disabled: true }),
                ]),
            ]),
        }), { attachTo: document.body, global: { plugins: [createPinia()] } });
        await flushPromises();
        expect(document.activeElement).toBe(wrapper.get('[name="company[title]"]').element);
        wrapper.unmount();
    });

    it('focuses the editable part of a combobox without assigning it a submitted name', async () => {
        const wrapper = mount(defineComponent({
            setup: () => () => h('form', [
                h(FormErrorSummary, { errors: { 'skills.0': ['Choose an available skill.'] }, focusOnError: true }),
                h(FormField, { name: 'skills', label: 'Skills' }, () => h(FormSkillsSelect)),
            ]),
        }), { attachTo: document.body, global: { plugins: [createPinia()] } });
        await flushPromises();
        const search = wrapper.get('[role=combobox]');
        expect(search.attributes('name')).toBeUndefined();
        expect(document.activeElement).toBe(search.element);
        wrapper.unmount();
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
        const wrapper = mount(FormRichTextEditor, {
            attrs: { 'aria-label': 'Vacancy description' },
            global: { plugins: [createPinia()] },
        });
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

    it('opens legacy JSON-mode text literally and serializes the original line breaks', async () => {
        const { wrapper } = field(FormRichTextEditor, '<em>Stored text</em>\nNext line',
            { format: 'json' }, { label: 'Description', name: 'description' });
        await flushPromises();
        const input = wrapper.get('[role=textbox]');
        expect(input.find('em').exists()).toBe(false);
        expect(input.findAll('p').map((paragraph) => paragraph.text())).toEqual(['<em>Stored text</em>', 'Next line']);
        const payload = JSON.parse(wrapper.get('input[type=hidden]').element.value);
        expect(payload.content[0].content[0].text).toBe('<em>Stored text</em>');
        wrapper.unmount();
    });
});
