import { flushPromises, mount } from '@vue/test-utils';
import { createPinia } from 'pinia';
import { CheckboxRoot, ComboboxRoot, ConfigProvider, Label, RadioGroupRoot, StepperRoot, SwitchRoot, TagsInputRoot } from 'reka-ui';
import { defineComponent, h, nextTick, ref } from 'vue';
import { describe, expect, it, vi } from 'vitest';
import { FormCheckbox, FormCombobox, FormField, FormRadioGroup, FormStepper, FormSwitch, FormTagInput } from '@/components/forms';

function form(component, initial, attributes = {}, field = {}) {
    const model = ref(initial);
    const props = ref(attributes);
    const update = vi.fn((value) => { model.value = value; });
    const change = vi.fn();
    const wrapper = mount(defineComponent({
        setup: () => () => h(ConfigProvider, { locale: 'lt', dir: 'ltr' }, () => h('form', { onChange: change },
            h(FormField, { name: 'choice', label: 'Pasirinkimas', ...field }, () =>
                h(component, { ...props.value, modelValue: model.value, 'onUpdate:modelValue': update })))),
    }), { attachTo: document.body, global: { plugins: [createPinia()] } });
    const entries = () => [...new FormData(wrapper.get('form').element)];
    return { wrapper, model, props, update, change, entries };
}

