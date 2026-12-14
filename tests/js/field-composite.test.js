import { h, nextTick, reactive, ref } from 'vue';
import { describe, expect, it, vi } from 'vitest';
import { flushPromises, mountPage } from './helpers';
import {
    FormDateRangePicker, FormField, FormFileUpload, FormImageUpload, FormRichTextEditor, FormTagInput,
} from '@/components/forms';
import FormTextList from '@/components/forms/FormTextList.vue';
import UiForm from '@/components/forms/UiForm.vue';
import lithuanian from '@/localization/locales/lt.json';
import { useLanguageStore } from '@/stores/language';

async function mountField(component, initial, props = {}, field = {}, slots = {}) {
    const value = ref(initial);
    const attributes = reactive({ name: 'profile', label: 'Profile', description: 'Help', ...field });
    const onSubmit = vi.fn();
    const { wrapper, pinia } = await mountPage({
        render: () => h(UiForm, { onSubmit }, () => [
            h('p', { id: 'additional' }, 'Extra information'),
            h(FormField, attributes, () => h(component, {
                ...props, 'aria-describedby': 'additional additional', modelValue: value.value,
                'onUpdate:modelValue': (update) => { value.value = update; },
            }, slots)),
        ]),
    }, { attachTo: document.body });
    return { wrapper, value, attributes, onSubmit, language: useLanguageStore(pinia) };
}

function checkLinks(wrapper, input) {
    const control = input.element;
    const ids = wrapper.findAll('[id]').map((item) => item.element.id);
    expect(new Set(ids).size).toBe(ids.length);
    const label = wrapper.get('.form-label').element;
    if (control.hasAttribute('contenteditable')) expect(input.attributes('aria-labelledby').split(' ')).toContain(label.id);
    else expect(label.control).toBe(control);
    const descriptions = input.attributes('aria-describedby').split(' ');
    expect(new Set(descriptions).size).toBe(descriptions.length);
    expect(descriptions).toContain('additional');
    for (const id of descriptions) expect(ids).toContain(id);
    for (const message of wrapper.findAll('[data-form-field] .form-error, [data-form-field] .form-description[id]')) {
        expect(descriptions).toContain(message.element.id);
    }
    const error = input.attributes('aria-errormessage');
    if (wrapper.find('[data-form-field] .form-error').exists()) {
        expect(wrapper.get('[data-form-field]').attributes()).toHaveProperty('data-invalid');
        expect(input.attributes('aria-invalid')).toBe('true');
        expect(descriptions).toContain(error);
        expect(document.getElementById(error).classList.contains('form-error')).toBe(true);
    } else {
        expect(wrapper.get('[data-form-field]').attributes()).not.toHaveProperty('data-invalid');
        expect(input.attributes('aria-invalid')).not.toBe('true');
        expect(error).toBeUndefined();
    }
}

