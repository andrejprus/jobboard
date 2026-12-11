<script setup>
import FormInput from './FormInput.vue';
import FormNumberInput from './FormNumberInput.vue';
defineOptions({ inheritAttrs: false });
defineProps({
    currency: { type: String, default: 'EUR' },
    step: { type: [String, Number], default: '0.01' },
    decimalText: Boolean,
});
const model = defineModel();
</script>

<template>
    <component :is="decimalText ? FormInput : FormNumberInput" v-model.trim="model" v-bind="$attrs"
        inputmode="decimal" :step="decimalText ? undefined : step">
        <template v-if="currency || $slots.currency" #suffix><slot name="currency"><bdi>{{ currency }}</bdi></slot></template>
    </component>
</template>
