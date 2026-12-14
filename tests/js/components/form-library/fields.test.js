import { flushPromises, mount } from '@vue/test-utils';
import { createPinia } from 'pinia';
import { defineComponent, h, nextTick, ref } from 'vue';
import { describe, expect, it, vi } from 'vitest';
import * as forms from '@/components/forms';
import UiCountryFlag from '@/components/data-display/UiCountryFlag.vue';

const expected = ['LocationSelector', 'InputGroup', 'InputActionButton', ...[
    'Field', 'Group', 'Label', 'Description', 'Error', 'ErrorSummary', 'Input', 'Textarea', 'Select',
    'Autocomplete', 'Combobox', 'Editable', 'MultiSelect', 'Checkbox', 'CheckboxGroup', 'RadioGroup', 'Switch', 'DatePicker', 'DateRangePicker',
    'TimePicker', 'PhoneInput', 'EmailInput', 'PasswordInput', 'NumberInput', 'CurrencyInput',
    'SalaryRange', 'FileUpload', 'ImageUpload', 'RichTextEditor', 'TagInput', 'SkillsSelect',
    'LanguageSelect', 'LocationSelect', 'SearchInput', 'Stepper',
].map((suffix) => `Form${suffix}`)];

async function modelView(Component, initial, props = {}, slots = {}) {
    const value = ref(initial);
    const wrapper = mount(defineComponent({
        setup: () => () => h(Component, { ...props, modelValue: value.value, 'onUpdate:modelValue': (change) => { value.value = change; } }, slots),
    }), { global: { plugins: [createPinia()] } });

    await vi.dynamicImportSettled();
    return { wrapper, value };
}

