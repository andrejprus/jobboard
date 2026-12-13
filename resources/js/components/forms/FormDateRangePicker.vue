<script setup>
import { useLanguageStore } from '@/stores/language';
import { computed } from 'vue';
import FormDatePicker from './FormDatePicker.vue';
import FormRangeFields from './FormRangeFields.vue';
import { fieldProps } from './formContext';

defineOptions({ inheritAttrs: false });
const { text: t } = useLanguageStore();
const props = defineProps({
    ...fieldProps,
    label: String,
    startLabel: String,
    endLabel: String,
    startName: String,
    endName: String,
    min: String,
    max: String,
});
const model = defineModel({ type: Object, default: () => ({ start: '', end: '' }) });
const maxStart = computed(() => [props.max, model.value?.end].filter(Boolean).sort()[0]);
const minEnd = computed(() => [props.min, model.value?.start].filter(Boolean).sort().at(-1));
const bounds = computed(() => [
    { key: 'start', label: props.startLabel ?? t('components.dateRange.start'), name: props.startName, min: props.min, max: maxStart.value },
    { key: 'end', label: props.endLabel ?? t('components.dateRange.end'), name: props.endName, min: minEnd.value, max: props.max },
]);
</script>

<template>
    <FormRangeFields v-bind="$props" v-model="model" :bounds="bounds" :input="FormDatePicker" :input-attrs="{ ...$attrs }"
        legend-icon="calendar" field-icon="calendar" />
</template>
