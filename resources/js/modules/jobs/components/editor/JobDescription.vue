<script setup lang="ts">
import UiRegion from '@/components/layouts/UiRegion.vue';
import { FormMultiSelect, FormRichTextEditor, FormTextarea } from '@/components/forms';
import { UiHeading, UiIcon } from '@/components/ui';
import JobField from '@/components/jobs/JobField.vue';
import FormTextList from '@/components/forms/FormTextList.vue';
import { useLanguageStore } from '@/stores/language';
import type { JobEditorOptions } from '../../types/editor';
import { documentText, jobDescriptionLimits, optionRows, taskLists } from '../../schemas/jobFormFields';

type RichText = Record<string, unknown> | string;
type DescriptionFields = Record<keyof typeof taskLists, string[]> & {
    summary: string;
    description: RichText;
    benefit_codes: string[];
    hiring_process: string;
    hiring_process_document: RichText | null;
};
defineProps<{ form: DescriptionFields; options: JobEditorOptions; errors: Record<string, string[]> }>();
const emit = defineEmits<{ change: [fields: Partial<DescriptionFields>] }>();
const { text: t } = useLanguageStore();

function updateHiringProcess(value: RichText) {
    emit('change', { hiring_process_document: value, hiring_process: documentText(value).trim() });
}

function updateList(field: keyof typeof taskLists | 'benefit_codes', value: unknown) {
    if (Array.isArray(value) && value.every((item) => typeof item === 'string')) emit('change', { [field]: value });
}
</script>

<template>
  <section class="ui-editor-form">
    <UiHeading as="h2" class="ui-editor-heading"><UiIcon name="document" decorative />{{ t('jobForm.ui.vacancy-description') }}</UiHeading>
    <JobField :model-value="form.summary" name="summary" :label="t('jobForm.ui.summary')" :errors="errors"
      :control="FormTextarea" :rows="3" :maxlength="jobDescriptionLimits.summary"
      @update:model-value="(value) => typeof value === 'string' && emit('change', { summary: value })" />
    <JobField name="description" :label="t('editor.description')" :description="t('editor.descriptionHint')" :errors="errors" required>
      <FormRichTextEditor icon="document" :model-value="form.description" format="json" @update:model-value="emit('change', { description: $event })" />
    </JobField>
    <JobField v-if="options.references.benefits?.length || form.benefit_codes.length" :model-value="form.benefit_codes" name="benefit_codes"
      :label="t('company.public.field.benefits')" :errors="errors" searchable :control="FormMultiSelect"
      :options="optionRows(options.references.benefits, 'code', form.benefit_codes)" @update:model-value="updateList('benefit_codes', $event)" />
    <UiRegion class="ui-editor-grid">
      <JobField v-for="(labelKey, name) in taskLists" :key="name" :name="name" :label="t(labelKey)"
        :description="t('jobForm.requirements.listHint')" :errors="errors">
        <FormTextList :model-value="form[name]" @update:model-value="updateList(name, $event)" />
      </JobField>
    </UiRegion>
    <JobField name="hiring_process_document" :label="t('editor.hiringProcess')" :errors="errors">
      <FormRichTextEditor icon="document" format="json" :model-value="form.hiring_process_document ?? form.hiring_process"
        @update:model-value="updateHiringProcess" />
    </JobField>
  </section>
</template>
