<script setup lang="ts">
import FormField from '@/components/forms/FormField.vue';
import FormReferenceLookup from '@/components/forms/FormReferenceLookup.vue';
import { fieldIcon } from '@/components/forms/fieldIcons';
import type { PublicReferenceEntry } from '@/types/openapi.generated';

defineProps<{
    id: string;
    label: string;
    kind: 'companies' | 'professions' | 'subcategories' | 'positions' | 'industries' | 'certifications';
    parentId?: number | null;
    name?: string;
    error?: string | string[];
    disabled?: boolean;
}>();
const value = defineModel<string>({ default: '' });
const emit = defineEmits<{
    label: [value?: string];
    selection: [entry?: PublicReferenceEntry];
    resolved: [entry?: PublicReferenceEntry];
}>();
</script>

<template>
    <FormField :id="id" :icon="fieldIcon(kind, 'search')" :label="label" :name="name" :error="error" :disabled="disabled">
        <FormReferenceLookup :model-value="value" :kind="kind" :parent-id="parentId"
            @update:model-value="value = typeof $event === 'string' ? $event : ''"
            @label="emit('label', $event)" @selection="emit('selection', $event)" @resolved="emit('resolved', $event)" />
    </FormField>
</template>
