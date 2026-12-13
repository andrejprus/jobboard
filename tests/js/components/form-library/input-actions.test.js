import { flushPromises, mount } from '@vue/test-utils';
import { createPinia } from 'pinia';
import { afterEach, expect, it, vi } from 'vitest';
import { FormCombobox, FormInput, FormSearchInput, InputActionButton } from '@/components/forms';
import FormIdentifierInput from '@/components/forms/FormIdentifierInput.vue';
import { safePhoneUri, withCallingCode } from '@/components/forms/phoneValue';

const controls = [];
async function render(Component, props = {}) {
    const wrapper = mount(Component, { props, attachTo: document.body, global: { plugins: [createPinia()] } });
    controls.push(wrapper);
    await vi.dynamicImportSettled();
    return wrapper;
}

afterEach(() => {
    controls.splice(0).forEach((wrapper) => wrapper.unmount());
    vi.unstubAllGlobals();
});

it('gives local actions a button type, a keyboard tooltip and a stable accessible name', async () => {
    const wrapper = await render(InputActionButton, { action: 'reset', label: 'Restore headline' });
    const button = wrapper.get('button');
    expect(button.attributes('type')).toBe('button');
    button.element.focus();
    await flushPromises();
    expect(wrapper.get('[role="tooltip"]').isVisible()).toBe(true);
    expect(button.attributes('aria-label')).toBe('Restore headline');
    await button.trigger('click');
    expect(wrapper.emitted('click')).toHaveLength(1);
    await wrapper.setProps({ readonly: true });
    expect(button.attributes('disabled')).toBeDefined();
    await wrapper.setProps({ visible: false });
    expect(wrapper.find('button').exists()).toBe(false);
});

it('clears a pending search without disabling the input and restores focus', async () => {
    const onClear = vi.fn();
    const onUpdate = vi.fn();
    const wrapper = await render(FormSearchInput, {
        modelValue: 'Laravel', pending: true, onClear, 'onUpdate:modelValue': onUpdate,
    });
    const input = wrapper.get('input');
    expect(input.attributes('disabled')).toBeUndefined();
    expect(input.attributes('aria-busy')).toBe('true');
    await wrapper.get('button[data-input-action="clear"]').trigger('click');
    expect(onClear).toHaveBeenCalledOnce();
    expect(onUpdate).toHaveBeenCalledExactlyOnceWith('');
    expect(document.activeElement).toBe(input.element);
});

it('keeps opening the combobox and clearing the chosen value as independent actions', async () => {
    const wrapper = await render(FormCombobox, { modelValue: 4, options: [{ value: 4, label: 'Vilnius' }] });
    const input = wrapper.get('input[role="combobox"]');
    await wrapper.get('button[data-input-action="expand"]').trigger('click');
    expect(input.attributes('aria-expanded')).toBe('true');
    expect(wrapper.emitted('update:modelValue')).toBeUndefined();
    const clear = wrapper.get('button[data-input-action="clear"]');
    clear.element.focus();
    await clear.trigger('click');
    expect(input.attributes('aria-expanded')).toBe('false');
    expect(wrapper.emitted('update:modelValue')).toEqual([[null]]);
    expect(document.activeElement).toBe(input.element);
});

it('allows copying a safe URL or a visible readonly email and keeps secrets and locked fields out', async () => {
    const writeText = vi.fn().mockResolvedValue(undefined);
    vi.stubGlobal('navigator', { clipboard: { writeText } });
    const url = await render(FormInput, { type: 'url', modelValue: 'https://example.test/team' });
    expect(url.get('a[data-input-action="open_external"]').attributes()).toMatchObject({
        href: 'https://example.test/team', target: '_blank', rel: 'noopener noreferrer',
    });
    await url.get('button[data-input-action="copy"]').trigger('click');
    await flushPromises();
    expect(writeText).toHaveBeenLastCalledWith('https://example.test/team');
    await url.setProps({ modelValue: 'data:text/plain,example' });
    expect(url.find('[data-input-action="open_external"], [data-input-action="copy"]').exists()).toBe(false);
    await url.setProps({ type: 'email', modelValue: 'contact@example.test', readonly: true });
    await url.get('button[data-input-action="copy"]').trigger('click');
    expect(writeText).toHaveBeenLastCalledWith('contact@example.test');
    await url.setProps({ type: 'password' });
    expect(url.find('[data-input-action="copy"]').exists()).toBe(false);
    await url.setProps({ type: 'email', disabled: true });
    expect(url.find('[data-input-action="copy"]').exists()).toBe(false);
});

it('keeps call links limited to visible readonly phone values and rejects unsafe URI text', async () => {
    const phone = await render(FormInput, { type: 'tel', modelValue: '+370 612-34567' });
    expect(phone.find('[data-input-action="call"]').exists()).toBe(false);
    await phone.setProps({ readonly: true });
    await vi.dynamicImportSettled();
    expect(phone.get('[data-input-action="call"]').attributes('href')).toBe('tel:+37061234567');
    await phone.setProps({ modelValue: 'tel:+37061234567;foo=bar' });
    expect(phone.find('[data-input-action="call"]').exists()).toBe(false);
    expect(safePhoneUri('javascript:123456')).toBeUndefined();
    expect(withCallingCode('61234567', '+370', ['+370', '+371'])).toBe('+370 61234567');
    expect(withCallingCode('+37161234567', '+370', ['+370', '+371'])).toBe('+370 61234567');
    expect(withCallingCode('+886 61234567', '+370', ['+370', '+371'])).toBe('+886 61234567');
});

it('generates only on request, preserves an existing identifier on title changes and keeps readonly identifiers copyable', async () => {
    const wrapper = await render(FormIdentifierInput, { source: 'Viešų paslaugų katalogas', maxlength: 30, modelValue: 'existing-id' });
    const input = wrapper.get('input');
    await wrapper.setProps({ source: 'Miestų sąrašas' });
    expect(input.element.value).toBe('existing-id');
    const generate = wrapper.get('button[data-input-action="generate"]');
    expect(generate.attributes('type')).toBe('button');
    await generate.trigger('click');
    expect(wrapper.emitted('update:modelValue')).toEqual([['miestu-sarasas']]);
    expect(document.activeElement).toBe(input.element);
    await wrapper.setProps({ readonly: true });
    expect(wrapper.find('[data-input-action="generate"]').exists()).toBe(false);
    expect(wrapper.find('[data-input-action="clear"]').exists()).toBe(false);
    expect(wrapper.get('[data-input-action="copy"]').attributes('disabled')).toBeUndefined();
});

it('shows an empty result on first expansion, closes and can be reopened while focused', async () => {
    const wrapper = await render(FormCombobox, { options: [], emptyMessage: 'Nothing here' });
    const input = wrapper.get('[role=combobox]');
    await wrapper.get('[data-input-action=expand]').trigger('click');
    expect(wrapper.get('[role=status]').text()).toBe('Nothing here');
    expect(input.attributes('aria-expanded')).toBe('true');
    await wrapper.get('[data-input-action=collapse]').trigger('click');
    expect(input.attributes('aria-expanded')).toBe('false');
    await input.trigger('click');
    await wrapper.setProps({ options: [{ value: 1, label: 'Vilnius' }] });
    expect(input.attributes('aria-activedescendant')).toBeUndefined();
    await input.trigger('keydown', { key: 'ArrowDown' });
    expect(input.attributes('aria-activedescendant')).toBe(wrapper.get('[role=option]').attributes('id'));
    await input.trigger('keydown', { key: 'Escape' });
    expect(input.attributes('aria-expanded')).toBe('false');
});
