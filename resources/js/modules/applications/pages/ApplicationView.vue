<script setup>
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import { useCompanyChanges } from '@/components/companies/useCompanyChanges';
import { isFinalStage, stageConfirmation } from '@/modules/recruitment/components/stageConfirmation';
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiText from '@/components/ui/UiText.vue';
import UiRecordList from '@/components/data-display/UiRecordList.vue';
import { RecruitmentDocuments } from '@/modules/media/components/documents';
import { pagePath } from '../../../router/pagePath.ts';
import * as apiRoutes from '@/generated/apiRoutes';

import UiButton from '@/components/ui/UiButton.vue';
import UiForm from '@/components/forms/UiForm.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import FormErrorSummary from '@/components/forms/FormErrorSummary.vue';
import { FormTextarea } from '@/components/forms';
import { ApplicationStatus } from '@/generated/enums';
import { useFieldValidation, validationErrors } from '@/components/forms/validationErrors';
import { addApplicationNote, assignApplication, loadEmployerApplication, markApplicationViewed, moveApplication } from '@/modules/applications/api';
import { computed, defineAsyncComponent, ref, watch } from 'vue';
import { useDraftGuard } from '@/composables/useDraftGuard';
import { richTextPlain } from '@/components/forms/richTextContent';
import { onBeforeRouteUpdate, useRoute } from 'vue-router';
import FormField from '@/components/forms/FormField.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import { useReferenceOptions } from '@/components/forms/formCatalog';
import PageHeader from '@/components/layouts/PageHeader.vue';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import { useLanguageStore } from '@/stores/language';
import OfferPanel from '@/components/applications/OfferPanel.vue';
import ApplicationReviewEvidence from '../components/ApplicationReviewEvidence.vue';
import ApplicationReviewHistory from '../components/ApplicationReviewHistory.vue';
import ApplicationStageBadge from '../components/ApplicationStageBadge.vue';
import OperationNotice from '../../../components/feedback/OperationNotice.vue';
import ScorecardPanel from '../../recruitment/components/ScorecardPanel.vue';
import WorkspaceStatus from '../../../components/feedback/WorkspaceStatus.vue';
import { endpoint, formatDate, panel, primaryButton, secondaryButton, useWorkspaceData } from '../../../composables/employerWorkspace';

const FormRichTextEditor = defineAsyncComponent(() => import('@/components/forms/FormRichTextEditor.vue'));

const route = useRoute();
const language = useLanguageStore();
const { text: t } = language;
const id = computed(() => route.params.id);
const { data, loading, refreshing, stale, error, errorState, refresh, params, scoped } = useWorkspaceData(() => apiRoutes.audienceEmployerApplicationsShow(id.value), {
    request: (options) => loadEmployerApplication(id.value, options),
    locale: () => language.current, preserveOnLocaleChange: true,
});
const stages = computed(() => data.value?.stages.filter(({ key }) => data.value.allowed_stage_keys.includes(key)) ?? []);
const stageOptions = computed(() => [
    { value: '', label: t('employer.ui.select-stage') },
    ...stages.value.map(({ key, name }) => ({ value: key, label: name })),
]);
const { data: recruiters, hasNext: moreRecruiters, loadNext: loadRecruiters, loading: recruitersBusy, error: recruiterError } = useWorkspaceData(() => data.value?.job ? apiRoutes.audienceEmployerTeamEligible() : null, { filters: () => ({ job_id: data.value?.job.id }) });
const { saving, notice, problem, errors, submit, submitChange, confirmation, dialog } = useCompanyChanges();
const validation = useFieldValidation(errors);
const note = ref('');
const noteErrors = ref([]);
const stage = ref('');
const assignee = ref(null);
const closingReason = ref('');
const reasonCode = ref(null);
const viewed = ref(null);
const offers = ref(null);
const assessment = ref(null);
const hasChanges = computed(() => Boolean(
    offers.value?.dirty || assessment.value?.dirty || richTextPlain(note.value).trim()
    || stage.value || (data.value && (assignee.value ?? null) !== (data.value.assigned_to ?? null)),
));
const { canLeave } = useDraftGuard(
    () => hasChanges.value,
    () => Boolean(offers.value?.saving || assessment.value?.saving || offers.value?.confirming
        || assessment.value?.confirming || (saving.value && hasChanges.value)),
    dialog,
);
onBeforeRouteUpdate((next, previous) => (
    next.params.id === previous.params.id && next.query.company_id === previous.query.company_id
) || canLeave());
const selectedStage = computed(() => stages.value?.find((item) => item.key === stage.value));
const closingStage = computed(() => [ApplicationStatus.Closed, ApplicationStatus.Rejected].includes(selectedStage.value?.public_status));
const reasons = useReferenceOptions(() => closingStage.value ? 'rejection_reasons' : null, { locale: () => language.current, valueKey: 'code' });
const reasonOptions = computed(() => reasons.options.value.map(({ value, label }) => ({ value, label })));
watch([() => route.query.panel, () => data.value?.can_view_offers], ([selectedPanel, available]) => {
    if (selectedPanel !== 'offers' || !available) return;
    const panel = document.getElementById('job-offers');
    panel?.scrollIntoView?.({ block: 'center' });
    panel?.focus({ preventScroll: true });
}, { flush: 'post' });
watch([id, () => params.value.company_id], () => {
    dialog.cancel();
    note.value = '';
    noteErrors.value = [];
    closingReason.value = '';
    reasonCode.value = null;
});
function resetStage() {
    stage.value = '';
    closingReason.value = '';
    reasonCode.value = null;
}
watch(data, (application, previous) => {
    if (!application) return;
    const same = previous?.id === application.id;
    if (!same || assignee.value === previous.assigned_to) assignee.value = application.assigned_to;
    if (!same || !selectedStage.value) resetStage();
    if (application.can_manage && application.status === ApplicationStatus.Pending && viewed.value !== application.id) {
        viewed.value = application.id;
        submit(() => markApplicationViewed(application.id, {}, { params: params.value }));
    }
});

