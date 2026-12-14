<script setup>
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import '../../../../../scss/layouts/_employer-records.scss';
import { RecruitmentDocuments } from '@/modules/media/components/documents';
import UiCard from '@/components/ui/UiCard.vue';
import { pagePath } from '../../../../router/pagePath.ts';
import { JobDraftStatus } from '@/generated/enums';
import { computed, provide, ref } from 'vue';
import { useLanguageStore } from '@/stores/language';
import { formatDate } from '@/localization/format';
import { FormErrorSummary, FormStepper } from '@/components/forms';
import UiRegion from '@/components/layouts/UiRegion.vue';
import { UiBadge, UiButton, UiErrorState, UiHeading, UiIcon, UiLoadingState } from '@/components/ui';
import JobApplication from './JobApplication.vue';
import JobBasics from './JobBasics.vue';
import JobCompensation from './JobCompensation.vue';
import JobConditions from './JobConditions.vue';
import JobDescription from './JobDescription.vue';
import JobCompanyField from './JobCompanyField.vue';
import JobPreview from './JobPreview.vue';
import JobQualifications from './JobQualifications.vue';
import { fieldId, steps } from '../../schemas/jobFormFields';
import { jobFieldActionsKey } from '../../schemas/jobFieldActions';
import { useJobForm } from '../../composables/useJobForm';

defineOptions({ name: 'JobForm' });

const {
    options, form, selectedSkills, activeJob, draftId, draftStatus, copiedFrom, mode, stage, loading, saving, publishing, catalogError,
    confirmation, editable, status, savedAt, error, errors, sectionStates, conflict, reloadDraft,
    params, changeCompany, persist, nextStep, publish, focusField, reload,
} = useJobForm();
provide(jobFieldActionsKey, computed(() => options.value?.field_actions));
const language = useLanguageStore();
const { text: t } = language;
const reviewSkills = ref(false);
const titles = {
    creation: 'common.ui.create-vacancy',
    editing: 'common.ui.edit-vacancy',
    duplication: 'jobForm.fields.duplicateTitle',
    draft: 'jobForm.ui.vacancy-draft',
};
const title = computed(() => t(titles[mode.value]));
const localizedSteps = computed(() => steps.map(({ value, labelKey, icon }) => {
    const section = sectionStates.value[value];
    const item = { value, label: t(labelKey), icon };
    if (section.errors) {
        return { ...item, state: 'errors', tone: 'danger',
            status: t('jobs.editor.section.errors', undefined, { count: section.errors }) };
    }
    if (section.unsaved) return { ...item, state: 'unsaved', tone: 'warning', status: t('jobs.editor.status.unsaved') };
    if (section.saved) return { ...item, state: 'saved', tone: 'success', status: t('jobs.editor.section.saved') };
    return item;
}));
const errorFieldIds = computed(() => Object.fromEntries(Object.keys(errors.value).map((field) => [field, fieldId(field)])));
const savedTime = computed(() => formatDate(savedAt.value, { dateStyle: 'medium', timeStyle: 'short' }, language.current));

function updateDescription(fields) {
    Object.assign(form, fields);
}

function saveDraft() {
    persist({ report: true }).catch(() => undefined);
}
</script>

