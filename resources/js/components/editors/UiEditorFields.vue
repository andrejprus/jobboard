<script setup lang="ts">
import { FormCheckbox, FormField, FormInput, FormSelect, FormTextarea } from '@/components/forms';
import { fieldIcon } from '@/components/forms/fieldIcons';
import type { IconName } from '@/components/icons/registry';

export type EditorField = {
    key: string;
    label: string;
    icon?: IconName;
    required?: boolean;
    description?: string;
    disabled?: boolean;
} & (
    | { kind: 'text'; max?: number; trim?: boolean }
    | { kind: 'number'; min?: number; max?: number }
    | { kind: 'textarea'; max?: number; rows?: number }
    | { kind: 'select'; options: { value: string | number; label: string }[]; flagKind?: string; placeholder?: string; emptyValue?: null | string }
    | { kind: 'flag' }
);

type FieldValue = string | number | boolean | null | undefined;

defineProps<{
    fields: EditorField[];
    values: Record<string, FieldValue>;
    errors: Record<string, string | string[]>;
    busy?: boolean;
}>();
const emit = defineEmits<{ change: [key: string, value: FieldValue] }>();
</script>

<template>
    <FormField v-for="field in fields" :key="field.key" :name="field.key" :icon="field.icon ?? fieldIcon(field.key)"
        :description="field.description" :label="field.kind === 'flag' ? undefined : field.label" :required="field.required"
        :disabled="busy || field.disabled" :error="errors[field.key]" class="min-w-0" :class="{ 'ui-editor-wide': field.kind === 'textarea' }">
        <FormCheckbox v-if="field.kind === 'flag'" :model-value="Boolean(values[field.key])" :icon="field.icon ?? fieldIcon(field.key)"
            :label="field.label" @update:model-value="emit('change', field.key, $event)" />
        <FormSelect searchable v-else-if="field.kind === 'select'" :model-value="values[field.key]" :icon="field.icon ?? fieldIcon(field.key)"
            :options="field.options" :flag-kind="field.flagKind" :placeholder="field.placeholder" :empty-value="field.emptyValue"
            @update:model-value="emit('change', field.key, $event)" />
        <FormTextarea v-else-if="field.kind === 'textarea'" :model-value="String(values[field.key] ?? '')" :maxlength="field.max" :rows="field.rows ?? 3"
            @update:model-value="emit('change', field.key, $event)" />
        <FormInput v-else-if="field.kind === 'number'" type="number" :model-value="values[field.key]" :min="field.min" :max="field.max"
            @update:model-value="emit('change', field.key, $event)" />
        <FormInput v-else :model-value="values[field.key]" :maxlength="field.max" :model-modifiers="{ trim: field.trim }"
            @update:model-value="emit('change', field.key, $event)" />
    </FormField>
</template>
