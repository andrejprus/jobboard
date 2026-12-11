import { flushPromises, mount } from '@vue/test-utils';
import { createPinia } from 'pinia';
import { h, ref } from 'vue';
import { describe, expect, it, vi } from 'vitest';
import UiForm from '@/components/forms/UiForm.vue';
import { FormErrorSummary, FormField, FormInput, FormMultiSelect } from '@/components/forms';
import { fieldIssue, validationValues } from '@/components/forms/liveRules';
import { useLanguageStore } from '@/stores/language';
import english from '@/localization/locales/en.json';
import lithuanian from '@/localization/locales/lt.json';

const text = (key) => english['components.validation.' + key];

function render(slots, props = {}) {
    const pinia = createPinia();
    const wrapper = mount(UiForm, { props, slots: { default: slots }, attachTo: document.body, global: { plugins: [pinia] } });
    return { wrapper, language: useLanguageStore(pinia) };
}

const input = (name, attrs = {}) => h(FormField, { id: name, name, label: name, hideErrorText: true }, () => h(FormInput, attrs));

describe('inline form guidance', () => {
    it('starts quiet, guides typing, changes language in place, and clears immediately after correction', async () => {
        const { wrapper, language } = render(() => input('email', { type: 'email', required: true }));
        const field = wrapper.get('input');
        expect(wrapper.find('.form-error').exists()).toBe(false);
        await field.setValue('incomplete');
        await flushPromises();
        expect(wrapper.get('#email-error').text()).toBe(text('email'));
        expect(wrapper.get('#email-error').classes()).not.toContain('sr-only');
        expect(wrapper.get('#email-error').attributes('aria-live')).toBe('polite');
        expect(field.attributes('aria-describedby')).toBe('email-error');
        language.prime({ languages: [{ code: 'lt' }], translations: { locale: 'lt', groups: ['components'], entries: lithuanian } });
        await flushPromises();
        expect(wrapper.get('#email-error').text()).toBe(lithuanian['components.validation.email']);
        await field.setValue('name@example.test');
        await flushPromises();
        expect(wrapper.find('#email-error').exists()).toBe(false);
        expect(field.attributes('aria-invalid')).toBeUndefined();
        expect(wrapper.emitted('submit')).toBeUndefined();
    });

    it('associates native inputs with their hints, skips disabled controls and focuses the first problem on submit', async () => {
        const { wrapper } = render(() => [
            h('input', { name: 'unused', required: true, disabled: true }),
            h('label', [h('input', { name: 'name', required: true, 'aria-invalid': 'false', 'aria-describedby': 'details' })]),
            h('input', { name: 'amount', type: 'number', step: '2', min: '2' }),
        ]);
        const name = wrapper.get('input[name=name]');
        const amount = wrapper.get('input[name=amount]');
        await name.trigger('focusout');
        await flushPromises();
        const hint = wrapper.get('[aria-live="polite"]');
        expect(hint.text()).toBe(text('required'));
        expect(name.attributes('aria-describedby')).toBe('details ' + hint.attributes('id'));
        expect(hint.element.closest('label')).toBeNull();
        await amount.setValue('1');
        await wrapper.trigger('submit');
        await flushPromises();
        expect(document.activeElement).toBe(name.element);
        expect(wrapper.emitted('submit')).toBeUndefined();
        await name.setValue('Alice');
        await flushPromises();
        expect(name.attributes('aria-invalid')).toBe('false');
        amount.element.focus();
        await flushPromises();
        expect(name.attributes('aria-describedby')).toBe('details');
        await amount.setValue('4');
        await wrapper.trigger('submit');
        expect(wrapper.emitted('submit')).toHaveLength(1);
    });

    it('uses the active registration rules and rechecks password confirmation when its source changes', async () => {
        const { wrapper } = render(() => [input('password'), input('password_confirmation'), input('terms_accepted', { type: 'checkbox' })],
            { validationRoute: 'auth.register.candidate' });
        const password = wrapper.get('#password');
        const confirm = wrapper.get('#password_confirmation');
        const terms = wrapper.get('#terms_accepted');
        await password.setValue('short');
        await vi.dynamicImportSettled();
        await flushPromises();
        expect(wrapper.get('#password-error').text()).toContain('12');
        await password.setValue('long password #123');
        await confirm.setValue('long password #123');
        await password.setValue('a changed password');
        await flushPromises();
        expect(wrapper.get('#password_confirmation-error').text()).toBe(english['auth.password.confirmationMismatch']);
        await confirm.setValue('a changed password');
        await wrapper.trigger('submit');
        await flushPromises();
        expect(wrapper.get('#terms_accepted-error').text()).toBe(text('checkRequired'));
        await terms.setValue(true);
        await wrapper.trigger('submit');
        expect(wrapper.emitted('submit')).toHaveLength(1);
    });

    it('replaces an email format hint with a required hint when an invalid entry is erased before blur', async () => {
        const { wrapper } = render(() => input('email', { type: 'email', required: true }));
        const field = wrapper.get('input');
        field.element.value = 'incomplete';
        await field.trigger('input');
        await flushPromises();
        expect(wrapper.get('#email-error').text()).toBe(text('email'));
        field.element.value = '';
        await field.trigger('input');
        await flushPromises();
        expect(wrapper.get('#email-error').text()).toBe(text('required'));
        field.element.value = 'name@example.test';
        await field.trigger('input');
        await flushPromises();
        expect(wrapper.find('#email-error').exists()).toBe(false);
    });

    it('ignores a late response for the corrected field while preserving errors on untouched fields and focus', async () => {
        const errors = ref({});
        const { wrapper } = render(() => [
            h(FormErrorSummary, { errors: errors.value, focusOnError: true }),
            ...['email', 'name'].map((name) => h(FormField, { id: name, name, error: errors.value[name] }, () => h(FormInput))),
        ]);
        await wrapper.trigger('submit');
        wrapper.get('#email').element.focus();
        await wrapper.get('#email').setValue('corrected@example.test');
        errors.value = { email: ['Previous email unavailable'], name: ['Name unavailable'] };
        await flushPromises();
        expect(wrapper.text()).not.toContain('Previous email unavailable');
        expect(wrapper.text()).toContain('Name unavailable');
        expect(document.activeElement).toBe(wrapper.get('#email').element);
        wrapper.get('#name').element.focus();
        await wrapper.get('#name').setValue('Available name');
        await flushPromises();
        expect(wrapper.find('.form-summary').exists()).toBe(false);
        expect(document.activeElement).toBe(wrapper.get('#name').element);
    });

    it('applies custom reactive advice only after interaction and clears it when a related model changes', async () => {
        const { wrapper } = render(() => input('points'), { validationIssues: { points: 'Use the remaining balance.' } });
        expect(wrapper.find('.form-error').exists()).toBe(false);
        await wrapper.get('#points').setValue('50');
        await flushPromises();
        expect(wrapper.get('#points-error').text()).toBe('Use the remaining balance.');
        await wrapper.trigger('submit');
        expect(wrapper.emitted('submit')).toBeUndefined();
        await wrapper.setProps({ validationIssues: {} });
        await flushPromises();
        expect(wrapper.find('.form-error').exists()).toBe(false);
        await wrapper.trigger('submit');
        expect(wrapper.emitted('submit')).toHaveLength(1);
    });

    it('offers neutral focus guidance for native and shared controls, preserving existing descriptions and error navigation', async () => {
        const { wrapper } = render(() => [
            input('email', { type: 'email' }),
            h(FormField, { name: 'notes', description: 'Visible only to your team.' }, () => h(FormInput)),
            h('input', { id: 'plain', name: 'plain' }),
        ]);
        wrapper.get('#email').element.focus();
        await flushPromises();
        expect(wrapper.get('#email-hint').text()).toBe(text('email'));
        expect(wrapper.get('#email').attributes('aria-describedby')).toBe('email-hint');
        expect(wrapper.get('#email').attributes('aria-invalid')).toBeUndefined();
        wrapper.get('[name=notes]').element.focus();
        await flushPromises();
        expect(wrapper.find('[data-live-guidance]').exists()).toBe(false);
        const plain = wrapper.get('#plain');
        plain.element.focus();
        await flushPromises();
        const hint = wrapper.get('[data-live-guidance]');
        expect(hint.text()).toBe(text('optional'));
        expect(plain.attributes('aria-describedby')).toBe(hint.attributes('id'));
        expect(plain.attributes('aria-invalid')).toBeUndefined();
        await wrapper.get('#email').setValue('wrong');
        await wrapper.trigger('submit');
        await flushPromises();
        const summary = wrapper.get('.form-summary');
        await summary.get('button').trigger('click');
        expect(document.activeElement).toBe(wrapper.get('#email').element);
        await wrapper.get('#email').setValue('correct@example.test');
        await flushPromises();
        expect(wrapper.find('.form-summary').exists()).toBe(false);
    });

    it('keeps focus hints stationary between pressing a pointer and its click on the next control', async () => {
        const { wrapper } = render(() => [input('email', { type: 'email' }), input('notes')]);
        wrapper.get('#email').element.focus();
        await flushPromises();
        const next = wrapper.get('#notes');
        const down = new Event('pointerdown', { bubbles: true });
        Object.defineProperty(down, 'isPrimary', { value: true });
        next.element.dispatchEvent(down);
        next.element.focus();
        await flushPromises();
        expect(wrapper.find('#email-hint').exists()).toBe(true);
        expect(wrapper.find('#notes-hint').exists()).toBe(false);
        await next.trigger('click');
        await flushPromises();
        expect(wrapper.find('#email-hint').exists()).toBe(false);
        expect(wrapper.get('#notes-hint').text()).toBe(text('optional'));
    });

    it('reads canonical array values, nested conditional rules, files, ranges, and Unicode text length', () => {
        const form = document.createElement('form');
        form.innerHTML = '<input name="items[0][count]"><input name="title"><input name="file" type="file"><input name="end" type="date" min="2027-01-01">';
        const [count, title, file, end] = form.querySelectorAll('input');
        const model = { items: [{ type: 'role', count: '' }], title: '🌿', file: new File([new Uint8Array(1025)], 'test.txt') };
        const { get } = validationValues(form, model);
        const rules = { 'items.*.count': { type: 'integer', min: 2, requiredIf: { field: 'items.*.type', values: ['role'] } },
            title: { minLength: 2 }, file: { maxFileKiB: 1 } };
        expect(fieldIssue(count, rules, get, true).key).toBe('components.validation.required');
        model.items[0].count = '1';
        expect(fieldIssue(count, rules, get, true).values).toEqual({ min: 2 });
        model.items[0].count = '3.2';
        expect(fieldIssue(count, rules, get, true).key).toBe('components.validation.integer');
        expect(fieldIssue(title, rules, get, false).values).toEqual({ min: 2 });
        expect(fieldIssue(file, rules, get, true).values).toEqual({ max: 1 });
        end.value = '2026-12-30';
        expect(fieldIssue(end, {}, get, true)).toEqual({ key: 'components.validation.earliestDate', values: { min: '2027-01-01' } });
    });

    it('applies localized wildcard fields to language codes, giving explicit fields precedence', () => {
        const form = document.createElement('form');
        form.innerHTML = '<input name="translations[lt][title]"><input name="labels[de]" value="x"><input name="labels[en]" value="x">';
        const [title, label, explicit] = form.querySelectorAll('input');
        const { get } = validationValues(form);
        const rules = { 'translations.*.title': { required: true }, 'labels.*': { minLength: 2 }, 'labels.en': { minLength: 1 } };
        expect(fieldIssue(title, rules, get, true).key).toBe('components.validation.required');
        expect(fieldIssue(label, rules, get, true).values).toEqual({ min: 2 });
        expect(fieldIssue(explicit, rules, get, true)).toBeNull();
    });

    it('clears required selection advice after keyboard selection in the actual combobox', async () => {
        const selected = ref([]);
        const { wrapper } = render(() => h(FormField, { name: 'skills', id: 'choices', required: true }, () =>
            h(FormMultiSelect, { modelValue: selected.value, 'onUpdate:modelValue': (values) => { selected.value = values; },
                options: [{ value: 1, label: 'Analysis' }] }, { option: ({ option }) => option.label })));
        const box = wrapper.get('[role=combobox]');
        await wrapper.trigger('submit');
        await flushPromises();
        expect(box.attributes('aria-invalid')).toBe('true');
        await box.setValue('Ana');
        await box.trigger('keydown', { key: 'ArrowDown' });
        await box.trigger('keydown', { key: 'Enter' });
        await flushPromises();
        expect(selected.value).toEqual([1]);
        expect(wrapper.find('#choices-error').exists()).toBe(false);
    });
});
