import { mount } from '@vue/test-utils';
import { createPinia } from 'pinia';
import { CheckboxGroupRoot, CheckboxRoot } from 'reka-ui';
import { defineComponent, h, nextTick, ref } from 'vue';
import { describe, expect, it, vi } from 'vitest';
import FormCheckbox from '@/components/forms/FormCheckbox.vue';
import FormCheckboxGroup from '@/components/forms/FormCheckboxGroup.vue';
import FormField from '@/components/forms/FormField.vue';
import { useLanguageStore } from '@/stores/language';
import english from '@/localization/locales/en.json';
import lithuanian from '@/localization/locales/lt.json';

function form(render) {
    const pinia = createPinia();
    const change = vi.fn();
    const wrapper = mount(defineComponent({
        setup: () => () => h('form', { onChange: change }, render()),
    }), { attachTo: document.body, global: { plugins: [pinia] } });
    const entries = () => [...new FormData(wrapper.element)];
    return { wrapper, entries, change, pinia };
}

function group(initial, attributes = {}, withChildren = true) {
    const model = ref(initial);
    const props = ref({
        values: [0, 'remote'], name: 'work[]', label: 'Work modes', icon: 'briefcase',
        id: 'modes', class: 'work-modes', 'data-test': 'select-modes', ...attributes,
    });
    const update = vi.fn((next) => { model.value = next; });
    const children = () => [
        ...props.value.values.map((value) => h(FormCheckbox, {
            key: value, value, label: value === 0 ? 'Office' : 'Remote', icon: 'briefcase',
        })),
        h(FormCheckbox, { value: 'legacy', label: 'Archived', disabled: true, icon: 'briefcase' }),
    ];
    const view = form(() => h(FormCheckboxGroup, {
        ...props.value, modelValue: model.value, 'onUpdate:modelValue': update,
    }, withChildren ? children : undefined));
    const parent = view.wrapper.get('.form-choice-all input[data-checkbox-parent]').element;
    const child = (value) => view.wrapper.get(`input[value="${value}"]`).element;
    return { ...view, model, props, update, parent, child };
}

function expectState(input, checked) {
    expect(input.type).toBe('checkbox');
    expect(input.getAttribute('role')).toBe('checkbox');
    expect(input.checked).toBe(checked === true);
    expect(input.indeterminate).toBe(checked === 'mixed');
    expect(input.getAttribute('aria-checked')).toBe(String(checked));
    expect(input.dataset.state).toBe(checked === 'mixed' ? 'indeterminate' : checked ? 'checked' : 'unchecked');
}

async function activate(element) {
    element.click();
    await nextTick();
}

