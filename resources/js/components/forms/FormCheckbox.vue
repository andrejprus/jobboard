<script setup lang="ts" generic="T extends boolean | number | string | (string | number | boolean)[]">
import type { IconName } from '../icons/registry';
import type { HTMLAttributes, PropType, Ref } from 'vue';
import { computed, inject, useTemplateRef, watchEffect } from 'vue';
import { CheckboxRoot, FieldRoot, injectFieldRootContext, Label, SwitchRoot } from 'reka-ui';
import UiIcon from '../icons/UiIcon.vue';
import { fieldIcon } from './fieldIcons';
import { checkboxGroupKey, fieldProps, formFieldKey, useCompositeField, useFormControl } from './formContext';

defineOptions({ inheritAttrs: false });
const props = defineProps({
    ...fieldProps,
    icon: String as PropType<IconName>,
    label: String,
    value: { type: [String, Number, Boolean], default: undefined },
    trueValue: { default: true },
    falseValue: { default: false },
    indeterminate: Boolean,
    parent: Boolean,
    switch: Boolean,
});
const model = defineModel<T>({ default: () => false as T });
const control = useFormControl(props);
const group = inject(checkboxGroupKey, null);
const { id, required } = control;
const field = inject<{ id: Ref<string> } | null>(formFieldKey, null);
const root = injectFieldRootContext(null);
// A dialog's auxiliary checkbox must never register as the enclosing field's primary control.
const isolated = computed(() => root && !group && !props.switch && field?.id.value !== id.value);
const unavailable = computed(() => control.unavailable.value || !!group?.unavailable.value);
const readonly = computed(() => control.readonly.value || !!group?.readonly.value);
const locked = computed(() => unavailable.value || readonly.value);
if (group && !props.parent) {
    const token = Symbol();
    watchEffect(onCleanup => {
        if (!control.locked.value) return;
        group.excluded.set(token, props.value);
        onCleanup(() => group.excluded.delete(token));
    });
}

const attributes = (attrs: Record<string, unknown> & Pick<HTMLAttributes, 'aria-label' | 'aria-required'>) => ({
    ...attrs, ...(group ?? control).attributes(attrs), id: id.value,
    name: props.parent ? undefined : control.name.value ?? group?.name.value,
    disabled: unavailable.value, readonly: readonly.value, required: required.value,
    // Let native labels stay live across translations. Reka otherwise copies the first label's text.
    'aria-label': attrs['aria-label'],
    // A group requires one selection, not a check on every item.
    'aria-required': required.value || attrs['aria-required'] || undefined,
});
const option = computed(() => props.value ?? props.trueValue);
const checked = computed(() => Array.isArray(model.value) ? model.value.includes(option.value) : Object.is(model.value, props.trueValue));
const mixed = computed(() => props.indeterminate && !props.switch);
const input = useTemplateRef<HTMLInputElement>('input');
defineExpose({ input });
// CheckboxRoot already registers itself with FieldRoot. SwitchRoot does not.
const switchField = props.switch ? useCompositeField(control, () => input.value, () => checked.value || undefined) : null;

// Block the delegated Reka click too, while keeping read-only fields focusable and submittable.
let activating = false;
function protect(event: MouseEvent) {
    activating = Boolean(group) && !locked.value;
    if (locked.value) {
        event.preventDefault();
        event.stopImmediatePropagation();
    }
}

// A native change without a preceding click (such as autofill) still needs to update the model.
function change(event: Event, state: boolean | 'indeterminate') {
    if (activating) {
        activating = false;
        return;
    }
    const input = event.target as HTMLInputElement;
    if (locked.value) {
        input.checked = state === true;
        input.indeterminate = state === 'indeterminate';
        return;
    }
    const selected = mixed.value || input.checked;
    if (group) return group.sync(props.parent ? undefined : props.value, selected);
    model.value = (Array.isArray(model.value)
        ? (selected ? [...new Set([...model.value, option.value])] : model.value.filter((value) => !Object.is(value, option.value)))
        : (selected ? props.trueValue : props.falseValue)) as T;
}

function enter(event: KeyboardEvent) {
    if (props.switch && !locked.value && !event.repeat && !event.isComposing) {
        (event.currentTarget as HTMLInputElement).click();
    }
}
</script>

<template>
    <component :is="isolated ? FieldRoot : Label" as="label" class="form-choice form-label" :class="{ 'form-choice-all': parent }">
        <component :is="$props.switch ? SwitchRoot : CheckboxRoot" as-child v-slot="slot"
            :id="id" v-bind="group ? { parent, value: typeof value === 'boolean' ? undefined : value } : {}"
            :model-value="mixed ? 'indeterminate' : checked" :disabled="unavailable" :required="required">
            <input ref="input" v-bind="attributes($attrs)" type="checkbox" class="form-choice-input"
                :class="{ 'form-toggle': $props.switch }" :checked="'state' in slot ? slot.state === true : slot.checked"
                :indeterminate.prop="'state' in slot && slot.state === 'indeterminate'" :aria-readonly="readonly || undefined"
                :value="value ?? (trueValue === true ? 'on' : trueValue)"
                @focus="switchField?.onFocus()" @blur="switchField?.onBlur()"
                @click.capture="protect" @change="change($event, 'state' in slot ? slot.state : slot.checked)" @keydown.enter="enter">
        </component>
        <UiIcon v-if="label || $slots.default || !control.labelId?.value" :name="icon ?? fieldIcon(control.name.value, 'confirm')" decorative />
        <span v-if="label || $slots.default"><slot>{{ label }}</slot></span>
    </component>
</template>
