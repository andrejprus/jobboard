<script setup>
import FormNumberInput from './FormNumberInput.vue';
defineOptions({ inheritAttrs: false });
defineProps({
    currency: { type: String, default: 'EUR' },
    step: { type: [String, Number], default: '0.01' },
});
const model = defineModel();
</script>

<template>
    <FormNumberInput v-model="model" v-bind="$attrs" :step="step">
        <template #suffix><slot name="currency">{{ currency }}</slot></template>
    </FormNumberInput>
</template>
