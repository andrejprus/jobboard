<script setup>
import UiIcon from '@/components/icons/UiIcon.vue';
import { useLanguageStore } from '@/stores/language';
import { computed } from 'vue';
import FormCurrencyInput from './FormCurrencyInput.vue';
import { fieldProps, useFormControl } from './formContext';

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
const control = useFormControl(props);
const { id, name, unavailable, readonly, loading, invalid, required } = control;
const upperId = computed(() => `${id.value}-max`);
const maxLower = computed(() => props.max == null ? model.value?.max : Math.min(props.max, model.value?.max ?? props.max));
const minUpper = computed(() => Math.max(props.min, model.value?.min ?? props.min));

function update(key, value) {
    model.value = { ...model.value, [key]: value };
}
</script>

<template>
    <fieldset class="form-stack" :aria-labelledby="label ? undefined : control.labelId?.value">
        <legend v-if="label" class="form-legend"><UiIcon name="salary" class="me-1" decorative /> {{ label }}</legend>
        <div class="form-grid">
            <div class="form-stack">
                <label :for="id" class="form-label"><UiIcon name="currency" class="me-1" decorative /> {{ lowerLabel ?? t('components.salaryRange.minimum') }}</label>
                <FormCurrencyInput v-bind="$attrs" :id="id" :name="lowerName || (name ? `${name}[min]` : undefined)"
                    :model-value="model?.min" :currency="currency" :min="min" :max="maxLower ?? undefined"
                    :disabled="unavailable" :readonly="readonly" :loading="loading" :invalid="invalid"
                    :required="required" @update:model-value="update('min', $event)" />
            </div>
            <div class="form-stack">
                <label :for="upperId" class="form-label"><UiIcon name="currency" class="me-1" decorative /> {{ upperLabel ?? t('components.salaryRange.maximum') }}</label>
                <FormCurrencyInput v-bind="$attrs" :id="upperId" :name="upperName || (name ? `${name}[max]` : undefined)"
                    :model-value="model?.max" :currency="currency" :min="minUpper" :max="max" :disabled="unavailable"
                    :readonly="readonly" :loading="loading" :invalid="invalid" :required="required" @update:model-value="update('max', $event)" />
            </div>
        </div>
    </fieldset>
</template>
