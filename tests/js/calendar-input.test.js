import { flushPromises, mount } from '@vue/test-utils';
import { createPinia } from 'pinia';
import { afterEach, expect, it, vi } from 'vitest';
import FormInput from '@/components/forms/FormInput.vue';

let wrapper;
async function render(props) {
    wrapper = mount(FormInput, { props, attachTo: document.body, global: { plugins: [createPinia()] } });
    await vi.dynamicImportSettled();
}
const trigger = () => wrapper.get('[data-input-action="select_date"]');
async function open() {
    await trigger().trigger('click');
    await vi.dynamicImportSettled();
    await flushPromises();
    expect(document.querySelector('dialog[open]')).toBeTruthy();
}
const day = date => document.querySelector('[data-date="' + date + '"]');

afterEach(() => {
    wrapper?.unmount();
});

it('preserves the date input contract and emits exactly one input and change event', async () => {
    const onInput = vi.fn();
    const onChange = vi.fn();
    await render({ type: 'date', modelValue: '2028-02-28', name: 'from', min: '2028-02-27', max: '2028-03-01',
        isDateUnavailable: value => value === '2028-02-27', onInput, onChange });
    await open();
    expect(day('2028-02-26').disabled).toBe(true);
    day('2028-02-27').click();
    await flushPromises();
    expect(onInput).not.toHaveBeenCalled();
    day('2028-02-29').click();
    await flushPromises();
    expect(wrapper.emitted('update:modelValue')).toEqual([['2028-02-29']]);
    expect(onInput).toHaveBeenCalledOnce();
    expect(onChange).toHaveBeenCalledOnce();
    expect(document.querySelector('dialog[open]')).toBeNull();
    expect(document.activeElement).toBe(trigger().element);
});

it('retains the local clock, including seconds, and checks time bounds only on boundary dates', async () => {
    await render({ type: 'datetime-local', step: 1, modelValue: '2026-12-30T09:45:12', max: '2026-12-31T09:45:11' });
    await open();
    day('2026-12-31').click();
    await flushPromises();
    const apply = document.querySelector('[data-calendar-apply]');
    const time = document.querySelector('dialog input[type="time"]');
    expect(time.value).toBe('09:45:12');
    expect(apply.disabled).toBe(true);
    expect(wrapper.emitted('update:modelValue')).toBeUndefined();
    day('2026-12-29').click();
    await flushPromises();
    expect(apply.disabled).toBe(false);
    apply.click();
    await flushPromises();
    expect(wrapper.emitted('update:modelValue')).toEqual([['2026-12-29T09:45:12']]);
});

it('never commits an invented time or lets the calendar edit locked fields', async () => {
    await render({ type: 'datetime-local', min: '2027-01-03T08:30', max: '2027-01-25T18:00' });
    await open();
    day('2027-01-03').click();
    await flushPromises();
    const apply = document.querySelector('[data-calendar-apply]');
    expect(apply.disabled).toBe(true);
    const time = document.querySelector('dialog input[type="time"]');
    time.value = '08:29';
    time.dispatchEvent(new Event('input'));
    await flushPromises();
    expect(apply.disabled).toBe(true);
    time.value = '08:30';
    time.dispatchEvent(new Event('input'));
    await flushPromises();
    expect(apply.disabled).toBe(false);
    await wrapper.setProps({ readonly: true });
    expect(document.querySelector('dialog[open]')).toBeNull();
    expect(wrapper.emitted('update:modelValue')).toBeUndefined();
    expect(wrapper.find('[data-input-action="select_date"]').exists()).toBe(false);
    await wrapper.setProps({ readonly: false, disabled: true });
    expect(wrapper.find('[data-input-action="select_date"]').exists()).toBe(false);
});