describe('shared form controls', () => {
    it('exports the complete requested form library', () => {
        expect(Object.keys(forms).sort()).toEqual(expected.sort());
        expect(forms.LocationSelector).toBe(forms.FormLocationSelect);
    });

    it('wires a native input to its label, description, required flag and error', async () => {
        const value = ref('');
        const error = ref('');
        const wrapper = mount(defineComponent({
            setup: () => () => h(forms.FormField, {
                label: 'Work email', description: 'We will use this for interviews.', error: error.value, name: 'email', required: true,
            }, () => h(forms.FormEmailInput, {
                modelValue: value.value, 'onUpdate:modelValue': (updated) => { value.value = updated; },
                'aria-describedby': 'additional-note',
            })),
        }), { global: { plugins: [createPinia()] } });
        const field = wrapper.get('input');
        const id = field.attributes('id');
        expect(wrapper.get('label').attributes('for')).toBe(id);
        expect(field.attributes('name')).toBe('email');
        expect(field.attributes('type')).toBe('email');
        expect(field.attributes()).toHaveProperty('required');
        expect(field.attributes('aria-describedby').split(' ')).toEqual(expect.arrayContaining([`${id}-description`, 'additional-note']));
        await field.setValue('alice@work.test');
        await vi.dynamicImportSettled();
        expect(value.value).toBe('alice@work.test');
        expect(wrapper.get('.form-clear-button').attributes('aria-label')).toBe('Clear field');
        error.value = 'Use a different email.';
        await nextTick();
        expect(field.attributes('aria-invalid')).toBe('true');
        expect(field.attributes('aria-errormessage')).toBe(`${id}-error`);
        expect(wrapper.get('[role=alert]').text()).toBe('Use a different email.');
    });

    it('uses one inline icon for a labeled field and preserves standalone control icons', async () => {
        const name = ref('hr_email');
        const wrapper = mount(defineComponent({
            setup: () => () => h(forms.FormField, { name: name.value, label: 'Contact' }, () => h(forms.FormInput)),
        }));
        await nextTick();
        expect(wrapper.get('label').text()).toBe('Contact');
        expect(wrapper.get('.form-affix .lucide-mail').attributes('aria-hidden')).toBe('true');
        expect(wrapper.findAll('.ui-icon')).toHaveLength(1);
        name.value = 'phone';
        await nextTick();
        expect(wrapper.get('.form-affix .lucide-phone').attributes('aria-hidden')).toBe('true');
        const select = mount(forms.FormSelect, { props: { icon: 'location', options: ['A'], modelValue: '' } });
        expect(select.get('.form-affix .lucide-map-pin').attributes('aria-hidden')).toBe('true');
    });

    it('keeps select values typed and readonly values in native form submissions', async () => {
        const options = [{ value: 7, label: 'Editor' }, { value: 8, label: 'Manager' }];
        const { wrapper, value } = await modelView(forms.FormSelect, 7, { name: 'role', options });

        await wrapper.get('select').setValue('8');
        expect(value.value).toBe(8);

        const readonly = mount(defineComponent({
            setup: () => () => h('form', [h(forms.FormSelect, { name: 'role', options, readonly: true, modelValue: 7 })]),
        }));
        expect(new FormData(readonly.get('form').element).get('role')).toBe('7');
    });

    it('uses locale regions for flags and keeps text for locales without a country', async () => {
        const options = [
            { value: 1, code: 'en', label: 'English' },
            { value: 2, code: 'en-US', label: 'US English' },
            { value: 3, code: 'es-419', label: 'Latin American Spanish' },
        ];
        const { wrapper, value } = await modelView(forms.FormSelect, 1, { flagKind: 'language', options });
        expect(wrapper.get('img.form-select-flag').attributes('src')).toMatch(/\/gb\.svg$/u);
        await wrapper.get('select').trigger('click');
        expect(wrapper.findAll('.form-select-search [role="option"]')[1].get('img').attributes('src')).toMatch(/\/us\.svg$/u);
        await wrapper.get('.form-select-search input').trigger('keydown', { key: 'Escape' });
        expect(wrapper.find('option img').exists()).toBe(false);
        await wrapper.get('select').setValue('3');
        expect(value.value).toBe(3);
        expect(wrapper.find('img.form-select-flag').exists()).toBe(false);
        expect(wrapper.get('option:checked').text()).toBe('Latin American Spanish');
    });

    it('uses native number and date controls and respects range constraints', async () => {
        const salary = await modelView(forms.FormSalaryRange, { min: 1000, max: 2000 }, { name: 'salary', currency: 'EUR' });
        const amounts = salary.wrapper.findAll('input[type=number]');
        expect(amounts[0].attributes('max')).toBe('2000');
        await amounts[0].setValue('1400.5');
        expect(salary.value.value).toEqual({ min: 1400.5, max: 2000 });
        const dates = await modelView(forms.FormDateRangePicker, { start: '2027-01-03', end: '' }, { name: 'period' });
        const fields = dates.wrapper.findAll('input[type=date]');
        expect(fields[1].attributes('min')).toBe('2027-01-03');
        await fields[1].setValue('2027-02-03');
        expect(dates.value.value.end).toBe('2027-02-03');
    });

    it('allows keyboard selection and Escape in a searchable combobox', async () => {
        const { wrapper, value } = await modelView(forms.FormCombobox, null, {
            name: 'city', required: true, options: [{ value: 1, label: 'Vilnius' }, { value: 2, label: 'Vienna' }],
        });
        const search = wrapper.get('[role=combobox]');
        await search.setValue('Vi');
        await search.trigger('keydown', { key: 'ArrowDown' });
        expect(search.attributes('aria-activedescendant')).toBe(wrapper.findAll('[role=option]')[1].attributes('id'));
        await search.trigger('keydown', { key: 'Enter' });
        expect(value.value).toBe(2);
        expect(wrapper.get('input[type=hidden]').element.value).toBe('2');
        await search.setValue('unknown');
        await search.trigger('keydown', { key: 'Escape' });
        expect(search.element.value).toBe('Vienna');
        expect(search.attributes('aria-expanded')).toBe('false');
    });

    it('clears only the populated control with an accessible cross', async () => {
        const { wrapper, value } = await modelView(forms.FormInput, 'Vilnius', { type: 'search', name: 'q' });
        const field = wrapper.get('input');
        const button = wrapper.get('button[aria-label="Clear field"]');
        expect(field.element.nextElementSibling).toBe(button.element.closest('.form-input-actions'));
        expect(button.text()).toBe('');
        expect(button.find('svg').exists()).toBe(true);
        await button.trigger('click');
        expect(value.value).toBe('');
        expect(wrapper.find('button').exists()).toBe(false);

        const select = await modelView(forms.FormSelect, 7, { options: [{ value: 7, label: 'Editor' }], placeholder: 'Any role', emptyValue: null });
        await select.wrapper.get('button[aria-label="Clear field"]').trigger('click');
        expect(select.value.value).toBeNull();
        expect(select.wrapper.get('select').element.selectedIndex).toBe(0);

        const readonly = await modelView(forms.FormInput, 'Vilnius', { readonly: true });
        expect(readonly.wrapper.find('button').exists()).toBe(false);
    });

    it('keeps the combobox clear action reachable when focus moves from the search field', async () => {
        const { wrapper, value } = await modelView(forms.FormCombobox, null, { clearable: true });
        const field = wrapper.get('input');
        await field.setValue('Vilnius');
        await vi.dynamicImportSettled();
        const clearButton = wrapper.get('button[aria-label="Clear selection"]');
        await field.trigger('focusout', { relatedTarget: clearButton.element });
        await clearButton.trigger('click');
        expect(field.element.value).toBe('');
        expect(value.value).toBeNull();
    });

    it('shows rich choices and maintains only stable values in the selected list', async () => {
        const { wrapper, value } = await modelView(forms.FormMultiSelect, ['LT'], {
            name: 'countries', options: [{ value: 'LT', label: 'Lithuania' }, { value: 'DE', label: 'Germany' }],
        }, { option: ({ option }) => h('span', [h(UiCountryFlag, { code: option.value }), option.label]) });

        const search = wrapper.get('[role=combobox]');
        await search.trigger('focus');
        const option = wrapper.get('[role=option]');
        expect(option.text()).toBe('Germany');
        expect(option.get('img').attributes('alt')).toBe('');
        await option.trigger('click');
        expect(value.value).toEqual(['LT', 'DE']);
        expect(wrapper.findAll('input[type=hidden]').map(({ element }) => element.value)).toEqual(['LT', 'DE']);
        await wrapper.get('button[aria-label="Remove Lithuania"]').trigger('click');
        expect(value.value).toEqual(['DE']);
    });

    it('rejects invalid files, reports why, and sends a selected File', async () => {
        const { wrapper, value } = await modelView(forms.FormFileUpload, null, { name: 'cv', accept: '.pdf', maxSize: 64 });
        const input = wrapper.get('input[type=file]');
        const rejected = new File(['<b>bad</b>'], 'demo.html', { type: 'text/html' });
        Object.defineProperty(input.element, 'files', { configurable: true, value: [rejected] });
        await input.trigger('change');
        expect(wrapper.get('[role=alert]').text()).toContain('demo.html');
        expect(value.value).toBeNull();

        const accepted = new File(['%PDF'], 'cv.pdf', { type: 'application/pdf' });
        Object.defineProperty(input.element, 'files', { configurable: true, value: [accepted] });
        await input.trigger('change');
        expect(value.value).toBe(accepted);
        expect(wrapper.text()).toContain('cv.pdf');
    });

    it('handles tag insertion, duplicate validation and keyboard removal', async () => {
        const { wrapper, value } = await modelView(forms.FormTagInput, ['Vue'], { name: 'skills[]' });
        const input = wrapper.get('input[type=text]');
        await input.setValue('Laravel');
        await input.trigger('keydown', { key: 'Enter' });
        expect(value.value).toEqual(['Vue', 'Laravel']);
        await input.setValue('vue');
        await input.trigger('keydown', { key: 'Enter' });
        expect(wrapper.get('[role=alert]').text()).toContain('already added');
        await input.setValue('');
        await input.trigger('keydown', { key: 'Backspace' });
        expect(value.value).toEqual(['Vue']);
    });

    it('checks a step guard before advancing and marks the active step', async () => {
        const guard = vi.fn().mockResolvedValueOnce(false).mockResolvedValueOnce(true);
        const { wrapper, value } = await modelView(forms.FormStepper, 'profile', { steps: [
            { value: 'profile', label: 'Profile' }, { value: 'review', label: 'Review' },
        ], beforeChange: guard });
        const next = () => wrapper.findAll('button').find((button) => button.text() === 'Next');
        await next().trigger('click');
        await flushPromises();
        expect(value.value).toBe('profile');
        await next().trigger('click');
        await flushPromises();
        expect(value.value).toBe('review');
        expect(wrapper.get('[aria-current=step]').text()).toContain('Review');
    });

    it('does not replace a new step supplied by the parent while a guard is pending', async () => {
        let accept;
        const guard = new Promise((resolve) => { accept = resolve; });
        const { wrapper, value } = await modelView(forms.FormStepper, 'profile', {
            steps: ['profile', 'review', 'submit'], beforeChange: () => guard,
        });
        await wrapper.findAll('button').find((button) => button.text() === 'review').trigger('click');
        expect(wrapper.attributes('aria-busy')).toBe('true');
        value.value = 'submit';
        await nextTick();
        accept(true);
        await nextTick();
        await nextTick();
        expect(value.value).toBe('submit');
    });
});
