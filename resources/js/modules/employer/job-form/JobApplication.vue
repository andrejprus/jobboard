<script setup>
import { FormCheckbox, FormEmailInput, FormNumberInput, FormSelect } from '@/components/forms';
import { UiButton, UiHeading } from '@/components/ui';
import JobField from './JobField.vue';
import JobTextList from './JobTextList.vue';
import { enumRows } from './jobFormFields';

const props = defineProps({ form: Object, options: Object, errors: Object });
const typeLabels = { text: 'Short text', textarea: 'Long text', number: 'Number', boolean: 'Yes or no', single: 'One choice', multiple: 'Multiple choices' };

function addQuestion() {
    const id = globalThis.crypto?.randomUUID?.() ?? 'q-' + Date.now();
    props.form.screening_questions.push({ id, label: '', type: 'text', required: false, choices: [], min: null, max: null, max_length: null });
}
</script>

<template>
  <div class="grid gap-6">
    <section class="grid gap-4">
      <UiHeading as="h2" size="md">Application method</UiHeading>
      <JobField v-model="form.application.method" name="application.method" label="How candidates apply" :errors="errors"
        :control="FormSelect" :options="enumRows(['internal', 'external'])" required />
      <JobField v-if="form.application.method === 'external'" v-model="form.application.external_url" name="application.external_url"
        label="Application page URL" :errors="errors" type="url" required />
      <div v-else class="flex flex-wrap gap-4">
        <FormCheckbox v-model="form.application.resume_required" label="Require a résumé" />
        <FormCheckbox v-model="form.application.cover_letter_required" label="Require a cover letter" />
      </div>
    </section>

    <section class="grid gap-4">
      <UiHeading as="h2" size="md">Recruitment contact</UiHeading>
      <div class="grid gap-4 sm:grid-cols-2">
        <JobField v-model="form.contact.visibility" name="contact.visibility" label="Contact visibility" :errors="errors"
          :control="FormSelect" :options="enumRows(options.contact_visibilities)" />
        <JobField v-model="form.contact.name" name="contact.name" label="Contact name" :errors="errors" :maxlength="150" />
        <JobField v-model="form.contact.email" name="contact.email" label="Contact email" :errors="errors" :control="FormEmailInput" />
        <JobField v-model="form.contact.phone" name="contact.phone" label="Contact phone" :errors="errors" type="tel" :maxlength="35" />
      </div>
    </section>

    <fieldset v-if="form.application.method !== 'external' || form.screening_questions.length" class="grid gap-3">
      <legend class="mb-2 font-semibold">Screening questions</legend>
      <p v-if="form.application.method === 'external'" class="text-sm text-secondary">Screening questions are collected only on JobBoard.</p>
      <div v-for="(item, index) in form.screening_questions" :key="item.id ?? index" class="grid gap-3 rounded-md border border-line p-4">
        <div class="flex items-center justify-between gap-3">
          <h3 class="font-semibold">Question {{ index + 1 }}</h3>
          <UiButton variant="ghost" size="sm" :aria-label="`Remove question ${index + 1}`" @click="form.screening_questions.splice(index, 1)">Remove</UiButton>
        </div>
        <JobField v-model="item.label" :name="`screening_questions.${index}.label`" label="Question text" :errors="errors" :maxlength="500" required />
        <JobField v-model="item.type" :name="`screening_questions.${index}.type`" label="Answer type" :errors="errors" :control="FormSelect"
          :options="options.question_types.map((value) => ({ value, label: typeLabels[value] }))" />
        <JobField v-if="['single', 'multiple'].includes(item.type)" :name="`screening_questions.${index}.choices`" label="Answer choices"
          description="Enter at least two distinct choices, one per line." :errors="errors"><JobTextList v-model="item.choices" /></JobField>
        <div v-if="item.type === 'number'" class="grid gap-4 sm:grid-cols-2">
          <JobField v-model="item.min" :name="`screening_questions.${index}.min`" label="Minimum answer" :errors="errors" :control="FormNumberInput" step="any" />
          <JobField v-model="item.max" :name="`screening_questions.${index}.max`" label="Maximum answer" :errors="errors" :control="FormNumberInput" step="any" />
        </div>
        <JobField v-if="['text', 'textarea'].includes(item.type)" v-model="item.max_length" :name="`screening_questions.${index}.max_length`"
          label="Maximum answer length" :errors="errors" :control="FormNumberInput" :min="1" :max="2000" :step="1" />
        <FormCheckbox v-model="item.required" label="Require an answer" />
      </div>
      <UiButton v-if="form.application.method !== 'external'" variant="secondary" class="justify-self-start" :disabled="form.screening_questions.length >= 10" @click="addQuestion">Add screening question</UiButton>
    </fieldset>
  </div>
</template>
