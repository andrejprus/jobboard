import { h, ref } from 'vue';
import { describe, expect, it, vi } from 'vitest';
import { apiValidationErrors } from '@/api/errors';
import { FormCheckbox, FormCheckboxGroup, FormErrorSummary, FormField, FormInput } from '@/components/forms';
import UiForm from '@/components/forms/UiForm.vue';
import { fieldIssue, validationValues } from '@/components/forms/liveRules';
import { useLanguageStore } from '@/stores/language';
import { deferred, flushPromises, httpError, mountPage } from './helpers';

const files = import.meta.glob('../../resources/js/localization/locales/*.json', { import: 'default', eager: true });
const catalogs = Object.fromEntries(Object.entries(files).map(([file, entries]) => [file.split('/').at(-1).replace('.json', ''), entries]));

async function render(fields, props = {}) {
    const onSubmit = props.onSubmit ?? vi.fn();
    const { wrapper, pinia } = await mountPage({
        render: () => h(UiForm, { ...props, onSubmit }, fields),
    }, { attachTo: document.body });
    const language = useLanguageStore(pinia);
    const translate = async code => {
        language.prime({ languages: [{ code }], translations: { locale: code, groups: ['components'], entries: catalogs[code] } });
        await flushPromises();
    };
    return { wrapper, form: wrapper.get('form').element, onSubmit, translate };
}

