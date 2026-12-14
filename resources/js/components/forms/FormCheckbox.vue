<script setup lang="ts" generic="T extends boolean | number | string | (string | number | boolean)[]">
import type { IconName } from '../icons/registry';
import type { PropType } from 'vue';
import { computed } from 'vue';
import { CheckboxRoot, Label, SwitchRoot } from 'reka-ui';
import UiIcon from '../icons/UiIcon.vue';
import { fieldIcon } from './fieldIcons';
import { fieldProps, useFormControl } from './formContext';

defineOptions({ inheritAttrs: false });
const props = defineProps({
    ...fieldProps,
    icon: String as PropType<IconName>,
    label: String,
    value: { type: [String, Number, Boolean], default: undefined },
    trueValue: { default: true },
    falseValue: { default: false },
    indeterminate: Boolean,
    switch: Boolean,
});
const model = defineModel<T>({ default: () => false as T });
const control = useFormControl(props);
const { readonly, locked, required, unavailable } = control;
const option = computed(() => props.value ?? props.trueValue);
const checked = computed(() => Array.isArray(model.value) ? model.value.includes(option.value) : Object.is(model.value, props.trueValue));
const mixed = computed(() => props.indeterminate && !props.switch);

// Only the native input owns the submitted name and commits a change, including autofill.
function change(event: Event) {
    const input = event.target as HTMLInputElement;
    if (locked.value) {
        input.checked = checked.value;
        return;
    }
    const selected = input.checked;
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
    <Label class="form-choice form-label">
        <component :is="$props.switch ? SwitchRoot : CheckboxRoot" as-child
            :model-value="mixed ? 'indeterminate' : checked" :disabled="unavailable" :required="required">
            <input v-bind="{ ...$attrs, ...control.attributes($attrs) }" type="checkbox" class="form-choice-input"
                :class="{ 'form-toggle': $props.switch }" :checked="checked"
                :indeterminate.prop="mixed" :aria-readonly="readonly || undefined"
                :value="value ?? (trueValue === true ? 'on' : trueValue)"
                @click="readonly && $event.preventDefault()" @change="change" @keydown.enter="enter">
        </component>
        <UiIcon v-if="label || $slots.default || !control.labelId?.value" :name="icon ?? fieldIcon(control.name.value, 'confirm')" decorative />
        <span v-if="label || $slots.default"><slot>{{ label }}</slot></span>
    </Label>
</template>