function move() {
    if (!data.value?.can_manage || !selectedStage.value) return;
    const payload = { stage_key: stage.value, closing_reason: closingStage.value ? closingReason.value || null : null };
    if (closingStage.value && reasonCode.value) payload.closing_reason_code = reasonCode.value;
    const application = id.value;
    const selection = params.value;
    const unchanged = () => application === id.value && selection.company_id === params.value.company_id;
    const prompt = stageConfirmation(t, data.value, selectedStage.value);
    submitChange(prompt && (() => ({ ...prompt(), disabled: !unchanged() || payload.stage_key !== stage.value })), async () => {
        try {
            await moveApplication(application, payload, { params: selection });
        } catch (issue) {
            if ((issue.status ?? issue.response?.status) === 409 && unchanged()) await refresh();
            throw issue;
        }
        if (unchanged()) {
            resetStage();
            await refresh();
        }
    }, t('employer.ui.hiring-stage-updated'));
}

function assign() {
    submit(async () => {
        await assignApplication(id.value, { assigned_to: assignee.value }, { params: params.value });
        await refresh();
    }, t('employer.ui.recruiter-assignment-saved'));
}

function addNote() {
    submit(async () => {
        noteErrors.value = [];
        try {
            await addApplicationNote(id.value, { body_document: note.value }, { params: params.value });
        } catch (issue) {
            const errors = validationErrors(issue);
            noteErrors.value = errors?.body_document ?? errors?.body ?? [];
            throw issue;
        }
        note.value = '';
        await refresh();
    }, t('employer.ui.internal-note-added'));
}
</script>

