import { flushPromises, mount } from '@vue/test-utils';
import { createPinia } from 'pinia';
import { h, ref } from 'vue';
import { describe, expect, it, vi } from 'vitest';
import { trackRequest } from '@/api/pendingAction';
import UiForm from '@/components/forms/UiForm.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { FormErrorSummary, FormField, FormInput, FormMultiSelect, FormSelect } from '@/components/forms';
import { fieldIssue, validationValues } from '@/components/forms/liveRules';
import { useLanguageStore } from '@/stores/language';
import english from '@/localization/locales/en.json';
import lithuanian from '@/localization/locales/lt.json';

const text = (key) => english['components.validation.' + key];

function render(slots, props = {}) {
    const pinia = createPinia();
    const onSubmit = props.onSubmit ?? vi.fn();
    const wrapper = mount(UiForm, { props: { ...props, onSubmit }, slots: { default: slots }, attachTo: document.body, global: { plugins: [pinia] } });
    return { wrapper, onSubmit, language: useLanguageStore(pinia) };
}

const input = (name, attrs = {}) => h(FormField, { id: name, name, label: name, hideErrorText: true }, () => h(FormInput, attrs));

describe('inline form guidance', () => {
    it('uses the latest submit handler when the parent replaces its action', async () => {
        const previous = vi.fn();
        const next = vi.fn();
        const version = ref(false);
        const wrapper = mount({ render: () => h(UiForm, { onSubmit: version.value ? next : previous }) }, {
            global: { plugins: [createPinia()] },
        });
        version.value = true;
        await flushPromises();
        await wrapper.get('form').trigger('submit');
        expect(next).toHaveBeenCalledTimes(1);
        expect(previous).not.toHaveBeenCalled();
        wrapper.unmount();
    });

    it('blocks duplicate submits through the whole async handler and keeps ordinary buttons available', async () => {
        const request = Promise.withResolvers();
        const onSubmit = vi.fn(async () => {
            await Promise.resolve();
            return request.promise;
        });
        const { wrapper } = render(() => [
            h(UiButton, { type: 'submit', icon: 'save', id: 'save' }, () => 'Save'),
            h(UiButton, { type: 'button', icon: 'close', id: 'cancel' }, () => 'Cancel'),
        ], { onSubmit });
        const form = wrapper.element;
        form.requestSubmit();
        form.requestSubmit();
        await flushPromises();
        expect(onSubmit).toHaveBeenCalledTimes(1);
        expect(wrapper.attributes('aria-busy')).toBe('true');
        expect(wrapper.get('#save').element.disabled).toBe(true);
        expect(wrapper.get('#save .ui-spinner').exists()).toBe(true);
        expect(wrapper.get('#cancel').element.disabled).toBe(false);
        request.resolve();
        await flushPromises();
        expect(wrapper.get('#save').element.disabled).toBe(false);
        expect(wrapper.attributes('aria-busy')).toBeUndefined();
        form.requestSubmit();
        expect(onSubmit).toHaveBeenCalledTimes(2);
        wrapper.unmount();
    });

    it('allows a retry after a failed request even if the submit handler did not return it', async () => {
        const request = Promise.withResolvers();
        const onSubmit = vi.fn(() => { trackRequest(request.promise); });
        const { wrapper } = render(() => h('button', { type: 'submit' }, 'Save'), { onSubmit });
        wrapper.element.requestSubmit();
        await wrapper.trigger('submit');
        expect(onSubmit).toHaveBeenCalledTimes(1);
        request.reject(new Error('Fixture failure'));
        await flushPromises();
        expect(wrapper.attributes('aria-busy')).toBeUndefined();
        const updated = vi.fn();
        await wrapper.setProps({ onSubmit: updated });
        await wrapper.trigger('submit');
        expect(updated).toHaveBeenCalledTimes(1);
        expect(onSubmit).toHaveBeenCalledTimes(1);
        wrapper.unmount();
    });

    it('starts quiet, guides typing, changes language in place, and clears immediately after correction', async () => {
        const { wrapper, onSubmit, language } = render(() => input('email', { type: 'email', required: true }));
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
        expect(onSubmit).not.toHaveBeenCalled();
    });

    it('associates native inputs with their hints, skips disabled controls and focuses the first problem on submit', async () => {
        const { wrapper, onSubmit } = render(() => [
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
        expect(onSubmit).not.toHaveBeenCalled();
        await name.setValue('Alice');
        await flushPromises();
        expect(name.attributes('aria-invalid')).toBe('false');
        amount.element.focus();
        await flushPromises();
        expect(name.attributes('aria-describedby')).toBe('details');
        await amount.setValue('4');
        await wrapper.trigger('submit');
        expect(onSubmit).toHaveBeenCalledTimes(1);
    });

    it('uses the active registration rules and rechecks password confirmation when its source changes', async () => {
        const { wrapper, onSubmit } = render(() => [input('password'), input('password_confirmation'), input('terms_accepted', { type: 'checkbox' })],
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
        expect(onSubmit).toHaveBeenCalledTimes(1);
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
        const { wrapper, onSubmit } = render(() => input('points'), { validationIssues: { points: 'Use the remaining balance.' } });
        expect(wrapper.find('.form-error').exists()).toBe(false);
        await wrapper.get('#points').setValue('50');
        await flushPromises();
        expect(wrapper.get('#points-error').text()).toBe('Use the remaining balance.');
        await wrapper.trigger('submit');
        expect(onSubmit).not.toHaveBeenCalled();
        await wrapper.setProps({ validationIssues: {} });
        await flushPromises();
        expect(wrapper.find('.form-error').exists()).toBe(false);
        await wrapper.trigger('submit');
        expect(onSubmit).toHaveBeenCalledTimes(1);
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
        expect(wrapper.find('[data-live-guidance]').exists()).toBe(false);
        expect(plain.attributes('aria-describedby')).toBeUndefined();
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

    it('does not validate the visible placeholder of an optional reference as an integer', async () => {
        const { wrapper } = render(() => h(FormSelect, {
            name: 'legal_form_id', emptyValue: null, modelValue: null, placeholder: 'Choose an option',
            options: [{ value: 7, label: 'Partnership' }],
        }));
        const select = wrapper.get('select');
        const { get } = validationValues(wrapper.element);
        const rules = { legal_form_id: { type: 'integer' } };
        expect(get('legal_form_id')).toBe('');
        expect(fieldIssue(select.element, rules, get, true)).toBeNull();
        await select.setValue('7');
        expect(get('legal_form_id')).toBe('7');
        wrapper.unmount();
    });

    it('keeps choice controls quiet and validates the actual selection on submit', async () => {
        const { wrapper, onSubmit } = render(() => [
            h('select', { name: 'job', required: true }, [h('option', { value: '' }), h('option', { value: '1' }, 'One')]),
            h('select', { name: 'roles', multiple: true }),
            h('input', { role: 'combobox', name: 'lookup', maxlength: 100 }),
            h('input', { type: 'search', name: 'filter', maxlength: 150 }),
            h('button', { type: 'button', name: 'picker', 'data-picker-control': '' }),
        ]);
        for (const control of wrapper.findAll('select, input, button')) {
            control.element.focus();
            await control.trigger('click');
            await flushPromises();
            expect(wrapper.find('[data-live-guidance]').exists()).toBe(false);
        }
        await wrapper.trigger('submit');
        await flushPromises();
        expect(onSubmit).not.toHaveBeenCalled();
        expect(wrapper.get('[name=job]').attributes('aria-invalid')).toBe('true');
        await wrapper.get('[name=job]').setValue('1');
        await flushPromises();
        await wrapper.trigger('submit');
        expect(onSubmit).toHaveBeenCalledTimes(1);
    });

    it('avoids repeating the localized placeholder but retains different advice and validation errors', async () => {
        const { wrapper, language } = render(() => [
            input('email', { type: 'email', placeholder: text('email').toUpperCase().replace(/\.$/u, '…') }),
            h('input', { name: 'other', type: 'email', placeholder: lithuanian['components.validation.email'] }),
        ]);
        const email = wrapper.get('#email');
        email.element.focus();
        await flushPromises();
        expect(wrapper.find('[data-live-guidance]').exists()).toBe(false);
        await email.setValue('incomplete');
        await flushPromises();
        expect(wrapper.get('#email-error').text()).toBe(text('email'));
        await email.setValue('name@example.test');
        const other = wrapper.get('[name=other]');
        other.element.focus();
        await flushPromises();
        expect(wrapper.get('[data-live-guidance]').text()).toBe(text('email'));
        language.prime({ languages: [{ code: 'lt' }], translations: { locale: 'lt', groups: ['components'], entries: lithuanian } });
        await flushPromises();
        expect(wrapper.find('[data-live-guidance]').exists()).toBe(false);
        expect(other.attributes('aria-describedby')).toBeUndefined();
        wrapper.unmount();
    });

    it('keeps focus hints stationary between pressing a pointer and its click on the next control', async () => {
        const { wrapper } = render(() => [input('email', { type: 'email' }), input('notes', { maxlength: 150 })]);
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
        expect(wrapper.get('#notes-hint').text()).toContain('150');
    });

    it('holds the form still after pointerup until the delayed submit click, including a stopped click', async () => {
        vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });
        const { wrapper, onSubmit } = render(() => [
            input('email', { type: 'email', required: true }),
            h('button', { type: 'submit', onClick: event => event.stopPropagation() }, 'Save'),
        ]);
        try {
            const email = wrapper.get('#email');
            const submit = wrapper.get('button[type=submit]');
            await email.setValue('candidate@example.test');
            email.element.focus();
            await flushPromises();
            expect(wrapper.find('#email-hint').exists()).toBe(true);
            submit.element.dispatchEvent(new PointerEvent('pointerdown', { bubbles: true, isPrimary: true, pointerId: 7 }));
            submit.element.focus();
            submit.element.dispatchEvent(new PointerEvent('pointerup', { bubbles: true, isPrimary: true, pointerId: 7 }));
            await vi.advanceTimersByTimeAsync(350);
            expect(wrapper.find('#email-hint').exists()).toBe(true);
            expect(onSubmit).not.toHaveBeenCalled();
            submit.element.click();
            await flushPromises();
            expect(onSubmit).toHaveBeenCalledTimes(1);
            expect(wrapper.find('#email-hint').exists()).toBe(false);
        } finally {
            wrapper.unmount();
            vi.useRealTimers();
        }
    });

    it('resumes validation if a pointer was cancelled or released without a click', async () => {
        vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });
        const { wrapper } = render(() => [input('email', { type: 'email' }), input('notes', { maxlength: 150 })]);
        try {
            for (const event of ['pointercancel', 'pointerup']) {
                wrapper.get('#email').element.focus();
                await flushPromises();
                const next = wrapper.get('#notes');
                next.element.dispatchEvent(new PointerEvent('pointerdown', { bubbles: true, isPrimary: true, pointerId: 6 }));
                next.element.focus();
                next.element.dispatchEvent(new PointerEvent(event, { bubbles: true, isPrimary: true, pointerId: 6 }));
                if (event === 'pointerup') await vi.advanceTimersByTimeAsync(1000);
                await flushPromises();
                expect(wrapper.find('#email-hint').exists()).toBe(false);
                expect(wrapper.get('#notes-hint').text()).toContain('150');
            }
        } finally {
            wrapper.unmount();
            vi.useRealTimers();
        }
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
