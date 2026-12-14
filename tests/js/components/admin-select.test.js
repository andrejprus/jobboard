import { flushPromises, mount } from '@vue/test-utils';
import { createPinia } from 'pinia';
import { defineComponent, h, nextTick, ref } from 'vue';
import { describe, expect, it, vi } from 'vitest';
import { FormCombobox, FormField, FormSelect } from '@/components/forms';
import FormSelectSearch from '@/components/forms/FormSelectSearch.vue';
import { selectSearchKey } from '@/components/forms/formContext';

function fixture({ initial = 1, props = {}, slots = {}, admin = true } = {}) {
    const value = ref(initial);
    const disabled = ref(false);
    const change = vi.fn();
    const wrapper = mount(defineComponent({
        setup: () => () => h('form', [
            h(FormField, { name: 'role', label: 'Role', disabled: disabled.value }, () => h(FormSelect, {
                options: [{ value: 1, label: 'Editor' }, { value: 2, label: 'Moderator' }, { value: false, label: 'Off' }],
                ...props, modelValue: value.value, 'onUpdate:modelValue': data => { value.value = data; }, onChange: change,
            }, slots)),
            h('button', { type: 'submit' }, 'Save'),
        ]),
    }), { attachTo: document.body, global: { plugins: [createPinia()], provide: admin ? { [selectSearchKey]: FormSelectSearch } : {} } });
    const select = wrapper.get('select');
    const query = () => wrapper.get('input[role="combobox"]');
    const entries = () => wrapper.findAll('[role="option"]');
    return { wrapper, value, disabled, change, select, query, entries };
}

describe('searchable administrator selects', () => {
    it('uses the field icon for existing administrative autocomplete choices', async () => {
        const wrapper = mount(FormCombobox, {
            props: { icon: 'email', options: ['Product', 'Customer support'] },
            global: { plugins: [createPinia()], provide: { [selectSearchKey]: FormSelectSearch } },
        });
        await wrapper.get('input').setValue('support');
        expect(wrapper.findAll('[role="option"]')).toHaveLength(1);
        expect(wrapper.get('[role="option"] .lucide-mail').attributes('aria-hidden')).toBe('true');
    });

    it('opens from the native field, filters names and commits only a typed selection once', async () => {
        const { wrapper, value, change, select, query, entries } = fixture();
        expect(wrapper.find('.form-select-search').exists()).toBe(false);
        expect(wrapper.get('label').attributes('for')).toBe(select.attributes('id'));
        await select.trigger('click');
        await flushPromises();
        expect(document.activeElement).toBe(query().element);
        expect(query().element.value).toBe('');
        expect(query().attributes('aria-autocomplete')).toBe('list');
        expect(select.attributes('aria-controls')).toBe(wrapper.get('[role="listbox"]').attributes('id'));
        expect(entries()).toHaveLength(3);
        expect(entries().every(option => option.find('svg').exists())).toBe(true);
        await query().setValue('mod');
        expect(entries().map(option => option.text())).toEqual(['Moderator']);
        expect(value.value).toBe(1);
        expect([...new FormData(wrapper.element)]).toEqual([['role', '1']]);
        await query().trigger('keydown', { key: 'Enter' });
        expect(value.value).toBe(2);
        expect(change).toHaveBeenCalledOnce();
        expect(select.attributes('aria-expanded')).toBe('false');
        expect(document.activeElement).toBe(select.element);
        expect([...new FormData(wrapper.element)]).toEqual([['role', '2']]);
        await select.trigger('keydown', { key: 'o' });
        await flushPromises();
        expect(query().element.value).toBe('o');
        await entries().at(-1).trigger('click');
        expect(value.value).toBe(false);
        expect(change).toHaveBeenCalledTimes(2);
    });

    it('handles grouped slot options, skips disabled rows and dismisses without changing on Escape', async () => {
        const { value, select, query, entries, change } = fixture({
            initial: '',
            slots: { options: () => [
                h('option', { value: '' }, 'None'),
                h('optgroup', { disabled: true, label: 'Restricted' }, [h('option', { value: 'admin' }, 'Administrator')]),
                h('option', { value: 'notify' }, 'Send notification'),
            ] },
        });
        await select.trigger('keydown', { key: 'Enter' });
        await flushPromises();
        expect(entries()[1].attributes('aria-disabled')).toBe('true');
        await entries()[1].trigger('click');
        expect(value.value).toBe('');
        await query().setValue('unknown');
        expect(entries()).toHaveLength(0);
        await query().trigger('keydown', { key: 'Escape' });
        expect(change).not.toHaveBeenCalled();
        expect(document.activeElement).toBe(select.element);
        await select.trigger('keydown', { key: 'ArrowDown' });
        await flushPromises();
        expect(query().attributes('aria-activedescendant')).toBe(entries()[2].attributes('id'));
        await query().trigger('keydown', { key: 'Enter' });
        expect(value.value).toBe('notify');
        expect(change).toHaveBeenCalledOnce();
    });

    it('preserves flags, required placeholders, disabled transitions and null clearing', async () => {
        const props = { flagKind: 'language', placeholder: 'Any language', emptyValue: null,
            options: [{ value: 1, label: 'English', code: 'en' }, { value: 2, label: 'Deutsch', code: 'de' }] };
        const { wrapper, disabled, value, select, entries } = fixture({ props });
        await select.trigger('click');
        await flushPromises();
        expect(entries()[1].get('img').attributes('src')).toMatch(/\/gb\.svg$/u);
        await entries()[0].trigger('click');
        expect(value.value).toBeNull();
        await select.setValue('2');
        expect(value.value).toBe(2);
        await select.trigger('click');
        disabled.value = true;
        await nextTick();
        expect(wrapper.find('.form-select-search').exists()).toBe(false);
        expect([...new FormData(wrapper.element)]).toEqual([]);
        disabled.value = false;
        await vi.dynamicImportSettled();
        await wrapper.get('.form-clear-button').trigger('click');
        expect(value.value).toBeNull();
        const required = fixture({ props: { ...props, required: true } });
        await required.select.trigger('click');
        await flushPromises();
        expect(required.entries()[0].attributes('aria-disabled')).toBe('true');
        expect(required.wrapper.find('.form-clear-button').exists()).toBe(false);
    });

    it('keeps native selects outside the administrator workspace and respects readonly fields', async () => {
        for (const input of [{ admin: false }, { props: { readonly: true } }]) {
            const { select, wrapper } = fixture(input);
            await select.trigger('click');
            expect(wrapper.find('.form-select-search').exists()).toBe(false);
            expect([...new FormData(wrapper.element)]).toEqual([['role', '1']]);
        }
    });

    it('discards an unfinished search on outside pointer down and reflects new labels on reopening', async () => {
        const options = ref([{ value: 1, label: 'Editor' }, { value: 2, label: 'Moderator' }]);
        const { wrapper, value, select, query, entries } = fixture({ props: { options: options.value } });
        await select.trigger('click');
        await query().setValue('Mod');
        await wrapper.get('button[type="submit"]').trigger('pointerdown');
        expect(wrapper.find('.form-select-search').exists()).toBe(false);
        expect(value.value).toBe(1);
        options.value[0].label = 'Redaktorius';
        await select.trigger('click');
        await flushPromises();
        expect(query().element.value).toBe('');
        expect(entries()[0].text()).toBe('Redaktorius');
    });
});
