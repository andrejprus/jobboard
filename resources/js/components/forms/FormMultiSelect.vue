<script setup>
import { computed } from 'vue';
import { fieldProps, optionList, useFormControl } from './formContext';

defineOptions({ inheritAttrs: false });
const props = defineProps({ ...fieldProps, options: { type: Array, default: () => [] }, size: { type: Number, default: 5 } });
const model = defineModel({ type: Array, default: () => [] });
const control = useFormControl(props);
const { locked, readonly, unavailable, name } = control;
const items = computed(() => optionList(props.options));
</script>

<template>
    <select v-model="model" v-bind="{ ...$attrs, ...control.attributes($attrs) }" :disabled="locked" :size="size" multiple class="form-control">
        <slot name="options">
            <option v-for="(option, index) in items" :key="index" :value="option.value" :disabled="option.disabled">{{ option.label }}</option>
        </slot>
    </select>
    <template v-if="readonly && !unavailable && name">
        <input v-for="(value, index) in model" :key="index" type="hidden" :name="name" :value="value">
    </template>
</template>
