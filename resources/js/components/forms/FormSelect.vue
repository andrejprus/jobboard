<script setup>
import { computed } from 'vue';
import { fieldProps, optionList, useFormControl } from './formContext';

defineOptions({ inheritAttrs: false });
const props = defineProps({
    ...fieldProps,
    options: { type: Array, default: () => [] },
    placeholder: String,
    emptyValue: { default: '' },
});
const model = defineModel();
const control = useFormControl(props);
const { locked, readonly, unavailable, required, name } = control;
const items = computed(() => optionList(props.options));
</script>

<template>
    <select v-model="model" v-bind="{ ...$attrs, ...control.attributes($attrs) }" :disabled="locked" class="form-control">
        <option v-if="placeholder" :value="emptyValue" :disabled="required">{{ placeholder }}</option>
        <slot name="options">
            <option v-for="(option, index) in items" :key="index" :value="option.value" :disabled="option.disabled">{{ option.label }}</option>
        </slot>
    </select>
    <input v-if="readonly && !unavailable && name" type="hidden" :name="name" :value="model">
</template>
