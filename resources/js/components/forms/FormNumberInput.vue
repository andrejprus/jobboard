<script setup>
import FormInput from './FormInput.vue';

defineOptions({ inheritAttrs: false });
const model = defineModel();
</script>

<template>
    <FormInput v-model="model" step="any" inputmode="decimal" v-bind="$attrs" type="number">
        <template v-if="$slots.prefix" #prefix><slot name="prefix" /></template>
        <template v-if="$slots.suffix" #suffix><slot name="suffix" /></template>
    </FormInput>
</template>
