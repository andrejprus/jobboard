<script setup>
import { fieldIcon } from '@/components/forms/fieldIcons';
import { useId } from 'vue';
import FormAutocomplete from '@/components/forms/FormAutocomplete.vue';
import { FormCheckbox, FormField, FormFileUpload, FormInput, FormMultiSelect, FormSelect, FormTextarea } from '@/components/forms';
import { useFieldValidation } from '@/components/forms/validationErrors';
import { useLanguageStore } from '@/stores/language';

const props = defineProps({
    modelValue: { type: Object, required: true },
    fields: { type: Array, required: true },
    errors: { type: Object, default: () => ({}) },
    disabled: Boolean,
    readonly: Boolean,
    loading: Boolean,
});
const emit = defineEmits(['update:modelValue']);
const prefix = useId();
const validation = useFieldValidation(() => props.errors);
const { text: t } = useLanguageStore();

function update(field, value) {
    const next = field.type === 'multi' ? value.map(Number) : value;
    emit('update:modelValue', { ...props.modelValue, [field.key]: next });
}
</script>

<template>
    <div class="grid gap-4 sm:grid-cols-2">
        <FormField v-for="field in fields" :key="field.key" :id="`${prefix}-${field.key}`" :name="field.key"
            :label="field.type === 'checkbox' ? undefined : field.label"
            :description="field.description ?? (field.type === 'list' ? t('candidate.ui.separate-items-with-commas') : undefined)"
            :required="field.required" :disabled="disabled || field.disabled" :readonly="readonly || field.readonly"
            :loading="loading || field.loading" :error="validation.messages(field.key)" :class="{ 'sm:col-span-2': field.type === 'textarea' }">
            <FormCheckbox :icon="fieldIcon(field.key)" v-if="field.type === 'checkbox'" :label="field.label" :model-value="Boolean(modelValue[field.key])" @update:model-value="update(field, $event)" />
            <FormTextarea v-else-if="field.type === 'textarea'" :model-value="modelValue[field.key] ?? ''" :maxlength="field.maxlength" :rows="3"
                @update:model-value="update(field, $event)" />
            <FormSelect searchable v-else-if="field.type === 'select'" :model-value="modelValue[field.key] ?? ''" :options="field.options"
                :placeholder="field.required ? t('candidate.ui.choose') : t('candidate.ui.not-specified')" @update:model-value="update(field, $event)" />
            <FormMultiSelect v-else-if="field.type === 'multi'" :model-value="modelValue[field.key] ?? []" :options="field.options"
                @update:model-value="update(field, $event)" />
            <FormFileUpload v-else-if="field.type === 'file'" :model-value="modelValue[field.key] ?? null" :accept="field.accept"
                @update:model-value="update(field, $event)" />
            <FormAutocomplete v-else-if="field.suggestions && (!field.type || field.type === 'text' || field.type === 'search')"
                :icon="fieldIcon(field.key)" :type="field.type" :suggestions="field.suggestions" :maxlength="field.maxlength"
                :model-value="modelValue[field.key] ?? ''" @update:model-value="update(field, $event)" />
            <FormInput v-else :type="field.type === 'list' ? 'text' : (field.type ?? 'text')" :model-value="modelValue[field.key] ?? ''"
                :maxlength="field.maxlength" :min="field.min" :max="field.max" :step="field.type === 'number' ? (field.step ?? 'any') : undefined"
                @update:model-value="update(field, $event)" />
        </FormField>
    </div>
</template>