describe('Reka checkboxes', () => {
    it('keeps standalone choices independent and commits typed true and false values once', async () => {
        const mode = ref('off');
        const email = ref(false);
        const update = vi.fn((value) => { mode.value = value; });
        const { wrapper, entries, change } = form(() => [
            h(FormCheckbox, {
                name: 'mode', icon: 'briefcase', label: 'Office', trueValue: 0, falseValue: 'off',
                modelValue: mode.value, 'onUpdate:modelValue': update,
            }),
            h(FormCheckbox, {
                name: 'email', icon: 'email', label: 'Email', modelValue: email.value,
                'onUpdate:modelValue': (value) => { email.value = value; },
            }),
        ]);
        expect(wrapper.findAllComponents(CheckboxRoot)).toHaveLength(2);
        const office = wrapper.get('input[name=mode]').element;
        const alerts = wrapper.get('input[name=email]').element;
        expectState(office, false);
        expect(entries()).toEqual([]);
        await activate(office.labels[0]);
        expectState(office, true);
        expectState(alerts, false);
        expect(entries()).toEqual([['mode', '0']]);
        await activate(alerts);
        expect(entries()).toEqual([['mode', '0'], ['email', 'on']]);
        await activate(office);
        expect(update.mock.calls).toEqual([[0], ['off']]);
        expect(change).toHaveBeenCalledTimes(3);
        expectState(office, false);
        expect(entries()).toEqual([['email', 'on']]);
    });

    it('reflects child changes in the parent and submits only the enabled choices once', async () => {
        const { wrapper, entries, parent, child, update, change, model } = group([17, 'legacy'], { allLabel: 'Select modes' });
        await nextTick();
        expect(wrapper.findComponent(CheckboxGroupRoot).exists()).toBe(true);
        expect(parent.id).toBe('modes');
        expect(wrapper.get('.work-modes[role=group]').attributes('aria-label')).toBe('Work modes');
        expect(parent.dataset.test).toBe('select-modes');
        expect(parent.hasAttribute('name')).toBe(false);
        expect(parent.labels[0].textContent).toContain('Select modes');
        const office = child(0);
        const remote = child('remote');
        expect(office.labels[0].textContent).toContain('Office');
        expect(parent.getAttribute('aria-controls').split(/\s+/).sort()).toEqual([office.id, remote.id].sort());
        for (const input of [parent, office, remote]) {
            expect(input.labels[0].querySelector('svg.ui-icon[aria-hidden=true]')).not.toBeNull();
            expect(document.getElementById(input.id)).toBe(input);
        }
        expectState(parent, false);
        expectState(child('legacy'), true);
        expect(entries()).toEqual([]);
        await activate(office.labels[0]);
        expectState(parent, 'mixed');
        expect(model.value).toEqual([17, 'legacy', 0]);
        expect(entries()).toEqual([['work[]', '0']]);
        parent.focus();
        await activate(parent);
        expect(document.activeElement).toBe(parent);
        expectState(parent, true);
        expectState(remote, true);
        expect(entries()).toEqual([['work[]', '0'], ['work[]', 'remote']]);
        await activate(office);
        expectState(parent, 'mixed');
        await activate(office);
        expectState(parent, true);
        await activate(parent.labels[0]);
        expectState(parent, false);
        expectState(office, false);
        expectState(remote, false);
        expectState(child('legacy'), true);
        expect(model.value).toEqual([17, 'legacy']);
        expect(entries()).toEqual([]);
        expect(update).toHaveBeenCalledTimes(5);
        expect(change).toHaveBeenCalledTimes(5);
    });

    it('recomputes controlled ids and tri-state after filtering without mutating hidden choices', async () => {
        const { props, parent, child, model, update } = group(['0', 0]);
        await nextTick();
        expectState(parent, 'mixed');
        props.value.values = [0];
        await nextTick();
        expectState(parent, true);
        expect(parent.getAttribute('aria-controls')).toBe(child(0).id);
        await activate(parent);
        expect(model.value).toEqual(['0']);
        expectState(parent, false);
        props.value.values = [];
        await nextTick();
        expect(parent.matches(':disabled')).toBe(true);
        expect(parent.hasAttribute('aria-controls')).toBe(false);
        await activate(parent);
        props.value.values = ['remote', 0];
        model.value = ['remote', 0, '0'];
        await nextTick();
        expectState(parent, true);
        expect(parent.getAttribute('aria-controls').split(/\s+/).sort()).toEqual([child(0).id, child('remote').id].sort());
        expect(update).toHaveBeenCalledOnce();
    });

    it('moves focus by keyboard, skipping disabled choices without toggling or submitting', async () => {
        const { wrapper, parent, child, update } = group([]);
        await nextTick();
        wrapper.get('[role=group]').element.focus();
        expect(document.activeElement).toBe(parent);
        await wrapper.get('input[data-checkbox-parent]').trigger('keydown', { key: 'ArrowDown' });
        expect(document.activeElement).toBe(child(0));
        await wrapper.get('input[value="0"]').trigger('keydown', { key: 'End' });
        expect(document.activeElement).toBe(child('remote'));
        const enter = new KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true });
        document.activeElement.dispatchEvent(enter);
        expect(enter.defaultPrevented).toBe(true);
        expect(update).not.toHaveBeenCalled();
        expectState(parent, false);
    });

    it('synchronizes changes without a preceding click on both child and parent', async () => {
        const { wrapper, parent, model, update } = group([]);
        await wrapper.get('input[value="0"]').setValue(true);
        expect(model.value).toEqual([0]);
        expectState(parent, 'mixed');
        await wrapper.get('input[data-checkbox-parent]').setValue(true);
        expect(model.value).toEqual([0, 'remote']);
        expectState(parent, true);
        await wrapper.get('input[data-checkbox-parent]').setValue(false);
        expect(model.value).toEqual([]);
        expectState(parent, false);
        expect(update).toHaveBeenCalledTimes(3);
    });

    it('inherits the field name, errors and guidance and requires one available choice', async () => {
        const model = ref(['elsewhere']);
        const error = ref('Choose a work mode');
        const { wrapper, entries } = form(() => h(FormField, {
            id: 'modes', name: 'work[]', label: 'Work modes', required: true,
            error: error.value, description: 'Select at least one mode',
        }, () => h(FormCheckboxGroup, {
            modelValue: model.value, 'onUpdate:modelValue': (value) => { model.value = value; }, values: [0, 1],
        }, () => [
            h(FormCheckbox, { value: 0, label: 'Office', icon: 'briefcase' }),
            h(FormCheckbox, { value: 1, label: 'Remote', icon: 'briefcase' }),
        ])));
        const parent = wrapper.get('input[data-checkbox-parent]').element;
        const office = wrapper.get('input[value="0"]').element;
        const label = wrapper.get('label[for]').element;
        expect(label.control).toBe(parent);
        expect(wrapper.get('[role=group]').attributes('aria-labelledby')).toBe(label.id);
        expect(office.id).not.toBe(parent.id);
        expect(office.getAttribute('aria-describedby').split(' ')).toEqual(['modes-description', 'modes-error']);
        expect(office.getAttribute('aria-invalid')).toBe('true');
        expect(wrapper.element.checkValidity()).toBe(false);
        error.value = undefined;
        await activate(office);
        expectState(parent, 'mixed');
        expect(wrapper.element.checkValidity()).toBe(true);
        expect(entries()).toEqual([['work[]', '0']]);
        expect(office.getAttribute('aria-describedby')).toBe('modes-description');
        expect(office.hasAttribute('aria-invalid')).toBe(false);
        await activate(office);
        expect(wrapper.element.checkValidity()).toBe(false);
    });

    it('keeps readonly values in native form data and omits disabled and loading values', async () => {
        const { parent, child, props, model, entries, update, change } = group([0], { readonly: true });
        await nextTick();
        for (const input of [parent, child(0), child('remote')]) {
            expect(input.getAttribute('aria-readonly')).toBe('true');
            await activate(input);
        }
        expectState(parent, 'mixed');
        expectState(child(0), true);
        expectState(child('remote'), false);
        expect(entries()).toEqual([['work[]', '0']]);
        props.value.readonly = false;
        for (const lock of ['disabled', 'loading']) {
            props.value[lock] = true;
            await nextTick();
            for (const input of [parent, child(0), child('remote')]) {
                expect(input.matches(':disabled')).toBe(true);
                await activate(input);
            }
            expect(entries()).toEqual([]);
            props.value[lock] = false;
            await nextTick();
            expect(entries()).toEqual([['work[]', '0']]);
        }
        expect(model.value).toEqual([0]);
        expect(update).not.toHaveBeenCalled();
        expect(change).not.toHaveBeenCalled();
    });

    it('restores a readonly selection if the browser sends a native change', async () => {
        const { wrapper, parent, child, entries, update } = group([0], { readonly: true });
        await wrapper.get('input[value="0"]').setValue(false);
        expectState(child(0), true);
        expectState(parent, 'mixed');
        expect(update).not.toHaveBeenCalled();
        expect(entries()).toEqual([['work[]', '0']]);
    });

    it('recomputes the selectable set when a child becomes disabled or read-only', async () => {
        const flags = ref({ disabled: true, readonly: true });
        const model = ref(['archived']);
        const { wrapper, entries } = form(() => h(FormCheckboxGroup, {
            name: 'scope', values: ['archived', 'fixed', 'edit'], modelValue: model.value,
            'onUpdate:modelValue': value => { model.value = value; },
        }, () => [
            h(FormCheckbox, { value: 'archived', label: 'Archived', disabled: flags.value.disabled }),
            h(FormCheckbox, { value: 'fixed', label: 'Fixed', readonly: flags.value.readonly }),
            h(FormCheckbox, { value: 'edit', label: 'Edit' }),
        ]));
        await nextTick();
        const parent = wrapper.get('input[data-checkbox-parent]').element;
        expectState(parent, false);
        await activate(parent);
        expectState(parent, true);
        expect(model.value).toEqual(['archived', 'edit']);
        expect(entries()).toEqual([['scope', 'edit']]);
        flags.value.readonly = false;
        await nextTick();
        expectState(parent, 'mixed');
        await activate(parent);
        expectState(parent, true);
        await activate(parent);
        expect(model.value).toEqual(['archived']);
        flags.value.disabled = false;
        await nextTick();
        expectState(parent, 'mixed');
    });

    it('supports an external list and relabels the parent in place when the language changes', async ({ onTestFinished }) => {
        const { pinia, wrapper, parent, model, entries } = group([0], {}, false);
        const key = 'components.selection.all';
        const language = useLanguageStore(pinia);
        const prime = (code, messages) => language.prime({
            languages: [{ code }],
            translations: { locale: code, groups: ['components'], entries: { [key]: messages[key] } },
        });
        onTestFinished(() => prime('en', english));
        expect(wrapper.findAll('input[type=checkbox]')).toHaveLength(1);
        expect(parent.labels[0].textContent).toContain(english[key]);
        expect(parent.tabIndex).toBe(0);
        expectState(parent, 'mixed');
        parent.focus();
        prime('lt', lithuanian);
        await nextTick();
        expect(parent.labels[0].textContent).toContain(lithuanian[key]);
        expect(document.activeElement).toBe(parent);
        await activate(parent);
        expectState(parent, true);
        expect(model.value).toEqual([0, 'remote']);
        expect(entries()).toEqual([]);
    });
});
