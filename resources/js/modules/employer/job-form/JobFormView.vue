<script setup>
import { computed } from 'vue';
import { useLanguageStore } from '@/stores/language';
import { FormRichTextEditor, FormStepper, FormTextarea } from '@/components/forms';
import { UiButton, UiErrorState, UiHeading, UiLink, UiSpinner } from '@/components/ui';
import JobApplication from './JobApplication.vue';
import JobBasics from './JobBasics.vue';
import JobCompensation from './JobCompensation.vue';
import JobConditions from './JobConditions.vue';
import JobField from './JobField.vue';
import JobPreview from './JobPreview.vue';
import JobQualifications from './JobQualifications.vue';
import JobTextList from './JobTextList.vue';
import { fieldId, steps, taskLists } from './jobFormFields';
import { useJobForm } from './useJobForm';

const {
    options, form, selectedSkills, activeJob, draftId, draftStatus, stage, loading, saving, publishing,
    editable, status, error, errors, params, persist, nextStep, publish, reload,
} = useJobForm();
const title = computed(() => activeJob.value ? 'Edit vacancy' : 'Create vacancy');
const firstError = computed(() => Object.keys(errors.value)[0]);
const { text: t } = useLanguageStore();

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
      <UiLink :to="{ path: '/employer/jobs/drafts', query: params }">My vacancy drafts</UiLink>
    </header>

    <UiSpinner v-if="loading" label="Opening vacancy editor" />
    <UiErrorState v-else-if="!options && error" :message="error" @retry="reload" />
    <p v-else-if="options && !editable" role="status" class="text-sm text-secondary">Your role can edit assigned vacancies.</p>

    <template v-else-if="editable">
      <p v-if="draftStatus === 'published'" class="mb-4 text-sm text-success" role="status">This draft has been published.</p>
      <p v-if="error" class="mb-4 rounded-md border border-danger bg-danger-surface p-3 text-sm text-danger" role="alert">{{ error }}</p>
      <div v-if="firstError" id="job-form-error-summary" tabindex="-1" class="mb-4 rounded-md border border-danger bg-danger-surface p-3 text-sm text-danger">
        <p class="font-semibold">Review the highlighted fields.</p>
        <ul class="mt-1 list-disc pl-5">
          <li v-for="(messages, field) in errors" :key="field">
            <a v-if="stage !== 'preview'" :href="'#' + fieldId(field)" class="underline">{{ messages.join(' ') }}</a>
            <span v-else>{{ messages.join(' ') }}</span>
          </li>
        </ul>
      </div>
      <FormStepper v-model="stage" :steps="steps" :before-change="nextStep" :disabled="publishing || draftStatus === 'published'">
        <template #default="{ step }">
          <div class="rounded-xl border border-line bg-surface p-4 sm:p-6">
            <JobBasics v-if="step.value === 'basics'" :form="form" :options="options" :params="params" :errors="errors" />
            <section v-else-if="step.value === 'description'" class="grid gap-4">
              <UiHeading as="h2" size="md">Vacancy description</UiHeading>
              <JobField v-model="form.summary" name="summary" label="Summary" :errors="errors" :control="FormTextarea" :rows="3" :maxlength="500" />
              <JobField name="description" :label="t('editor.description')" :description="t('editor.descriptionHint')" :errors="errors" required>
                <FormRichTextEditor v-model="form.description" format="json" />
              </JobField>
              <div class="grid gap-4 sm:grid-cols-2">
                <JobField v-for="(label, name) in taskLists" :key="name" :name="name" :label="label" description="Enter one item per line." :errors="errors">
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
            <UiButton v-if="previous" variant="secondary" :disabled="disabled" @click="change(previous)">Back</UiButton>
            <UiButton variant="secondary" :disabled="disabled" :loading="saving" @click="saveDraft">{{ draftId ? 'Save draft' : 'Save as draft' }}</UiButton>
            <UiButton v-if="next" :disabled="disabled" @click="change(next)">{{ next.value === 'preview' ? 'Preview vacancy' : 'Continue' }}</UiButton>
            <template v-else>
              <UiButton :loading="publishing" :disabled="disabled" @click="publish()">{{ activeJob ? 'Save vacancy' : 'Publish vacancy' }}</UiButton>
              <UiButton v-if="activeJob" variant="secondary" :disabled="disabled" @click="publish({ reopen: true })">Publish vacancy</UiButton>
            </template>
          </div>
        </template>
      </FormStepper>
    </template>
  </div>
</template>
