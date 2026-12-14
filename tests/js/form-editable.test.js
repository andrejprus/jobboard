import { expect, it, vi } from 'vitest';
import lithuanian from '@/localization/locales/lt.json';
import { ApiError } from '@/api/errors';
import FormEditable from '@/components/forms/FormEditable.vue';
import { useLanguageStore } from '@/stores/language';
import { deferred, flushPromises, mountPage } from './helpers';

const trigger = '[data-test="editable-edit"]';
const field = '[data-test="editable-input"]';
const submit = '[data-test="editable-save"]';
const cancel = '[data-test="editable-cancel"]';

async function render(props = {}) {
    const save = vi.fn(async value => value);
    const { wrapper } = await mountPage(FormEditable, { attachTo: document.body, props: {
        modelValue: 'Initial', name: 'title', label: 'Title', icon: 'document', required: true, maxlength: 30, save, ...props,
    } });
    return { wrapper, save };
}

async function start(wrapper) {
    await wrapper.get(trigger).trigger('click');
    await flushPromises();
    return wrapper.get(field);
}

it('keeps focus, draft and server errors until the user retries, then previews the canonical response', async () => {
    const { wrapper, save } = await render();
    const pending = deferred();
    save.mockRejectedValueOnce(new ApiError('http', 422, undefined, undefined, undefined, { title: ['Already in use'] }))
        .mockReturnValueOnce(pending.promise);
    expect(wrapper.get(trigger).attributes('aria-label')).toBe('Edit · Initial');
    const input = await start(wrapper);
    expect(document.activeElement).toBe(input.element);
    expect(input.element.labels[0].textContent).toContain('Title');
    expect(input.element.selectionEnd).toBe('Initial'.length);
    await input.setValue(' Typed ');
    await input.trigger('keydown', { key: 'Enter', isComposing: true });
    expect(save).not.toHaveBeenCalled();
    await input.trigger('keydown', { key: 'Enter' });
    await flushPromises();
    expect(input.element.value).toBe(' Typed ');
    expect(document.activeElement).toBe(input.element);
    expect(wrapper.get('#' + input.attributes('aria-errormessage')).text()).toContain('Already in use');
    expect(wrapper.get(submit).text()).toContain('Retry');
    expect(wrapper.emitted('saved')).toBeUndefined();
    await wrapper.get(submit).trigger('click');
    await flushPromises();
    expect(wrapper.get(submit).element.disabled).toBe(true);
    expect(wrapper.get(cancel).element.disabled).toBe(true);
    await input.trigger('keydown', { key: 'Escape' });
    await input.trigger('keydown', { key: 'Enter' });
    expect(save.mock.calls).toEqual([['Typed'], ['Typed']]);
    pending.resolve('Canonical');
    await flushPromises();
    expect(wrapper.emitted('saved')).toEqual([['Canonical']]);
    expect(wrapper.emitted('editing')).toEqual([[true], [false]]);
    expect(wrapper.text()).toContain('Canonical');
    expect(document.activeElement).toBe(wrapper.get(trigger).element);
    wrapper.unmount();
});

it('preserves the draft outside the field and restores the latest value on explicit cancellation', async () => {
    const { wrapper, save } = await render();
    const input = await start(wrapper);
    await input.setValue('Draft');
    await wrapper.setProps({ modelValue: 'Refreshed' });
    document.body.dispatchEvent(new FocusEvent('focusin', { bubbles: true }));
    await flushPromises();
    expect(wrapper.get(field).element.value).toBe('Draft');
    useLanguageStore().prime({ languages: [{ code: 'lt' }], translations: { locale: 'lt', groups: ['components'], entries: lithuanian } });
    await flushPromises();
    expect(wrapper.get(cancel).text()).toBe('Atšaukti');
    await wrapper.get(cancel).trigger('click');
    expect(wrapper.text()).toContain('Refreshed');
    const fresh = await start(wrapper);
    expect(fresh.element.value).toBe('Refreshed');
    await fresh.setValue('Discard');
    await fresh.trigger('keydown', { key: 'Escape' });
    expect(wrapper.text()).toContain('Refreshed');
    expect(save).not.toHaveBeenCalled();
    wrapper.unmount();
});

it('checks required and length constraints without nesting forms or submitting unchanged data', async () => {
    const { wrapper, save } = await render({ embedded: true });
    const input = await start(wrapper);
    expect(wrapper.find('form').exists()).toBe(false);
    for (const value of ['   ', 'x'.repeat(31)]) {
        await input.setValue(value);
        await wrapper.get(submit).trigger('click');
        expect(input.attributes('aria-invalid')).toBe('true');
    }
    await input.setValue('Initial');
    await wrapper.get(submit).trigger('click');
    expect(wrapper.find(field).exists()).toBe(false);
    expect(save).not.toHaveBeenCalled();
    wrapper.unmount();
});

it('does not open a disabled or read-only editor, even with double click', async () => {
    const { wrapper, save } = await render({ disabled: true });
    expect(wrapper.get(trigger).element.disabled).toBe(true);
    await wrapper.setProps({ readonly: true, disabled: false });
    expect(wrapper.find(trigger).exists()).toBe(false);
    await wrapper.get('.form-editable__preview').trigger('dblclick');
    expect(wrapper.find(field).exists()).toBe(false);
    expect(save).not.toHaveBeenCalled();
    wrapper.unmount();
});

it('does not acknowledge a missing canonical title and keeps the draft for another save', async () => {
    const { wrapper, save } = await render();
    const input = await start(wrapper);
    await input.setValue('Important');
    for (const result of [undefined, '   ']) {
        save.mockResolvedValueOnce(result);
        await wrapper.get(submit).trigger('click');
        await flushPromises();
        expect(wrapper.emitted('saved')).toBeUndefined();
        expect(input.element.value).toBe('Important');
        expect(wrapper.get(submit).text()).toBe('Retry');
    }
    await wrapper.get(submit).trigger('click');
    await flushPromises();
    expect(wrapper.emitted('saved')).toEqual([['Important']]);
    wrapper.unmount();
});

it('clears a network error when correcting the value and ignores a completion after disposal', async () => {
    const { wrapper, save } = await render();
    const pending = deferred();
    save.mockRejectedValueOnce(new ApiError('network')).mockReturnValueOnce(pending.promise);
    const input = await start(wrapper);
    await input.setValue('Offline');
    await wrapper.get(submit).trigger('click');
    await flushPromises();
    expect(input.element.value).toBe('Offline');
    expect(wrapper.get('[role="alert"]').text()).not.toBe('');
    await input.setValue('Corrected');
    expect(wrapper.get(submit).text()).toBe('Save');
    await input.trigger('keydown', { key: 'Enter' });
    await flushPromises();
    wrapper.unmount();
    pending.resolve('Corrected');
    await flushPromises();
    expect(wrapper.emitted('saved')).toBeUndefined();
});