describe('shared field validation lifecycle', () => {
    it('guides on focus, checks on blur, translates the current issue and submits only the correction', async () => {
        const { wrapper, form, onSubmit, translate } = await render(
            () => h(FormField, { id: 'email', name: 'email', label: 'Email' }, () => h(FormInput)),
            { validationRoute: 'auth.register.candidate' },
        );
        const field = wrapper.get('input');
        field.element.focus();
        await vi.dynamicImportSettled();
        await flushPromises();
        expect(wrapper.get('#email-hint').text()).toBe(catalogs.en['components.validation.email']);
        expect(field.attributes('aria-invalid')).toBeUndefined();
        field.element.blur();
        await flushPromises();
        expect(wrapper.get('#email-error').text()).toBe(catalogs.en['components.validation.required']);
        await field.setValue('incomplete');
        form.requestSubmit();
        await flushPromises();
        expect(onSubmit).not.toHaveBeenCalled();
        expect(document.activeElement).toBe(field.element);
        expect(field.attributes('aria-errormessage')).toBe('email-error');
        for (const [code, entries] of Object.entries(catalogs)) {
            await translate(code);
            expect(wrapper.get('#email-error').text(), code).toBe(entries['components.validation.email']);
            expect(wrapper.get('.form-summary').text(), code).toContain(entries['components.validation.email']);
            expect(field.attributes('aria-describedby'), code).toBe('email-error');
            expect(field.element.value, code).toBe('incomplete');
        }
        await field.setValue('a@example.test');
        await flushPromises();
        expect(wrapper.find('.form-summary, .form-error').exists()).toBe(false);
        expect(field.attributes('aria-errormessage')).toBeUndefined();
        form.requestSubmit();
        expect(onSubmit).toHaveBeenCalledOnce();
    });

    it('never validates partial IME input during a language refresh or submits it as a committed value', async () => {
        const { wrapper, form, onSubmit, translate } = await render(() =>
            h(FormField, { name: 'title', label: 'Title' }, () => h(FormInput, { minlength: 2 })));
        const field = wrapper.get('input');
        field.element.focus();
        await field.setValue('Initial');
        await field.trigger('compositionstart');
        field.element.value = '東';
        field.element.dispatchEvent(new InputEvent('input', { bubbles: true, isComposing: true }));
        await translate('lt');
        expect(field.attributes('aria-invalid')).toBeUndefined();
        expect(field.element.value).toBe('東');
        field.element.value = '東京';
        form.requestSubmit();
        expect(onSubmit).not.toHaveBeenCalled();
        field.element.value = '東';
        await field.trigger('compositionend');
        await flushPromises();
        expect(wrapper.get('.form-error').text()).toContain('2');
        await field.setValue('東京');
        form.requestSubmit();
        expect(onSubmit).toHaveBeenCalledOnce();
    });

    it('falls back to field constraints when the last local message is cleared', async () => {
        const issues = ref(['Check this address']);
        const onSubmit = vi.fn();
        const { wrapper } = await mountPage({
            render: () => h(UiForm, { validationIssues: { email: issues.value }, onSubmit }, () =>
                h(FormField, { name: 'email', required: true }, () => h(FormInput, { type: 'email' }))),
        }, { attachTo: document.body });
        const field = wrapper.get('input');
        await field.setValue('incomplete');
        await flushPromises();
        expect(wrapper.get('.form-error').text()).toBe('Check this address');
        issues.value = [];
        await flushPromises();
        expect(wrapper.get('.form-error').text()).toBe(catalogs.en['components.validation.email']);
        await field.setValue('a@example.test');
        wrapper.get('form').element.requestSubmit();
        expect(onSubmit).toHaveBeenCalledOnce();
    });

    it('keeps a reported error when the submitted text receives its native change on blur', async () => {
        const errors = ref({});
        const { wrapper, form } = await render(() =>
            h(FormField, { name: 'contact[email]', label: 'Email', error: errors.value['contact.email'] }, () => h(FormInput)));
        const field = wrapper.get('input');
        field.element.focus();
        field.element.value = 'a@example.test';
        await field.trigger('input');
        form.requestSubmit();
        await field.trigger('change');
        field.element.blur();
        errors.value = apiValidationErrors(httpError(422, { errors: { 'contact.email': ['Unavailable'] } }));
        await flushPromises();
        expect(wrapper.get('.form-error').text()).toBe('Unavailable');
        expect(wrapper.get('.form-field').attributes()).toHaveProperty('data-invalid');
        await field.setValue('b@example.test');
        await flushPromises();
        expect(wrapper.find('.form-error').exists()).toBe(false);
        expect(wrapper.get('.form-field').attributes()).not.toHaveProperty('data-invalid');
    });

    it('dismisses old errors after a change-only autofill and shows fresh errors on retry', async () => {
        const errors = ref({});
        const value = ref('');
        const sent = [];
        const { wrapper, form } = await render(
            () => h(FormField, { name: 'email', label: 'Email', error: errors.value.email }, () => h(FormInput, {
                modelValue: value.value, 'onUpdate:modelValue': input => { value.value = input; },
            })),
            { onSubmit: event => { sent.push(new FormData(event.target).get('email')); errors.value = {}; } },
        );
        const field = wrapper.get('input');
        field.element.focus();
        field.element.value = 'a@example.test';
        await field.trigger('input');
        form.requestSubmit();
        field.element.value = 'b@example.test';
        await field.trigger('change');
        const conflict = () => apiValidationErrors(httpError(422, { errors: { email: ['Unavailable'] } }));
        errors.value = conflict();
        await flushPromises();
        expect(wrapper.find('.form-error').exists()).toBe(false);
        expect(value.value).toBe('b@example.test');
        expect(field.element.value).toBe(value.value);
        form.requestSubmit();
        errors.value = conflict();
        await flushPromises();
        expect(sent).toEqual(['a@example.test', 'b@example.test']);
        expect(wrapper.get('.form-error').text()).toBe('Unavailable');
    });

    it('ignores a late 422 only for the edited nested member and preserves focus during composition', async () => {
        const errors = ref({});
        const request = deferred();
        const { wrapper, form } = await render(() => [
            h(FormErrorSummary, { errors: errors.value, focusOnError: true }),
            h(FormField, { id: 'first', name: 'contacts', label: 'Contacts' }, () => [
                h(FormInput, { id: 'first', name: 'contacts[0][email]' }),
                h(FormInput, { id: 'second', name: 'contacts[1][email]', 'aria-label': 'Second contact' }),
            ]),
        ], { onSubmit: () => request.promise.catch(error => { errors.value = apiValidationErrors(error); }) });
        const second = wrapper.get('#second');
        form.requestSubmit();
        second.element.focus();
        await second.trigger('compositionstart');
        request.reject(httpError(422, { errors: { 'contacts.0.email': ['First error'], 'contacts.1.email': ['Second error'] } }));
        await flushPromises();
        expect(document.activeElement).toBe(second.element);
        second.element.value = 'edited@example.test';
        await second.trigger('compositionend');
        await flushPromises();
        expect(wrapper.get('.form-summary').text()).toContain('First error');
        expect(wrapper.text()).not.toContain('Second error');
        expect(second.element.value).toBe('edited@example.test');
    });

    it('validates just the submitted options of a select-all group while keeping native required validation', async () => {
        const selected = ref([]);
        const { wrapper, form, onSubmit } = await render(() =>
            h(FormField, { name: 'roles', required: true, label: 'Roles' }, () => h(FormCheckboxGroup, {
                values: [1, 2], modelValue: selected.value, 'onUpdate:modelValue': values => { selected.value = values; },
            }, () => [1, 2].map(value => h(FormCheckbox, { value, label: String(value) })))));
        form.requestSubmit();
        expect(onSubmit).not.toHaveBeenCalled();
        const all = wrapper.get('[data-checkbox-parent]');
        await all.setValue(true);
        await flushPromises();
        expect(selected.value).toEqual([1, 2]);
        const { get } = validationValues(form);
        expect(get('roles', all.element, 'array')).toEqual(new FormData(form).getAll('roles'));
        expect(fieldIssue(all.element, { roles: { type: 'array', maxItems: 2 } }, get, true)).toBeNull();
        form.requestSubmit();
        expect(onSubmit).toHaveBeenCalledOnce();
    });
});