describe('shared Reka form controls', () => {
    it('keeps one named native checkbox and maps its mixed state to typed array values', async () => {
        const { wrapper, model, props, entries, change, update } = form(FormCheckbox, [], {
            value: 0, indeterminate: true,
        }, { required: true, description: 'Pažymėkite' });
        const input = wrapper.get('input[type=checkbox]');
        expect(wrapper.findComponent(CheckboxRoot).exists()).toBe(true);
        expect(wrapper.getComponent(Label).attributes('for')).toBe(input.element.id);
        expect(input.attributes('aria-describedby')).toBe(wrapper.get('.form-description').element.id);
        expect(input.attributes('aria-checked')).toBe('mixed');
        expect(input.element.indeterminate).toBe(true);
        expect(input.element.checkValidity()).toBe(false);
        expect(entries()).toEqual([]);
        wrapper.get('label[for]').element.click();
        props.value.indeterminate = false;
        await nextTick();
        expect(update).toHaveBeenCalledOnce();
        expect(change).toHaveBeenCalledOnce();
        expect(model.value).toEqual([0]);
        expect(input.attributes('data-state')).toBe('checked');
        expect(input.element.checkValidity()).toBe(true);
        expect(entries()).toEqual([['choice', '0']]);
        props.value.readonly = true;
        await nextTick();
        input.element.click();
        expect(input.element.checked).toBe(true);
        expect(entries()).toEqual([['choice', '0']]);
        props.value.loading = true;
        await nextTick();
        expect(entries()).toEqual([]);
    });

    it('changes a switch once per Enter or native click, including native form events', async () => {
        const { wrapper, entries, update, change, props } = form(FormSwitch, false);
        const input = wrapper.get('input[role=switch]');
        expect(wrapper.findComponent(SwitchRoot).exists()).toBe(true);
        await input.trigger('keydown', { key: 'Enter' });
        expect(input.attributes('aria-checked')).toBe('true');
        expect(entries()).toEqual([['choice', 'on']]);
        input.element.click();
        await nextTick();
        expect(entries()).toEqual([]);
        expect(update.mock.calls).toEqual([[true], [false]]);
        expect(change).toHaveBeenCalledTimes(2);
        props.value.readonly = true;
        await nextTick();
        await input.trigger('keydown', { key: 'Enter' });
        expect(entries()).toEqual([]);
    });

    it('moves a radio group across disabled options and submits only the selected typed value', async () => {
        const { wrapper, update, entries, props, change } = form(FormRadioGroup, 0, {
            options: [{ value: 0, label: 'A' }, { value: 1, label: 'B', disabled: true }, { value: false, label: 'C' }],
        }, { required: true });
        expect(wrapper.findComponent(RadioGroupRoot).exists()).toBe(true);
        const group = wrapper.get('fieldset[role=radiogroup]');
        expect(group.attributes('aria-labelledby')).toBe(wrapper.get('label[for]').element.id);
        const radios = group.findAll('input[type=radio]');
        expect(entries()).toEqual([['choice', '0']]);
        await nextTick();
        radios[0].element.focus();
        await radios[0].trigger('keydown', { key: 'ArrowDown' });
        expect(document.activeElement).toBe(radios[2].element);
        await vi.waitFor(() => expect(radios[2].element.checked).toBe(true));
        expect(document.activeElement).toBe(radios[2].element);
        expect(change).toHaveBeenCalledOnce();
        expect(update.mock.calls).toEqual([[false]]);
        expect(entries()).toEqual([['choice', 'false']]);
        props.value.readonly = true;
        await nextTick();
        expect(entries()).toEqual([['choice', 'false']]);
        props.value.disabled = true;
        await nextTick();
        expect(entries()).toEqual([]);
    });

    it('keeps a pending arrow across a remote load, skips disabled rows and commits exactly once', async () => {
        const select = vi.fn();
        const { wrapper, props, update, entries } = form(FormCombobox, null, {
            options: [], filter: false, optionsLoading: true, onSelect: select,
        }, { required: true });
        const input = wrapper.get('input[role=combobox]');
        expect(wrapper.findComponent(ComboboxRoot).exists()).toBe(true);
        expect(input.attributes('name')).toBeUndefined();
        expect(input.attributes('data-validation-field')).toBe('choice');
        expect(input.element.checkValidity()).toBe(false);
        input.element.focus();
        await input.trigger('keydown', { key: 'ArrowDown' });
        props.value.optionsLoading = false;
        props.value.options = [{ value: '', label: 'A' }, { value: true, label: 'B', disabled: true }, { value: false, label: 'C' }];
        await flushPromises();
        const choices = wrapper.findAll('li[role=option]');
        expect(input.attributes('aria-controls')).toBe(wrapper.get('ul[role=listbox]').element.id);
        expect(input.attributes('aria-activedescendant')).toBe(choices[0].element.id);
        await input.trigger('keydown', { key: 'ArrowDown' });
        expect(input.attributes('aria-activedescendant')).toBe(choices[2].element.id);
        await input.trigger('keydown', { key: 'Enter' });
        expect(input.element.value).toBe('C');
        expect(input.attributes('aria-expanded')).toBe('false');
        expect(input.element.checkValidity()).toBe(true);
        expect(document.activeElement).toBe(input.element);
        expect(update.mock.calls).toEqual([[false]]);
        expect(select).toHaveBeenCalledOnce();
        expect(entries()).toEqual([['choice', 'false']]);
    });

    it('defers IME search and leaves Enter available for unmatched custom text', async () => {
        const search = vi.fn();
        const { wrapper, update, entries } = form(FormCombobox, null, {
            options: ['A'], allowCustomValue: true, onSearch: search,
        });
        const input = wrapper.get('input[role=combobox]');
        input.element.focus();
        await input.trigger('compositionstart');
        input.element.value = '東京';
        await input.trigger('input', { isComposing: true });
        await input.trigger('keydown', { key: 'Enter', isComposing: true });
        expect(search).not.toHaveBeenCalled();
        expect(update).not.toHaveBeenCalled();
        await input.trigger('compositionend');
        await flushPromises();
        expect(search.mock.calls).toEqual([['東京']]);
        const enter = new KeyboardEvent('keydown', { key: 'Enter', cancelable: true, bubbles: true });
        input.element.dispatchEvent(enter);
        await nextTick();
        expect(enter.defaultPrevented).toBe(false);
        expect(input.element.value).toBe('東京');
        expect(entries()).toEqual([]);
    });

    it('updates translated rows in place and consumes Escape without cancelling a surrounding dialog', async () => {
        const { wrapper, props, entries } = form(FormCombobox, 1, {
            options: [{ value: 1, label: 'Darbas' }, { value: 2, label: 'Paieška' }],
        });
        const input = wrapper.get('input[role=combobox]');
        input.element.focus();
        await flushPromises();
        props.value.options = [{ value: 1, label: 'Job' }, { value: 2, label: 'Search' }];
        await flushPromises();
        expect(wrapper.findAll('li[role=option]').map((item) => item.text())).toEqual(['Job', 'Search']);
        await input.setValue('Search');
        const escape = new KeyboardEvent('keydown', { key: 'Escape', cancelable: true, bubbles: true });
        input.element.dispatchEvent(escape);
        await nextTick();
        expect(escape.defaultPrevented).toBe(true);
        expect(input.element.value).toBe('Job');
        expect(input.attributes('aria-expanded')).toBe('false');
        expect(entries()).toEqual([['choice', '1']]);
    });

    it('keeps the active step until the guard accepts a keyboard transition', async () => {
        const guard = vi.fn().mockResolvedValueOnce(false).mockResolvedValueOnce(true);
        const { wrapper, update } = form(FormStepper, 'A', {
            beforeChange: guard, steps: ['A', { value: 'B', label: 'B', disabled: true }, 'C'],
        });
        expect(wrapper.findComponent(StepperRoot).exists()).toBe(true);
        const steps = wrapper.findAll('nav button');
        steps[0].element.focus();
        await steps[0].trigger('keydown', { key: 'ArrowRight' });
        expect(document.activeElement).toBe(steps[2].element);
        await steps[2].trigger('keydown', { key: 'Enter' });
        await flushPromises();
        expect(update).not.toHaveBeenCalled();
        expect(steps[0].attributes('aria-current')).toBe('step');
        await steps[2].trigger('keydown', { key: 'Enter' });
        await flushPromises();
        expect(update.mock.calls).toEqual([['C']]);
        expect(steps[2].attributes('aria-current')).toBe('step');
        expect(wrapper.findAll('nav [aria-current]')).toHaveLength(1);
    });

    it('removes the highlighted tag by keyboard while keeping the collapsed values and validation', async () => {
        const { wrapper, props, model, entries } = form(FormTagInput, ['A', 'B', 'C', 'D'], { maxLength: 3 });
        const input = wrapper.get('input[data-tag-input]');
        expect(wrapper.findComponent(TagsInputRoot).exists()).toBe(true);
        await nextTick();
        input.element.focus();
        await input.trigger('keydown', { key: 'ArrowLeft' });
        await input.trigger('keydown', { key: 'ArrowLeft' });
        expect(wrapper.get('.form-chip[data-state=active] > span').text()).toBe('B');
        await input.trigger('keydown', { key: 'Delete' });
        await flushPromises();
        expect(model.value).toEqual(['A', 'C', 'D']);
        expect(document.activeElement).toBe(input.element);
        await input.setValue('longer');
        await input.trigger('keydown', { key: 'Enter' });
        await flushPromises();
        expect(input.element.value).toBe('longer');
        expect(wrapper.get('[role=alert]').text()).toContain('3');
        expect(entries()).toEqual([['choice', 'A'], ['choice', 'C'], ['choice', 'D']]);
        props.value.readonly = true;
        await nextTick();
        await input.trigger('keydown', { key: 'Delete' });
        expect(entries()).toEqual([['choice', 'A'], ['choice', 'C'], ['choice', 'D']]);
        expect(wrapper.find('[data-input-action=remove]').exists()).toBe(false);
    });
});
