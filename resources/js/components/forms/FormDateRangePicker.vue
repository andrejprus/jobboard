<script setup>
import UiIcon from '@/components/icons/UiIcon.vue';
import { useLanguageStore } from '@/stores/language';
import { computed } from 'vue';
import FormDatePicker from './FormDatePicker.vue';
import { fieldProps, useFormControl } from './formContext';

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
const control = useFormControl(props);
const { id, name, unavailable, readonly, loading, invalid, required } = control;
const endId = computed(() => `${id.value}-end`);
const maxStart = computed(() => [props.max, model.value?.end].filter(Boolean).sort()[0]);
const minEnd = computed(() => [props.min, model.value?.start].filter(Boolean).sort().at(-1));

function update(key, value) {
    model.value = { ...model.value, [key]: value };
}
</script>

<template>
    <fieldset class="form-stack" :aria-labelledby="label ? undefined : control.labelId?.value">
        <legend v-if="label" class="form-legend"><UiIcon name="calendar" class="me-1" decorative /> {{ label }}</legend>
        <div class="form-grid">
            <div class="form-stack">
                <label :for="id" class="form-label"><UiIcon name="calendar" class="me-1" decorative /> {{ startLabel ?? t('components.dateRange.start') }}</label>
                <FormDatePicker v-bind="$attrs" :id="id" :name="startName || (name ? `${name}[start]` : undefined)"
                    :model-value="model?.start" :min="min" :max="maxStart" :disabled="unavailable" :loading="loading" :invalid="invalid"
                    :readonly="readonly" :required="required" @update:model-value="update('start', $event)" />
            </div>
            <div class="form-stack">
                <label :for="endId" class="form-label"><UiIcon name="calendar" class="me-1" decorative /> {{ endLabel ?? t('components.dateRange.end') }}</label>
                <FormDatePicker v-bind="$attrs" :id="endId" :name="endName || (name ? `${name}[end]` : undefined)"
                    :model-value="model?.end" :min="minEnd" :max="max" :disabled="unavailable" :loading="loading" :invalid="invalid"
                    :readonly="readonly" :required="required" @update:model-value="update('end', $event)" />
            </div>
        </div>
    </fieldset>
</template>
