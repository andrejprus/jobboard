<script setup>
import UiRegion from '@/components/layouts/UiRegion.vue';
import JobRecruitmentStats from '../components/JobRecruitmentStats.vue';
import JobManagementPreview from '../components/JobManagementPreview.vue';
import JobChangeHistory from '../components/JobChangeHistory.vue';
import JobClosingDialog from '../components/JobClosingDialog.vue';
import JobLifecycleForm from '../components/JobLifecycleForm.vue';
import JobRecruitmentForm from '../components/JobRecruitmentForm.vue';
import { RecruitmentDocuments } from '@/modules/media/components/documents';
import { pagePath } from '../../../router/pagePath.ts';
import * as apiRoutes from '@/generated/apiRoutes';

import UiButton from '@/components/ui/UiButton.vue';
import { useFieldValidation } from '@/components/forms/validationErrors';
import { JobCommand, JobPriority } from '@/generated/enums';
import { changeJobLifecycle, duplicateJob, saveMatchingRequirements } from '@/modules/jobs/api';
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import PageHeader from '@/components/layouts/PageHeader.vue';
import { jobLifecyclePresentation } from '@/components/data-display/enumStatus';
import { useLanguageStore } from '@/stores/language';
import OperationNotice from '../../../components/feedback/OperationNotice.vue';
import WorkspaceStatus from '../../../components/feedback/WorkspaceStatus.vue';
import { primaryButton, secondaryButton, useOperation, useWorkspaceData } from '../../../composables/employerWorkspace';

const route = useRoute();
const router = useRouter();
const { text: t } = useLanguageStore();
const id = computed(() => route.params.id);
const { data: job, loading, error, errorState, load, params, scoped } = useWorkspaceData(() => apiRoutes.audienceEmployerJobsShow(id.value));
const { data: details, load: loadDetails } = useWorkspaceData(() => apiRoutes.audienceEmployerJobsRecruitmentShow(id.value));
const { data: recruiters, hasNext: moreRecruiters, loadNext: loadRecruiters, loading: recruitersBusy, error: recruiterError } = useWorkspaceData(apiRoutes.audienceEmployerTeamEligible(), { filters: () => ({ job_id: id.value }) });
const { saving, notice, problem, errors, submit } = useOperation();
const validation = useFieldValidation(errors);
const lifecycleErrors = computed(() => validation.pick('action', 'expires_at'));
const recruitmentErrors = computed(() => validation.pick('priority', 'openings', 'assigned_to'));
const form = ref({ assigned_to: null, priority: JobPriority.Normal, openings: 1 });
const expiresAt = ref('');
const selectedAction = ref('');
const closing = ref('');
watch([id, () => params.value.company_id], () => {
    closing.value = '';
    selectedAction.value = '';
    problem.value = '';
});

watch(details, (value) => {
    if (value) Object.assign(form.value, { assigned_to: value.assigned_to, priority: value.priority, openings: value.openings });
});

const actions = computed(() => (job.value?.actions ?? []).filter((name) =>
    Object.values(JobCommand).includes(name)));
const canRunAction = computed(() => actions.value.includes(selectedAction.value));
const canAssign = computed(() => details.value?.can_manage && job.value?.actions?.includes('assign'));
const description = computed(() => {
    if (!job.value) return '';
    const lifecycle = jobLifecyclePresentation[job.value.lifecycle];
    return [lifecycle && t(lifecycle.label), job.value.location ?? t('jobs.location.unspecified')].filter(Boolean).join(' · ');
});

function lifecycle() {
    if (!canRunAction.value || saving.value) return;
    if ([JobCommand.Close, JobCommand.Archive].includes(selectedAction.value)) {
        problem.value = '';
        closing.value = selectedAction.value;
        return;
    }
    applyLifecycle();
}

function applyLifecycle() {
    if (!canRunAction.value || (closing.value && closing.value !== selectedAction.value)) return;
    submit(async () => {
        const action = selectedAction.value;
        if (action === JobCommand.Copy) {
            const result = await duplicateJob(id.value, {}, { params: params.value });
            await router.push(scoped(pagePath('employer.jobs.new'), { draft_id: result.data.id }));
            return;
        }
        if (action === JobCommand.Publish) {
            await router.push(scoped(pagePath('employer.jobs.edit', { id: id.value })));
            return;
        }
        const values = { action };
        if (action === JobCommand.Extend) values.expires_at = new Date(expiresAt.value).toISOString();
        await changeJobLifecycle(id.value, values, { params: params.value });
        closing.value = '';
        selectedAction.value = '';
        await load();
    }, t('employer.ui.vacancy-updated'));
}

function saveDetails() {
    if (!canAssign.value) return;
    submit(async () => {
        await saveMatchingRequirements(id.value, form.value, { params: params.value });
        await loadDetails();
    }, t('employer.ui.recruitment-details-saved'));
}
</script>

<template>
  <PageHeader :title="job?.title ?? t('common.ui.vacancy-details')" :description="description">
    <template v-if="job" #actions>
      <UiButton icon="jobs" variant="secondary" :to="scoped(pagePath('employer.jobs'))" :class="secondaryButton">{{ t('employer.ui.all-vacancies') }}</UiButton>
      <UiButton icon="candidate-search" variant="secondary" v-if="job.actions?.includes('matches')" :to="scoped(pagePath('employer.jobs.matches', { id }))" :class="secondaryButton">{{ t('employer.ui.candidate-matches') }}</UiButton>
      <UiButton icon="edit" v-if="job.actions?.includes('edit')" :to="scoped(pagePath('employer.jobs.edit', { id }))" :class="primaryButton">{{ t('common.ui.edit-vacancy') }}</UiButton>
    </template>
  </PageHeader>
  <WorkspaceStatus layout="detail" :loading="loading" :error="error" :error-state="errorState" @retry="load">
    <UiRegion v-if="job" class="space-y-5">
      <JobRecruitmentStats :job="job" :details="details" />
      <RecruitmentDocuments subject="job" :owner="job.id" :company-id="params.company_id ?? job.company?.id" />
      <OperationNotice :notice="notice" :problem="problem" />
      <UiRegion class="grid gap-5" :class="{ 'xl:grid-cols-2': actions.length || details }">
        <JobManagementPreview :job="job" />
        <UiRegion v-if="actions.length || details" class="space-y-5">
          <JobLifecycleForm v-if="actions.length" v-model:action="selectedAction" v-model:expires-at="expiresAt"
            :actions="actions" :saving="saving" :can-run-action="canRunAction" :errors="lifecycleErrors" @submit="lifecycle" />
          <JobRecruitmentForm v-if="details" v-model="form" :remaining="details.remaining" :can-assign="canAssign" :saving="saving"
            :errors="recruitmentErrors" :recruiters="recruiters" :more-recruiters="moreRecruiters" :recruiters-busy="recruitersBusy"
            :recruiter-error="recruiterError" @more="loadRecruiters" @submit="saveDetails" />
        </UiRegion>
      </UiRegion>
      <JobChangeHistory v-if="job.history?.length" :history="job.history" />
    </UiRegion>
  </WorkspaceStatus>
  <JobClosingDialog v-if="closing" :job="job" :action="closing" :error="problem" :saving="saving"
    @confirm="applyLifecycle" @cancel="closing = ''" />
</template>
