<script setup>
import { JobDraftStatus } from '@/generated/enums';
import { computed } from 'vue';
import { useLanguageStore } from '@/stores/language';
import { FormStepper } from '@/components/forms';
import { UiButton, UiErrorState, UiHeading, UiLink, UiSpinner } from '@/components/ui';
import JobApplication from './JobApplication.vue';
import JobBasics from './JobBasics.vue';
import JobCompensation from './JobCompensation.vue';
import JobConditions from './JobConditions.vue';
import JobDescription from './JobDescription.vue';
import JobCompanyField from './JobCompanyField.vue';
import JobPreview from './JobPreview.vue';
import JobQualifications from './JobQualifications.vue';
import { fieldId, steps } from '../../schemas/jobFormFields';
import { useJobForm } from '../../composables/useJobForm';

defineOptions({ name: 'JobForm' });

const {
    options, form, selectedSkills, activeJob, draftId, draftStatus, copiedFrom, mode, stage, loading, saving, publishing, catalogError,
    editable, status, error, errors, params, changeCompany, persist, nextStep, publish, focusField, reload,
} = useJobForm();
const { text: t } = useLanguageStore();
const titles = {
    creation: 'common.ui.create-vacancy',
    editing: 'common.ui.edit-vacancy',
    duplication: 'jobForm.fields.duplicateTitle',
    draft: 'jobForm.ui.vacancy-draft',
};
const title = computed(() => t(titles[mode.value]));
const localizedSteps = computed(() => steps.map(({ value, labelKey }) => ({ value, label: t(labelKey) })));
const firstError = computed(() => Object.keys(errors.value)[0]);

function updateDescription(fields) {
    Object.assign(form, fields);
}

function saveDraft() {
    persist({ report: true }).catch(() => undefined);
}
</script>

<template>
  <div class="mx-auto max-w-5xl" :data-editor-mode="mode">
    <header class="mb-5 flex flex-wrap items-start justify-between gap-4">
      <div>
        <UiHeading as="h1">{{ title }}</UiHeading>
        <p v-if="editable" class="mt-1 text-sm text-secondary" role="status" data-test="job-draft-status">{{ status }}</p>
      </div>
      <UiLink :to="{ path: '/employer/jobs/drafts', query: params }">{{ t('jobForm.ui.my-vacancy-drafts') }}</UiLink>
    </header>

    <JobCompanyField :loading="loading" :company="options?.company" :locked="Boolean(activeJob || copiedFrom || publishing)"
      :change-company="changeCompany" class="mb-4" />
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
            <JobDescription v-else-if="step.value === 'description'" :form="form" :options="options" :errors="errors" @change="updateDescription" />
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
