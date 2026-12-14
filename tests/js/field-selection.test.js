import { FieldRoot } from 'reka-ui';
import { h, nextTick, provide, reactive, ref } from 'vue';
import { describe, expect, it, vi } from 'vitest';
import {
    FormAutocomplete, FormCheckbox, FormCheckboxGroup, FormCombobox, FormField,
    FormMultiSelect, FormRadioGroup, FormSelect, FormSwitch,
} from '@/components/forms';
import { formFieldKey } from '@/components/forms/formContext';
import { flushPromises, mountPage } from './helpers';

const choices = [{ value: 0, label: 'Office' }, { value: 2, label: 'Remote' }];

async function selection(component, initial, props = {}, children) {
    const state = reactive({
        id: 'modes', name: 'work', label: 'Work modes', required: true,
        description: 'Select a work mode', error: 'Unavailable',
    });
    const value = ref(initial);
    const { wrapper } = await mountPage({
        render: () => h('form', [
            h(FormField, { ...state }, () => h(component, {
                ...props, modelValue: value.value, 'onUpdate:modelValue': next => { value.value = next; },
            }, children)),
        ]),
    }, { attachTo: document.body });
    const field = wrapper.get('#modes');
    expect(wrapper.get('#modes-label').element.control).toBe(field.element);
    const data = () => [...new FormData(wrapper.element)];
    return { wrapper, field, state, data };
}

function expectFeedback(control, error = true) {
    expect(control.attributes('aria-invalid')).toBe(error ? 'true' : undefined);
    expect(control.attributes('aria-errormessage')).toBe(error ? 'modes-error' : undefined);
    expect(control.attributes('aria-describedby')).toBe(error ? 'modes-description modes-error' : 'modes-description');
    for (const id of control.attributes('aria-describedby').split(' ')) {
        expect(document.querySelectorAll(`[id="${id}"]`)).toHaveLength(1);
        expect(document.getElementById(id).textContent.trim()).not.toBe('');
    }
}

