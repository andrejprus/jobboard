<script setup>
import { computed } from 'vue';
import UiIcon from '../icons/UiIcon.vue';
import { fieldIcon } from './fieldIcons';
import { fieldProps, useFormControl } from './formContext';

defineOptions({ inheritAttrs: false });
const props = defineProps({
    ...fieldProps,
    label: String,
    value: { default: undefined },
    trueValue: { default: true },
    falseValue: { default: false },
    indeterminate: Boolean,
    switch: Boolean,
});
const model = defineModel({ default: false });
const control = useFormControl(props);
const { readonly, locked } = control;
const option = computed(() => props.value ?? props.trueValue);
const checked = computed(() => Array.isArray(model.value) ? model.value.includes(option.value) : Object.is(model.value, props.trueValue));

function change(event) {
    if (locked.value) {
        event.target.checked = checked.value;
        return;
    }
    const selected = event.target.checked;
    model.value = Array.isArray(model.value)
        ? (selected ? [...new Set([...model.value, option.value])] : model.value.filter((value) => !Object.is(value, option.value)))
        : (selected ? props.trueValue : props.falseValue);
}
</script>

<template>
    <label class="form-choice form-label">
        <input v-bind="{ ...$attrs, ...control.attributes($attrs) }" type="checkbox" class="form-choice-input"
            :class="{ 'form-toggle': $props.switch }" :role="$props.switch ? 'switch' : undefined"
            :checked="checked" :aria-checked="indeterminate && !$props.switch ? 'mixed' : undefined"
            :indeterminate.prop="indeterminate && !$props.switch" :aria-readonly="readonly || undefined"
            :value="value ?? (trueValue === true ? 'on' : trueValue)"
            @click="readonly && $event.preventDefault()" @change="change">
        <UiIcon v-if="label || $slots.default || !control.labelId?.value" :name="icon ?? fieldIcon(control.name.value, 'confirm')" decorative />
        <span v-if="label || $slots.default"><slot>{{ label }}</slot></span>
    </label>
</template>
