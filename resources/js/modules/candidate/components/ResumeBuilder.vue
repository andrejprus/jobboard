<script setup>
import CandidateFields from './CandidateFields.vue';
import FormSelect from '@/components/forms/FormSelect.vue';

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
    { key: 'summary', label: 'Professional summary', type: 'textarea', maxlength: 4000 },
    { key: 'experience', label: 'Experience and achievements', type: 'textarea', maxlength: 10000 },
    { key: 'education', label: 'Education and certificates', type: 'textarea', maxlength: 6000 },
    { key: 'skills', label: 'Skills', type: 'textarea', maxlength: 4000 },
];
</script>

<template>
  <div class="space-y-4">
    <label class="grid max-w-md gap-1 text-sm font-medium text-strong">
      Layout template
      <FormSelect v-model="template" :options="layouts" required />
    </label>
    <CandidateFields v-model="content" :fields="fields" />
  </div>
</template>