describe('selection controls in a Reka field', () => {
    it.each([
        ['checkbox', FormCheckbox, true, {}, ['on']],
        ['switch', FormSwitch, true, {}, ['on']],
        ['autocomplete', FormAutocomplete, 'Office', { suggestions: ['Office'] }, ['Office']],
        ['select', FormSelect, 0, { options: choices }, ['0']],
        ['combobox', FormCombobox, 0, { options: choices }, ['0']],
        ['multi-select', FormMultiSelect, [0, 2], { options: choices }, ['0', '2']],
        ['searchable multi-select', FormMultiSelect, [0, 2], { options: choices, searchable: true }, ['0', '2']],
    ])('links the %s to live feedback without duplicating form data', async (_, component, initial, props, expected) => {
        const { wrapper, field, state, data } = await selection(component, initial, props);
        const root = wrapper.getComponent(FieldRoot);
        expect(root.attributes('data-filled')).toBe('');
        field.element.focus();
        await nextTick();
        expect(root.attributes('data-focused')).toBe('');
        field.element.blur();
        await nextTick();
        expect(root.attributes('data-focused')).toBeUndefined();
        expect(root.attributes('data-touched')).toBe('');
        expectFeedback(field);
        expect(data()).toEqual(expected.map(value => ['work', value]));
        state.error = '';
        state.label = 'Darbo būdas';
        await nextTick();
        expectFeedback(field, false);
        expect(wrapper.find('#modes-error').exists()).toBe(false);
        expect(field.element.labels[0].textContent).toContain(state.label);
        state.disabled = true;
        await nextTick();
        expect(field.element.disabled).toBe(true);
        expect(data()).toEqual([]);
    });

    it('keeps the local search separate and restores focus to the submitted select', async () => {
        const { wrapper, field, data } = await selection(FormSelect, 0, { options: choices, searchable: true });
        await field.trigger('keydown', { key: 'Enter' });
        await flushPromises();
        const query = wrapper.get('input[role=combobox]');
        expect(document.activeElement).toBe(query.element);
        expect(query.element.id).not.toBe(field.element.id);
        expect(query.attributes('aria-label')).toBeTruthy();
        expect(query.attributes('aria-errormessage')).toBeUndefined();
        expect(query.element.required).toBe(false);
        const compose = vi.fn();
        wrapper.element.addEventListener('compositionstart', compose);
        await query.trigger('compositionstart');
        await query.trigger('compositionend');
        expect(compose).not.toHaveBeenCalled();
        await query.setValue('rem');
        expect(wrapper.getComponent(FieldRoot).attributes('data-dirty')).toBeUndefined();
        expect(data()).toEqual([['work', '0']]);
        await query.trigger('keydown', { key: 'Enter' });
        await nextTick();
        expect(wrapper.getComponent(FieldRoot).attributes('data-dirty')).toBe('');
        expect(document.activeElement).toBe(field.element);
        expect(data()).toEqual([['work', '2']]);
        expectFeedback(field);
    });

    it('does not announce a missing selection while opening a required searchable select', async () => {
        const { wrapper, field, state } = await selection(FormSelect, '', {
            options: choices, searchable: true, placeholder: 'Choose a mode',
        });
        state.error = '';
        field.element.focus();
        await flushPromises();
        expectFeedback(field, false);
        await field.trigger('keydown', { key: 'Enter' });
        await flushPromises();
        const query = wrapper.get('input[role=combobox]');
        expect(document.activeElement).toBe(query.element);
        expectFeedback(field, false);
        const root = wrapper.getComponent(FieldRoot);
        expect(root.attributes('data-focused')).toBe('');
        expect(root.attributes('data-touched')).toBeUndefined();
        await query.trigger('keydown', { key: 'Escape' });
        await flushPromises();
        expect(document.activeElement).toBe(field.element);
        expectFeedback(field, false);
        await field.trigger('keydown', { key: 'Enter' });
        await flushPromises();
        wrapper.get('input[role=combobox]').element.blur();
        await flushPromises();
        expect(root.attributes('data-focused')).toBeUndefined();
        expect(root.attributes('data-touched')).toBe('');
        expectFeedback(field);
    });

    it('does not replace the submitted field when an auxiliary checkbox is opened', async () => {
        const auxiliary = {
            setup() {
                provide(formFieldKey, null);
                return () => h(FormCheckbox, { label: 'Crop image' });
            },
        };
        const opened = ref(false);
        const { wrapper } = await mountPage({
            render: () => h('form', [
                h(FormField, { name: 'work', label: 'Work modes', required: true }, () => [
                    h(FormSelect, { options: choices, modelValue: 0 }),
                    opened.value && h(auxiliary),
                ]),
            ]),
        }, { attachTo: document.body });
        const root = wrapper.get('.form-field');
        expect(root.attributes('data-filled')).toBe('');
        opened.value = true;
        await flushPromises();
        expect(root.attributes('data-filled')).toBe('');
        const helper = wrapper.get('input[type=checkbox]');
        helper.element.focus();
        helper.element.click();
        await flushPromises();
        expect(root.attributes('data-focused')).toBeUndefined();
        expect(root.attributes('data-dirty')).toBeUndefined();
        expect([...new FormData(wrapper.element)]).toEqual([['work', '0']]);
    });

    it('requires a single choice without announcing every checkbox as required', async () => {
        const { wrapper, field, state, data } = await selection(FormCheckboxGroup, [], { values: [0, 2] },
            () => choices.map(option => h(FormCheckbox, option)));
        const group = wrapper.get('[role=group]');
        expect(group.attributes('aria-labelledby')).toBe('modes-label');
        expectFeedback(group);
        const first = wrapper.get('input[value="0"]');
        expectFeedback(first);
        expect(first.attributes('aria-required')).not.toBe('true');
        expect(wrapper.element.checkValidity()).toBe(false);
        field.element.focus();
        await field.trigger('keydown', { key: 'ArrowDown' });
        expect(document.activeElement).toBe(first.element);
        first.element.click();
        state.error = '';
        await flushPromises();
        expect(data()).toEqual([['work', '0']]);
        expect(wrapper.getComponent(FieldRoot).attributes('data-filled')).toBe('');
        expect(wrapper.getComponent(FieldRoot).attributes('data-dirty')).toBe('');
        expect(wrapper.element.checkValidity()).toBe(true);
        expectFeedback(group, false);
        expectFeedback(first, false);
        expect(field.attributes('aria-required')).not.toBe('true');
    });

    it('associates the group label with an enabled radio and retains feedback when focus moves', async () => {
        const options = [{ value: 1, label: 'Archived', disabled: true }, ...choices];
        const { wrapper, field, data, state } = await selection(FormRadioGroup, 0, { options });
        const group = wrapper.get('[role=radiogroup]');
        expect(group.attributes('aria-labelledby')).toBe('modes-label');
        expectFeedback(group);
        expect(field.element.disabled).toBe(false);
        field.element.focus();
        await field.trigger('keydown', { key: 'ArrowDown' });
        const next = wrapper.get('input[value="2"]');
        expect(document.activeElement).toBe(next.element);
        await vi.waitFor(() => expect(data()).toEqual([['work', '2']]));
        expect(wrapper.getComponent(FieldRoot).attributes('data-dirty')).toBe('');
        expectFeedback(next);
        state.error = '';
        await nextTick();
        expectFeedback(next, false);
    });

    it('does not count the text of a multi-select search as a selection', async () => {
        const { wrapper, field, data } = await selection(FormMultiSelect, [], { searchable: true, options: choices });
        const root = wrapper.getComponent(FieldRoot);
        field.element.focus();
        await field.setValue('off');
        expect(root.attributes('data-filled')).toBeUndefined();
        expect(data()).toEqual([]);
        await field.trigger('keydown', { key: 'Enter' });
        await flushPromises();
        expect(root.attributes('data-filled')).toBe('');
        expect(data()).toEqual([['work', '0']]);
        await wrapper.get('button[aria-label="Remove Office"]').trigger('click');
        await flushPromises();
        expect(root.attributes('data-filled')).toBeUndefined();
        expect(root.attributes('data-dirty')).toBeUndefined();
        expect(document.activeElement).toBe(field.element);
        expect(data()).toEqual([]);
    });

    it('uses the supplied accessible name on a standalone combobox and its listbox', async () => {
        const { wrapper } = await mountPage({
            render: () => h('form', [
                h('label', { id: 'modes-label', for: 'modes' }, 'Work modes'),
                h(FormCombobox, { id: 'modes', name: 'work', 'aria-labelledby': 'modes-label', options: choices }),
            ]),
        }, { attachTo: document.body });
        const input = wrapper.get('input[role=combobox]');
        input.element.focus();
        await flushPromises();
        expect(input.attributes('aria-labelledby')).toBe('modes-label');
        expect(wrapper.get('[role=listbox]').attributes('aria-labelledby')).toBe('modes-label');
        await input.trigger('keydown', { key: 'ArrowDown' });
        await input.trigger('keydown', { key: 'Enter' });
        expect([...new FormData(wrapper.element)]).toEqual([['work', '0']]);
    });
});