<template>
  <PageHeader :title="data?.candidate.name ?? t('common.ui.application-details')" :description="data?.job.title ?? ''">
    <template v-if="data?.candidate" #leading>
      <UiAvatar :name="data.candidate.name" :src="data.candidate.avatar_url" :size="48" decorative />
    </template>
    <template v-if="data" #actions>
      <UiButton icon="candidates" variant="secondary" :to="scoped(pagePath('employer.candidates'))" :class="secondaryButton">{{ t('employer.ui.all-applicants') }}</UiButton>
      <UiButton icon="interview" :to="scoped(pagePath('employer.calendar'), { application_id: id })" :class="primaryButton">{{ t('navigation.candidate.interviews') }}</UiButton>
    </template>
  </PageHeader>

  <WorkspaceStatus layout="detail" :loading="loading" :refreshing="refreshing" :stale="stale" :error="error" :error-state="errorState" @retry="refresh">
    <UiRegion v-if="data" class="space-y-5">
      <OperationNotice :notice="notice" :problem="problem" />
      <UiRegion class="grid items-start gap-5 xl:grid-cols-2">
        <UiRegion class="space-y-5">
          <ApplicationStageBadge :name="data.current_stage.name" :status-key="data.current_stage.status_key" />
          <ApplicationReviewEvidence :application="data" :resume-url="endpoint(apiRoutes.audienceEmployerApplicationResume(id), params)"
            :calendar="scoped(pagePath('employer.calendar'), { application_id: id })" />

          <RecruitmentDocuments v-if="data.status !== ApplicationStatus.Withdrawn" subject="application" :owner="data.id" :company-id="params.company_id" />
          <UiRegion as="section" v-if="data.can_manage && data.status !== ApplicationStatus.Withdrawn" :class="panel" class="space-y-5">
            <UiForm validation-route="audience.employer.applications.move" v-if="stages.length" class="space-y-2" @submit="move">
              <FormErrorSummary :errors="validation.pick('stage_key', 'closing_reason', 'closing_reason_code')" focus-on-error />
              <UiHeading as="h2" class="font-semibold">{{ t('employer.ui.hiring-stage') }}</UiHeading>
              <FormField name="stage_key" :label="t('employer.ui.stage')" :error="errors.stage_key" :loading="saving" required>
                <FormSelect searchable v-model="stage" :options="stageOptions" />
              </FormField>
              <template v-if="closingStage">
                <FormField id="rejection-reason" name="closing_reason_code" :label="t('employer.rejection.catalogLabel')" :error="errors.closing_reason_code" :loading="reasons.loading.value">
                  <FormSelect searchable v-model="reasonCode" :options="reasonOptions" :placeholder="t('employer.rejection.optional')" :empty-value="null" />
                </FormField>
                <UiText inherit v-if="reasons.error.value" role="alert" class="text-sm text-danger">
                  {{ t('common.reference.unavailable') }}
                  <UiButton unstyled type="button" class="underline" @click="reasons.reload"><UiIcon name="refresh" size="inline" /> {{ t('common.retry') }}</UiButton>
                </UiText>
                <FormField name="closing_reason" :label="t('employer.ui.internal-closing-reason')" :error="errors.closing_reason" :loading="saving">
                  <FormTextarea v-model="closingReason" rows="2" maxlength="2000" />
                </FormField>
              </template>
              <UiButton variant="secondary" type="submit" :class="secondaryButton" :aria-haspopup="isFinalStage(selectedStage) ? 'dialog' : undefined" :disabled="saving || !stage"><UiIcon name="confirm" size="inline" /> {{ t('employer.ui.update-stage') }}</UiButton>
            </UiForm>

            <UiForm validation-route="audience.employer.applications.assign" class="space-y-2" @submit="assign">
              <FormErrorSummary :errors="validation.pick('assigned_to')" focus-on-error />
              <FormField icon="candidates" name="assigned_to" :label="t('common.ui.responsible-recruiter')" :error="errors.assigned_to" :loading="saving">
                <FormSelect searchable v-model="assignee" :placeholder="t('employer.ui.unassigned')" :empty-value="null"
                  :options="recruiters ?? []" />
              </FormField>
              <UiButton variant="secondary" v-if="moreRecruiters" type="button" :class="secondaryButton" :disabled="recruitersBusy" @click="loadRecruiters">
                <UiIcon name="forward" size="inline" /> {{ t('jobs.search.next') }}
              </UiButton>
              <UiText inherit v-if="recruiterError && recruiters?.length" class="text-sm text-danger" role="alert">{{ recruiterError }}</UiText>
              <UiButton variant="secondary" type="submit" :class="secondaryButton" :disabled="saving"><UiIcon name="candidate" size="inline" /> {{ t('employer.ui.assign-recruiter') }}</UiButton>
            </UiForm>
          </UiRegion>

          <ApplicationReviewHistory :application="data" />
        </UiRegion>

        <UiRegion class="space-y-5">
          <OfferPanel v-if="data.can_view_offers" ref="offers" :key="[params.company_id, id].join('-')" id="job-offers" tabindex="-1" :application-id="id" :recipient="data.candidate.name" @stage-changed="refresh" />
          <UiRegion as="section" v-if="data.can_write_notes || data.notes.length" :class="panel">
            <UiHeading as="h2" class="font-semibold">{{ t('employer.ui.internal-notes') }}</UiHeading>
            <UiRecordList v-if="data.notes.length" class="my-3 divide-y divide-subtle" :items="data.notes" item-class="py-2 text-sm" v-slot="{ item: entry }">
              <UiRegion v-if="entry.author" class="mb-1 flex items-center gap-2">
                <UiAvatar :src="entry.author.avatar_url" :name="entry.author.name" :size="24" decorative />
                <UiText as="span" inherit>{{ entry.author.name }}</UiText>
              </UiRegion>
              <RichTextContent :value="entry.body_document ?? entry.body" />
              <UiText inherit class="text-xs text-muted">{{ formatDate(entry.created_at) }}</UiText>
            </UiRecordList>
            <UiForm validation-route="audience.employer.applications.notes.store" v-if="data.can_write_notes" class="mt-3 space-y-2" @submit="addNote">
              <FormErrorSummary :errors="{ body_document: noteErrors }" focus-on-error />
              <FormField name="body_document" :label="t('editor.applicationNote')" :error="noteErrors" :disabled="saving" required>
                <FormRichTextEditor v-model="note" format="json" />
              </FormField>
              <UiButton variant="secondary" type="submit" :class="secondaryButton" :disabled="saving"><UiIcon name="add" size="inline" /> {{ t('employer.ui.add-note') }}</UiButton>
            </UiForm>
          </UiRegion>
          <ScorecardPanel v-if="data.can_score" ref="assessment" :key="[params.company_id, id].join('-')" :application-id="id" />
        </UiRegion>
      </UiRegion>
    </UiRegion>
  </WorkspaceStatus>
  <UiConfirmDialog v-bind="confirmation" />
</template>