<template>
  <div class="w-full min-w-0" :data-editor-mode="mode">
    <header class="mb-5 flex flex-wrap items-start justify-between gap-4">
      <div class="min-w-0 wrap-anywhere">
        <UiHeading as="h1">{{ title }}</UiHeading>
        <p v-if="editable" class="mt-1 flex items-center gap-2 text-sm text-secondary" role="status" data-test="job-draft-status"><UiIcon name="draft" decorative />{{ status }}</p>
        <p v-if="editable && savedTime" class="mt-1 text-sm text-muted">
          <time :datetime="savedAt" data-test="job-draft-saved-at">{{ t('jobs.editor.status.lastSaved', undefined, { time: savedTime }) }}</time>
        </p>
      </div>
      <UiButton icon="draft" variant="secondary" :to="{ path: pagePath('employer.jobs.drafts'), query: params }">{{ t('jobForm.ui.my-vacancy-drafts') }}</UiButton>
    </header>

    <JobCompanyField :loading="loading" :company="options?.company" :locked="Boolean(activeJob || copiedFrom || publishing)"
      :change-company="changeCompany" class="mb-4" />
    <UiLoadingState v-if="loading" layout="form" :label="t('jobForm.ui.opening-vacancy-editor')" />
    <UiErrorState v-else-if="!options && error" :message="error" @retry="reload" />
    <p v-else-if="options && !editable" role="status" class="text-sm text-secondary">{{ t('jobForm.permissions.assignedVacanciesOnly') }}</p>

    <template v-else-if="editable">
      <p v-if="draftStatus === JobDraftStatus.Published" class="mb-4 text-sm text-success" role="status">{{ t('jobForm.draft.published') }}</p>
      <div v-if="error" class="form-summary mb-4" :data-test="conflict ? 'job-draft-conflict' : undefined">
        <p role="alert">{{ error }}</p>
        <div v-if="conflict === 'revision'">
          <UiButton icon="refresh" variant="secondary" aria-haspopup="dialog" data-test="job-draft-reload" @click="reloadDraft">{{ t('jobs.editor.status.reloadDraft') }}</UiButton>
        </div>
      </div>
      <FormErrorSummary id="job-form-error-summary" class="mb-4" tabindex="-1" :errors="errors" :field-ids="errorFieldIds"
        :title="t('jobForm.ui.review-the-highlighted-fields')" :on-field-focus="focusField" />
      <p v-if="catalogError" class="text-sm text-danger" role="alert">{{ t('common.reference.unavailable') }}</p>
      <FormStepper v-model="stage" class="job-editor-stepper" :steps="localizedSteps" :before-change="nextStep"
        :disabled="publishing || draftStatus === JobDraftStatus.Published" focus-on-change>
        <template #step-status="{ step }">
          <UiBadge :variant="step.tone" size="sm" :data-section-state="step.state">{{ step.status }}</UiBadge>
        </template>
        <template #default="{ step }">
          <UiCard variant="surface" as="div" class="ui-editor-inline" :inert="publishing || undefined">
            <JobBasics v-if="step.value === 'basics'" :form="form" :options="options" :params="params" :errors="errors"
                @occupation-change="reviewSkills = Boolean(form.required_skill_ids.length || form.preferred_skill_ids.length)" />
            <JobDescription v-else-if="step.value === 'description'" :form="form" :options="options" :errors="errors" @change="updateDescription" />
            <JobCompensation v-else-if="step.value === 'location'" :form="form" :options="options" :errors="errors" />
            <JobQualifications v-else-if="step.value === 'qualifications'" v-model:selected-skills="selectedSkills"
                :form="form" :options="options" :errors="errors" :review-skills="reviewSkills" @update:selected-skills="reviewSkills = false" />
            <JobConditions v-else-if="step.value === 'conditions'" :form="form" :options="options" :errors="errors" />
            <JobApplication v-else-if="step.value === 'application'" :form="form" :options="options" :errors="errors" />
            <JobPreview v-else :form="form" :options="options" :skills="selectedSkills" />
          </UiCard>
        </template>

        <template #actions="{ previous, next, change, disabled }">
          <UiRegion class="flex w-full flex-wrap justify-end gap-3">
            <UiButton icon="back" v-if="previous" class="me-auto" variant="secondary" :disabled="disabled" @click="change(previous)">{{ t('jobForm.ui.back') }}</UiButton>
            <UiButton icon="save" variant="secondary" :disabled="disabled || Boolean(conflict)" :loading="saving" @click="saveDraft">{{ draftId ? t('offers.save') : t('jobForm.ui.save-as-draft') }}</UiButton>
            <UiButton :icon="next.value === 'preview' ? 'view' : 'forward'" v-if="next" :disabled="disabled" @click="change(next)">{{ next.value === 'preview' ? t('jobForm.ui.preview-vacancy') : t('jobForm.ui.continue') }}</UiButton>
            <template v-else>
              <UiButton :icon="activeJob ? 'save' : 'send'" :loading="publishing" :disabled="disabled || Boolean(conflict)" @click="publish()">{{ activeJob ? t('jobForm.ui.save-vacancy') : t('jobForm.ui.publish-vacancy') }}</UiButton>
              <UiButton icon="website" v-if="activeJob" variant="secondary" :disabled="disabled || Boolean(conflict)" @click="publish({ reopen: true })">{{ t('jobForm.ui.publish-vacancy') }}</UiButton>
            </template>
          </UiRegion>
        </template>
      </FormStepper>
      <RecruitmentDocuments v-if="activeJob && options?.company && !loading" class="mt-4" subject="job"
        :owner="activeJob" :company-id="options.company.id" />
    </template>
    <UiConfirmDialog v-bind="confirmation" />
  </div>
</template>
