<script setup>
import { useLanguageStore } from '@/stores/language';
import { computed } from 'vue';
import FormCurrencyInput from './FormCurrencyInput.vue';
import FormRangeFields from './FormRangeFields.vue';
import { fieldProps } from './formContext';

defineOptions({ inheritAttrs: false });
const { text: t } = useLanguageStore();
const props = defineProps({
    ...fieldProps,
    label: String,
    currency: { type: String, default: 'EUR' },
    lowerLabel: String,
    upperLabel: String,
    lowerName: String,
    upperName: String,
    min: { type: Number, default: 0 },
    max: Number,
});
const model = defineModel({ type: Object, default: () => ({ min: null, max: null }) });
const maxLower = computed(() => props.max == null ? model.value?.max : Math.min(props.max, model.value?.max ?? props.max));
const minUpper = computed(() => Math.max(props.min, model.value?.min ?? props.min));
const bounds = computed(() => [
    { key: 'min', label: props.lowerLabel ?? t('components.salaryRange.minimum'), name: props.lowerName, min: props.min, max: maxLower.value ?? undefined },
    { key: 'max', label: props.upperLabel ?? t('components.salaryRange.maximum'), name: props.upperName, min: minUpper.value, max: props.max },
]);
</script>

<template>
    <FormRangeFields v-bind="$props" v-model="model" :bounds="bounds" :input="FormCurrencyInput" :input-attrs="{ ...$attrs, currency }"
        legend-icon="salary" field-icon="currency" />
</template>