describe('composite FormField controls', () => {
    it.each([
        ['files', FormFileUpload, 'sample.pdf', 'application/pdf'],
        ['images', FormImageUpload, 'sample.png', 'image/png'],
    ])('links drop instructions and one rejection to the %s input and clears it on a valid selection', async (_, component, name, type) => {
        const { wrapper, value, onSubmit, language } = await mountField(component, [], { dropzone: true, accept: type, multiple: true }, { required: true });
        const input = wrapper.get('input[type="file"]');
        const field = wrapper.get('.form-field');
        expect(field.attributes()).not.toHaveProperty('data-filled');
        checkLinks(wrapper, input);
        expect(input.element.labels[0].textContent).toContain('Profile');
        expect(input.element.name).toBe('profile');
        const choose = async (file) => {
            Object.defineProperty(input.element, 'files', { configurable: true, value: [file] });
            await input.trigger('change');
            await flushPromises();
        };
        await choose(new File(['x'], 'wrong.txt', { type: 'text/plain' }));
        expect(input.element.validationMessage).toContain('wrong.txt');
        expect(wrapper.findAll('.form-error')).toHaveLength(1);
        checkLinks(wrapper, input);
        await wrapper.get('form').trigger('submit');
        await flushPromises();
        expect(onSubmit).not.toHaveBeenCalled();
        expect(document.activeElement).toBe(input.element);
        language.prime({ languages: [{ code: 'lt' }], translations: { locale: 'lt', groups: ['components'], entries: lithuanian } });
        await flushPromises();
        const translated = lithuanian['components.files.wrongType'].replace('{name}', 'wrong.txt');
        expect(input.element.validationMessage).toBe(translated);
        expect(wrapper.get('.form-summary').text()).toContain(translated);
        expect(wrapper.findAll('.form-error')).toHaveLength(1);
        checkLinks(wrapper, input);
        const file = new File(['x'], name, { type });
        await choose(file);
        expect(value.value).toEqual([file]);
        expect(field.attributes()).toHaveProperty('data-filled');
        expect(field.attributes()).toHaveProperty('data-dirty');
        expect(input.element.validationMessage).toBe('');
        expect(wrapper.find('.form-error').exists()).toBe(false);
        checkLinks(wrapper, input);
        await wrapper.get('form').trigger('submit');
        expect(onSubmit).toHaveBeenCalledOnce();
        await wrapper.get('[data-input-action="clear"]').trigger('click');
        await flushPromises();
        expect(document.activeElement).toBe(input.element);
        expect(field.attributes()).not.toHaveProperty('data-filled');
        expect(field.attributes()).not.toHaveProperty('data-dirty');
        expect(field.attributes()).toHaveProperty('data-focused');
        input.element.blur();
        await nextTick();
        expect(field.attributes()).toHaveProperty('data-touched');
    });

    it('passes the native id to a custom image picker trigger', async () => {
        const { wrapper } = await mountField(FormImageUpload, null, { picker: true }, {}, {
            trigger: ({ id }) => h('label', { for: id, 'data-picker': '' }, 'Choose image'),
        });
        const input = wrapper.get('input[type=file]');
        expect(wrapper.get('[data-picker]').element.control).toBe(input.element);
        checkLinks(wrapper, input);
    });

    it('preserves both field and duplicate-tag feedback while submitting only accepted tags', async () => {
        const { wrapper, value, attributes, onSubmit } = await mountField(FormTagInput, ['Vue'], {}, { error: 'Check the list' });
        const input = wrapper.get('[data-tag-input]');
        const field = wrapper.get('.form-field');
        expect(field.attributes()).toHaveProperty('data-filled');
        await input.setValue('vue');
        await input.trigger('keydown', { key: 'Enter' });
        await flushPromises();
        expect(wrapper.findAll('.form-error')).toHaveLength(2);
        expect(field.attributes()).not.toHaveProperty('data-dirty');
        checkLinks(wrapper, input);
        attributes.error = '';
        await nextTick();
        await wrapper.get('form').trigger('submit');
        await flushPromises();
        expect(onSubmit).not.toHaveBeenCalled();
        expect(wrapper.findAll('.form-error')).toHaveLength(1);
        expect(document.activeElement).toBe(input.element);
        checkLinks(wrapper, input);
        await input.setValue('PHP');
        await input.trigger('keydown', { key: 'Enter' });
        await flushPromises();
        expect(document.activeElement).toBe(input.element);
        expect(field.attributes()).toHaveProperty('data-focused');
        expect(field.attributes()).toHaveProperty('data-dirty');
        expect(value.value).toEqual(['Vue', 'PHP']);
        expect(new FormData(wrapper.get('form').element).getAll('profile')).toEqual(value.value);
        expect(wrapper.find('.form-error').exists()).toBe(false);
        checkLinks(wrapper, input);
        await wrapper.get('form').trigger('submit');
        expect(onSubmit).toHaveBeenCalledOnce();
        await input.trigger('keydown', { key: 'Backspace' });
        input.element.blur();
        await flushPromises();
        expect(field.attributes()).not.toHaveProperty('data-dirty');
        expect(field.attributes()).toHaveProperty('data-touched');
    });

    it('focuses the editor from its label and revalidates edits that do not emit native input', async () => {
        const { wrapper, onSubmit, value, attributes } = await mountField(FormRichTextEditor, '', { placeholder: 'Write here' }, { required: true });
        const input = wrapper.get('[role=textbox]');
        const field = wrapper.get('.form-field');
        expect(field.attributes()).not.toHaveProperty('data-filled');
        await wrapper.get('.form-label').trigger('click');
        expect(document.activeElement).toBe(input.element);
        expect(field.attributes()).toHaveProperty('data-focused');
        expect(input.attributes('aria-describedby').split(' ')).toContain(wrapper.get('.form-hint').element.id);
        await wrapper.get('form').trigger('submit');
        await flushPromises();
        expect(onSubmit).not.toHaveBeenCalled();
        expect(document.activeElement).toBe(input.element);
        expect(wrapper.find('.form-error').exists()).toBe(true);
        checkLinks(wrapper, input);
        wrapper.getComponent(FormRichTextEditor).vm.editor.commands.setContent('<p>Engineer</p>');
        await flushPromises();
        expect(value.value).toBe('<p>Engineer</p>');
        expect(field.attributes()).toHaveProperty('data-filled');
        expect(field.attributes()).toHaveProperty('data-dirty');
        expect(new FormData(wrapper.get('form').element).getAll('profile')).toEqual([value.value]);
        expect(wrapper.find('.form-error').exists()).toBe(false);
        checkLinks(wrapper, input);
        await wrapper.get('form').trigger('submit');
        expect(onSubmit).toHaveBeenCalledOnce();
        attributes.error = 'Edit the draft';
        await nextTick();
        expect(wrapper.get('.form-error').text()).toContain(attributes.error);
        wrapper.getComponent(FormRichTextEditor).vm.editor.commands.setContent('<p>Engineer 2</p>');
        await flushPromises();
        expect(wrapper.find('.form-error').exists()).toBe(false);
        checkLinks(wrapper, input);
        input.element.blur();
        await nextTick();
        expect(field.attributes()).toHaveProperty('data-touched');
    });

    it('removes native editor feedback and references when it stops being required', async () => {
        const { wrapper, attributes } = await mountField(FormRichTextEditor, '', {}, { required: true });
        const input = wrapper.get('[role=textbox]');
        await wrapper.get('input[required]').trigger('invalid');
        checkLinks(wrapper, input);
        attributes.disabled = true;
        await nextTick();
        expect(input.attributes('contenteditable')).toBe('false');
        expect(wrapper.find('.form-error').exists()).toBe(false);
        checkLinks(wrapper, input);
        input.element.blur();
        await wrapper.get('.form-label').trigger('click');
        expect(document.activeElement).not.toBe(input.element);
        attributes.disabled = false;
        attributes.required = false;
        await nextTick();
        expect(wrapper.find('.form-error').exists()).toBe(false);
        checkLinks(wrapper, input);
    });

    it('captures an existing rich document as the baseline and considers a cleared JSON document empty', async () => {
        const documentValue = { type: 'doc', content: [{ type: 'paragraph', content: [{ type: 'text', text: 'Work' }] }] };
        const { wrapper } = await mountField(FormRichTextEditor, documentValue, { format: 'json' });
        const field = wrapper.get('.form-field');
        const editor = wrapper.getComponent(FormRichTextEditor).vm.editor;
        expect(field.attributes()).toHaveProperty('data-filled');
        expect(field.attributes()).not.toHaveProperty('data-dirty');
        editor.commands.clearContent();
        await flushPromises();
        expect(field.attributes()).not.toHaveProperty('data-filled');
        expect(field.attributes()).toHaveProperty('data-dirty');
        editor.commands.setContent(documentValue);
        await flushPromises();
        expect(field.attributes()).not.toHaveProperty('data-dirty');
    });

    it('validates a nested link after submission without moving editor feedback to the URL field', async () => {
        const { wrapper, value, attributes } = await mountField(FormRichTextEditor, '<p>Draft</p>');
        await wrapper.get('form').trigger('submit');
        attributes.error = 'Edit the draft';
        const trigger = wrapper.get('.form-actions button[aria-expanded]');
        await trigger.trigger('click');
        await flushPromises();
        const editor = wrapper.get('[role=textbox]');
        const url = wrapper.get('input[type=url]');
        expect(document.activeElement).toBe(url.element);
        expect(url.element.labels[0].textContent).toContain('Link address');
        await url.setValue('mailto:example@example.org');
        await url.trigger('keydown', { key: 'Enter' });
        await flushPromises();
        expect(document.getElementById(editor.attributes('aria-errormessage')).textContent).toContain(attributes.error);
        expect(document.getElementById(url.attributes('aria-errormessage')).textContent).toContain('HTTP or HTTPS');
        expect(value.value).toBe('<p>Draft</p>');
        await url.setValue('https://example.org/');
        await flushPromises();
        expect(url.attributes('aria-errormessage')).toBeUndefined();
        await url.trigger('keydown', { key: 'Escape' });
        await flushPromises();
        expect(document.activeElement).toBe(trigger.element);
        checkLinks(wrapper, editor);
    });

    it('keeps multiline list feedback attached to the textarea and updates trimmed entries', async () => {
        const { wrapper, value, attributes } = await mountField(FormTextList, [], {}, { error: 'Check entries' });
        const input = wrapper.get('textarea');
        checkLinks(wrapper, input);
        attributes.error = '';
        await input.setValue(' A \n\n B ');
        expect(value.value).toEqual(['A', 'B']);
        checkLinks(wrapper, input);
    });

    it('keeps distinct names and date labels while sharing instructions and errors', async () => {
        const { wrapper, value, attributes } = await mountField(FormDateRangePicker, { start: '', end: '' },
            { startLabel: 'From', endLabel: 'Until' }, { error: 'Check dates' });
        const [start, end] = wrapper.findAll('input[type=date]');
        checkLinks(wrapper, start);
        expect(start.attributes('aria-describedby')).toBe(end.attributes('aria-describedby'));
        expect(start.attributes('aria-errormessage')).toBe(end.attributes('aria-errormessage'));
        expect(start.element.name).toBe('profile[start]');
        expect(end.element.name).toBe('profile[end]');
        expect([...start.element.labels].some((label) => label.textContent.includes('From'))).toBe(true);
        expect([...end.element.labels].some((label) => label.textContent.includes('Until'))).toBe(true);
        attributes.error = '';
        await start.setValue('2026-03-01');
        expect(end.element.min).toBe('2026-03-01');
        await end.setValue('2026-04-02');
        expect(value.value).toEqual({ start: '2026-03-01', end: '2026-04-02' });
        checkLinks(wrapper, start);
        expect(end.attributes('aria-errormessage')).toBeUndefined();
    });
});
