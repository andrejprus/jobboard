<script setup>
import { JobDraftStatus } from '@/generated/enums';
import { computed } from 'vue';
import { useLanguageStore } from '@/stores/language';
import { FormMultiSelect, FormRichTextEditor, FormStepper, FormTextarea } from '@/components/forms';
import { UiButton, UiErrorState, UiHeading, UiLink, UiSpinner } from '@/components/ui';
import JobApplication from '../components/editor/JobApplication.vue';
import JobBasics from '../components/editor/JobBasics.vue';
import JobCompensation from '../components/editor/JobCompensation.vue';
import JobConditions from '../components/editor/JobConditions.vue';
import JobField from '@/components/jobs/JobField.vue';
import JobPreview from '../components/editor/JobPreview.vue';
import JobQualifications from '../components/editor/JobQualifications.vue';
import JobTextList from '@/components/jobs/JobTextList.vue';
import { fieldId, optionRows, steps, taskLists } from '../schemas/jobFormFields';
import { useJobForm } from '../composables/useJobForm';

defineOptions({ name: 'JobForm' });

const {
    options, form, selectedSkills, activeJob, draftId, draftStatus, copiedFrom, stage, loading, saving, publishing, catalogError,
    editable, status, error, errors, params, persist, nextStep, publish, focusField, reload,
} = useJobForm();
const { text: t } = useLanguageStore();
const title = computed(() => t(activeJob.value ? 'common.ui.edit-vacancy' : copiedFrom.value ? 'jobForm.fields.duplicateTitle' : 'common.ui.create-vacancy'));
const localizedSteps = computed(() => steps.map(({ value, labelKey }) => ({ value, label: t(labelKey) })));
const firstError = computed(() => Object.keys(errors.value)[0]);

function saveDraft() {
    persist({ report: true }).catch(() => undefined);
}
</script>

<template>
  <div class="mx-auto max-w-5xl">
    <header class="mb-5 flex flex-wrap items-start justify-between gap-4">
      <div>
        <UiHeading as="h1">{{ title }}</UiHeading>
        <p v-if="editable" class="mt-1 text-sm text-secondary" role="status" data-test="job-draft-status">{{ status }}</p>
      </div>
      <UiLink :to="{ path: '/employer/jobs/drafts', query: params }">{{ t('jobForm.ui.my-vacancy-drafts') }}</UiLink>
    </header>

    <UiSpinner v-if="loading" :label="t('jobForm.ui.opening-vacancy-editor')" />
    <UiErrorState v-else-if="!options && error" :message="error" @retry="reload" />
    <p v-else-if="options && !editable" role="status" class="text-sm text-secondary">{{ t('jobForm.permissions.assignedVacanciesOnly') }}</p>

    <template v-else-if="editable">
      <p v-if="draftStatus === JobDraftStatus.Published" class="mb-4 text-sm text-success" role="status">{{ t('jobForm.draft.published') }}</p>
      <p v-if="error" class="mb-4 rounded-md border border-danger bg-danger-surface p-3 text-sm text-danger" role="alert">{{ error }}</p>
      <div v-if="firstError" id="job-form-error-summary" tabindex="-1" class="mb-4 rounded-md border border-danger bg-danger-surface p-3 text-sm text-danger">
        <p class="font-semibold">{{ t('jobForm.ui.review-the-highlighted-fields') }}</p>
        <ul class="mt-1 list-disc pl-5">
          <li v-for="(messages, field) in errors" :key="field">
            <a :href="'#' + fieldId(field)" class="underline" @click.prevent="focusField(field)">{{ messages.join(' ') }}</a>
          </li>
        </ul>
      </div>
      <p v-if="catalogError" class="text-sm text-danger" role="alert">{{ t('common.reference.unavailable') }}</p>
      <FormStepper v-model="stage" :steps="localizedSteps" :before-change="nextStep" :disabled="publishing || draftStatus === JobDraftStatus.Published">
        <template #default="{ step }">
          <div class="ui-surface p-4 sm:p-6" :inert="publishing || undefined">
            <JobBasics v-if="step.value === 'basics'" :form="form" :options="options" :params="params" :errors="errors" />
            <section v-else-if="step.value === 'description'" class="grid gap-4">
              <UiHeading as="h2" size="md">{{ t('jobForm.ui.vacancy-description') }}</UiHeading>
              <JobField v-model="form.summary" name="summary" :label="t('jobForm.ui.summary')" :errors="errors" :control="FormTextarea" :rows="3" :maxlength="500" />
              <JobField name="description" :label="t('editor.description')" :description="t('editor.descriptionHint')" :errors="errors" required>
                <FormRichTextEditor v-model="form.description" format="json" />
              </JobField>
              <JobField v-if="options.references.benefits?.length || form.benefit_codes.length" v-model="form.benefit_codes" name="benefit_codes"
                :label="t('company.public.field.benefits')" :errors="errors" :control="FormMultiSelect"
                :options="optionRows(options.references.benefits, 'code', form.benefit_codes)" />
              <div class="grid gap-4 sm:grid-cols-2">
                <JobField v-for="(labelKey, name) in taskLists" :key="name" :name="name" :label="t(labelKey)" :description="t('jobForm.requirements.listHint')" :errors="errors">
                  <JobTextList v-model="form[name]" />
                </JobField>
              </div>
              <JobField name="hiring_process_document" :label="t('editor.hiringProcess')" :errors="errors">
                <FormRichTextEditor format="json" :model-value="form.hiring_process_document ?? form.hiring_process"
                  @update:model-value="form.hiring_process_document = $event" />
              </JobField>
            </section>
            <JobCompensation v-else-if="step.value === 'location'" :form="form" :options="options" :errors="errors" />
            <JobQualifications v-else-if="step.value === 'qualifications'" v-model:selected-skills="selectedSkills" :form="form" :options="options" :errors="errors" />
            <JobConditions v-else-if="step.value === 'conditions'" :form="form" :options="options" :errors="errors" />
            <JobApplication v-else-if="step.value === 'application'" :form="form" :options="options" :errors="errors" />
            <JobPreview v-else :form="form" :options="options" :skills="selectedSkills" />
          </div>
        </template>

        <template #actions="{ previous, next, change, disabled }">
          <div class="flex flex-wrap gap-3">
            <UiButton v-if="previous" variant="secondary" :disabled="disabled" @click="change(previous)">{{ t('jobForm.ui.back') }}</UiButton>
            <UiButton variant="secondary" :disabled="disabled" :loading="saving" @click="saveDraft">{{ draftId ? t('offers.save') : t('jobForm.ui.save-as-draft') }}</UiButton>
            <UiButton v-if="next" :disabled="disabled" @click="change(next)">{{ next.value === 'preview' ? t('jobForm.ui.preview-vacancy') : t('jobForm.ui.continue') }}</UiButton>
            <template v-else>
              <UiButton :loading="publishing" :disabled="disabled" @click="publish()">{{ activeJob ? t('jobForm.ui.save-vacancy') : t('jobForm.ui.publish-vacancy') }}</UiButton>
              <UiButton v-if="activeJob" variant="secondary" :disabled="disabled" @click="publish({ reopen: true })">{{ t('jobForm.ui.publish-vacancy') }}</UiButton>
            </template>
          </div>
        </template>
      </FormStepper>
    </template>
  </div>
</template>
