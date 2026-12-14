import { describe, expect, it } from 'vitest';
import { defineComponent, h, nextTick, ref } from 'vue';
import { FieldControl, FieldDescription, FieldError, FieldLabel, FieldRoot } from 'reka-ui';
import { FormField, FormInput, FormTextarea } from '@/components/forms';
import { mountPage } from './helpers';

async function render(component = FormInput) {
    const id = ref('note');
    const error = ref([]);
    const value = ref('start');
    const disabled = ref(false);
    const { wrapper } = await mountPage(defineComponent({
        setup: () => () => h(FormField, {
            id: id.value, label: 'Note', name: 'note', description: 'For the team', error: error.value, disabled: disabled.value, required: true,
        }, ({ validity }) => [
            h('span', { id: 'help', 'data-validity': String(validity?.valid) }, 'Optional detail'),
            h(component, {
                modelValue: value.value, 'onUpdate:modelValue': v => { value.value = v; },
                'aria-describedby': 'help help',
            }),
        ]),
    }), { attachTo: document.body });
    return { wrapper, id, error, disabled, value };
}

describe('Reka field integration', () => {
    it.each([FormInput, FormTextarea])('associates the label and current messages without duplicating consumer ids (%#)', async component => {
        const { wrapper, id, error, disabled } = await render(component);
        for (const part of [FieldRoot, FieldControl, FieldLabel, FieldDescription]) expect(wrapper.findComponent(part).exists()).toBe(true);
        const field = wrapper.get('.form-field');
        expect(field.attributes('id')).toBeUndefined();
        const input = wrapper.get('#note');
        expect(wrapper.get('label').element.control).toBe(input.element);
        expect(input.attributes('name')).toBe('note');
        expect(input.attributes('aria-describedby')).toBe('note-description help');
        expect(field.attributes()).not.toHaveProperty('data-invalid');
        error.value = ['Already used', 'Already used', 'Choose another'];
        await nextTick();
        expect(wrapper.findComponent(FieldError).exists()).toBe(true);
        expect(field.attributes()).toHaveProperty('data-invalid');
        expect(wrapper.get('#help').attributes('data-validity')).toBe('false');
        expect(wrapper.get('#note-error').findAll('li')).toHaveLength(2);
        expect(input.attributes('aria-describedby')).toBe('note-description note-error help');
        disabled.value = true;
        id.value = 'new-note';
        await nextTick();
        expect(input.element.disabled).toBe(true);
        expect(wrapper.get('label').element.control).toBe(input.element);
        expect(input.attributes('aria-errormessage')).toBe('new-note-error');
        expect(input.attributes('aria-describedby')).toBe('new-note-description new-note-error help');
        expect(wrapper.get('#new-note-error').attributes('role')).toBe('alert');
        expect(wrapper.find('#note-description').exists()).toBe(false);
        error.value = [];
        await nextTick();
        expect(input.attributes('aria-errormessage')).toBeUndefined();
        expect(input.attributes('aria-describedby')).toBe('new-note-description help');
        expect(wrapper.find('[role=alert]').exists()).toBe(false);
        wrapper.unmount();
    });

    it('tracks interaction without an early required error and reflects clearing and reverting', async () => {
        const { wrapper } = await render();
        const input = wrapper.get('#note');
        const field = wrapper.get('.form-field');
        expect(field.attributes()).toHaveProperty('data-filled');
        input.element.focus();
        await nextTick();
        expect(field.attributes()).toHaveProperty('data-focused');
        expect(field.attributes()).not.toHaveProperty('data-touched');
        expect(wrapper.find('.form-error').exists()).toBe(false);
        await wrapper.get('.form-clear-button').trigger('click');
        await nextTick();
        expect(field.attributes()).not.toHaveProperty('data-filled');
        expect(field.attributes()).toHaveProperty('data-dirty');
        await input.setValue('start');
        input.element.blur();
        await nextTick();
        expect(field.attributes()).toHaveProperty('data-touched');
        expect(field.attributes()).not.toHaveProperty('data-dirty');
        expect(field.attributes()).not.toHaveProperty('data-focused');
        wrapper.unmount();
    });
});
