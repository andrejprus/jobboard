<script setup>
import CandidateFields from './CandidateFields.vue';
import FormField from '@/components/forms/FormField.vue';
import FormRichTextEditor from '@/components/forms/FormRichTextEditor.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import { richTextPlain } from '@/components/forms/richTextContent';

defineProps({
    errors: { type: Object, default: () => ({}) },
    disabled: Boolean,
});
const content = defineModel({ type: Object, required: true });
const template = defineModel('template', { type: String, required: true });
const layouts = [
    { value: 'classic', label: 'Classic' },
    { value: 'modern', label: 'Modern' },
    { value: 'compact', label: 'Compact' },
];
const fields = [
    { key: 'name', label: 'Full name', required: true, maxlength: 150 },
    { key: 'headline', label: 'Professional title', maxlength: 150 },
    { key: 'contacts', label: 'Contact information to include', type: 'textarea', maxlength: 2000 },
];
const narrativeFields = [
    { key: 'summary', label: 'Professional summary' },
    { key: 'experience', label: 'Experience and achievements' },
    { key: 'education', label: 'Education and certificates' },
    { key: 'skills', label: 'Skills' },
];

function updateNarrative(field, document) {
    content.value = {
        ...content.value,
        [field]: richTextPlain(document),
        formatted: { ...content.value.formatted, [field]: document },
    };
}
</script>

<template>
  <div class="space-y-4">
    <label class="grid max-w-md gap-1 text-sm font-medium text-strong">
      Layout template
      <FormSelect v-model="template" :options="layouts" required />
    </label>
    <CandidateFields v-model="content" :fields="fields" />
    <FormField v-for="field in narrativeFields" :key="field.key" :label="field.label" :disabled="disabled"
      :error="errors[`content.formatted.${field.key}`] ?? errors[`content.${field.key}`]">
      <FormRichTextEditor format="json"
        :model-value="content.formatted?.[field.key] ?? content[field.key] ?? ''"
        @update:model-value="updateNarrative(field.key, $event)" />
    </FormField>
  </div>
</template>
