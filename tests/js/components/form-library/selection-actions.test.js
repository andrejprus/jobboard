import { flushPromises, mount } from '@vue/test-utils';
import { createPinia } from 'pinia';
import { defineComponent, h, ref } from 'vue';
import { expect, it, vi } from 'vitest';
import { searchSkills } from '@/api/skills';
import { FormMultiSelect, FormSkillsSelect, FormTagInput } from '@/components/forms';

vi.mock('@/api/skills', () => ({ searchSkills: vi.fn() }));

function field(Component, initial, attributes = {}, slots = {}) {
    const value = ref(initial);
    const props = ref(attributes);
    const submit = vi.fn();
    const wrapper = mount(defineComponent({
        setup: () => () => h('form', { onSubmit: submit }, h(Component, {
            name: 'selections[]', ...props.value,
            modelValue: value.value, 'onUpdate:modelValue': (update) => { value.value = update; },
        }, slots)),
    }), { attachTo: document.body, global: { plugins: [createPinia()] } });
    return { wrapper, value, props, submit, entries: () => new FormData(wrapper.element).getAll('selections[]') };
}

it('keeps native multiple selection values and slot labels, and clears all or removes one choice without submitting', async () => {
    const { wrapper, value, entries, submit } = field(FormMultiSelect, [7, 9], {}, {
        options: () => [h('option', { value: 7 }, 'Developer'), h('option', { value: 9 }, 'Researcher')],
    });
    const select = wrapper.get('select');
    expect(entries()).toEqual(['7', '9']);
    await wrapper.get('button[aria-label="Remove Developer"]').trigger('click');
    expect(value.value).toEqual([9]);
    expect(entries()).toEqual(['9']);
    expect(document.activeElement).toBe(select.element);

    await select.setValue(['7', '9']);
    expect(value.value).toEqual([7, 9]);
    await wrapper.get('button[data-input-action="clear"]').trigger('click');
    expect(value.value).toEqual([]);
    expect(wrapper.find('button[data-input-action="clear"]').exists()).toBe(false);
    expect(document.activeElement).toBe(select.element);
    expect(submit).not.toHaveBeenCalled();
});

it('collapses tags without dropping submitted values and provides labeled add and clear actions', async () => {
    const { wrapper, value, entries, submit } = field(FormTagInput, ['Vue', 'CSS', 'Laravel', 'SQLite']);
    expect(wrapper.findAll('button[data-input-action="remove"]')).toHaveLength(3);
    expect(entries()).toEqual(['Vue', 'CSS', 'Laravel', 'SQLite']);
    const disclosure = wrapper.get('button[aria-expanded="false"]');
    await disclosure.trigger('click');
    expect(disclosure.attributes('aria-expanded')).toBe('true');
    await wrapper.get('button[aria-label="Remove SQLite"]').trigger('click');
    expect(entries()).toEqual(['Vue', 'CSS', 'Laravel']);

    const input = wrapper.get('input[type="text"]');
    await input.setValue('PHP');
    await wrapper.get('button[data-input-action="add"]').trigger('click');
    expect(entries()).toEqual(['Vue', 'CSS', 'Laravel', 'PHP']);
    expect(document.activeElement).toBe(input.element);
    await input.setValue('typed draft');
    await wrapper.get('button[data-input-action="clear"][aria-label="Clear field"]').trigger('click');
    expect(value.value).toEqual(['Vue', 'CSS', 'Laravel', 'PHP']);
    const clearAll = wrapper.get('button[data-input-action="clear"]');
    expect(clearAll.attributes('aria-label')).not.toBe('Clear field');
    await clearAll.trigger('click');
    expect(entries()).toEqual([]);
    expect(submit).not.toHaveBeenCalled();
});

it('lets a failed skill search retry and cancels an outstanding request on readonly', async () => {
    let pendingSignal;
    searchSkills.mockRejectedValueOnce(new Error('Offline')).mockImplementationOnce((_query, _locale, signal) => {
        pendingSignal = signal;
        return new Promise(() => {});
    });
    const { wrapper, props } = field(FormSkillsSelect, [], { debounce: 0 });
    const input = wrapper.get('[role="combobox"]');
    await input.setValue('Vue');
    await vi.waitFor(() => expect(wrapper.find('button[data-input-action="refresh"]').exists()).toBe(true));

    await wrapper.get('button[data-input-action="refresh"]').trigger('click');
    expect(document.activeElement).toBe(input.element);
    await vi.waitFor(() => expect(pendingSignal).toBeDefined());
    expect(searchSkills.mock.calls.map(([query]) => query)).toEqual(['Vue', 'Vue']);
    expect(input.attributes('aria-busy')).toBe('true');
    props.value = { ...props.value, readonly: true };
    await flushPromises();
    expect(pendingSignal.aborted).toBe(true);
    expect(input.attributes('aria-busy')).toBeUndefined();
    expect(wrapper.find('button[data-input-action="refresh"]').exists()).toBe(false);
});
