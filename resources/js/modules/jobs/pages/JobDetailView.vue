<script setup>
import { FormErrorSummary, FormField, FormInput } from '@/components/forms';
import FormSelect from '@/components/forms/FormSelect.vue';
import { useFieldValidation } from '@/components/forms/validationErrors';
import { JobCommand, JobPriority } from '@/generated/enums';
import { jobActionLabels, jobPriorities } from '../utils/management';
import { changeJobLifecycle, duplicateJob, saveMatchingRequirements } from '@/modules/jobs/api';
import { computed, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import PageHeader from '@/components/layouts/PageHeader.vue';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import { jobLifecyclePresentation } from '@/components/data-display/enumStatus';
import UiStatCard from '@/components/charts/UiStatCard.vue';
import { useLanguageStore } from '@/stores/language';
import OperationNotice from '../../../components/feedback/OperationNotice.vue';
import WorkspaceStatus from '../../../components/feedback/WorkspaceStatus.vue';
import { formatDate, humanize, panel, primaryButton, secondaryButton, useOperation, useWorkspaceData } from '../../../composables/employerWorkspace';

const route = useRoute();
const router = useRouter();
const { text: t } = useLanguageStore();
const id = computed(() => route.params.id);
const { data: job, loading, error, errorState, load, params, scoped } = useWorkspaceData(() => `/jobs/${id.value}`);
const { data: details, load: loadDetails } = useWorkspaceData(() => `/jobs/${id.value}/recruitment`);
const { data: recruiters, hasNext: moreRecruiters, loadNext: loadRecruiters, loading: recruitersBusy, error: recruiterError } = useWorkspaceData('/team/eligible', { filters: () => ({ job_id: id.value }) });
const { saving, notice, problem, errors, submit } = useOperation();
const validation = useFieldValidation(errors);
const lifecycleErrors = computed(() => validation.pick('action', 'expires_at'));
const recruitmentErrors = computed(() => validation.pick('priority', 'openings', 'assigned_to'));
const form = reactive({ assigned_to: null, priority: JobPriority.Normal, openings: 1 });
const expiresAt = ref('');
const selectedAction = ref('');

watch(details, (value) => {
    if (value) Object.assign(form, { assigned_to: value.assigned_to, priority: value.priority, openings: value.openings });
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
    if (!canRunAction.value) return;
    submit(async () => {
        const action = selectedAction.value;
        if (action === JobCommand.Copy) {
            const result = await duplicateJob(id.value, {}, { params: params.value });
            await router.push(scoped('/employer/jobs/new', { draft_id: result.data.id }));
            return;
        }
        if (action === JobCommand.Publish) {
            await router.push(scoped(`/employer/jobs/${id.value}/edit`));
            return;
        }
        const values = { action };
        if (action === JobCommand.Extend) values.expires_at = new Date(expiresAt.value).toISOString();
        await changeJobLifecycle(id.value, values, { params: params.value });
        selectedAction.value = '';
        await load();
    }, t('employer.ui.vacancy-updated'));
}

function saveDetails() {
    if (!canAssign.value) return;
    submit(async () => {
        await saveMatchingRequirements(id.value, form, { params: params.value });
        await loadDetails();
    }, t('employer.ui.recruitment-details-saved'));
}
</script>

<template>
  <PageHeader :title="job?.title ?? t('common.ui.vacancy-details')" :description="description">
    <template v-if="job" #actions>
      <RouterLink :to="scoped('/employer/jobs')" :class="secondaryButton">{{ t('employer.ui.all-vacancies') }}</RouterLink>
      <RouterLink v-if="job.actions?.includes('matches')" :to="scoped(`/employer/jobs/${id}/matches`)" :class="secondaryButton">{{ t('employer.ui.candidate-matches') }}</RouterLink>
      <RouterLink v-if="job.actions?.includes('edit')" :to="scoped(`/employer/jobs/${id}/edit`)" :class="primaryButton">{{ t('common.ui.edit-vacancy') }}</RouterLink>
    </template>
  </PageHeader>
  <WorkspaceStatus layout="detail" :loading="loading" :error="error" :error-state="errorState" @retry="load">
    <div v-if="job" class="space-y-5">
      <div class="grid grid-cols-2 gap-3 md:grid-cols-3 2xl:grid-cols-6">
        <UiStatCard :label="t('employer.ui.views')" :value="job.views_count" /><UiStatCard :label="t('employer.ui.saved')" :value="details?.saves" />
        <UiStatCard :label="t('navigation.admin.applications')" :value="job.applications_count" /><UiStatCard :label="t('navigation.candidate.interviews')" :value="details?.interviews" />
        <UiStatCard :label="t('employer.ui.offers')" :value="details?.offers" /><UiStatCard :label="t('employer.ui.hired')" :value="details?.hired" />
      </div>
      <OperationNotice :notice="notice" :problem="problem" />
      <div class="grid gap-5" :class="{ 'xl:grid-cols-2': actions.length || details }">
        <section :class="panel" class="ui-section-flow">
          <h2 class="font-semibold">{{ t('employer.ui.vacancy-preview') }}</h2>
          <p class="text-sm text-secondary">{{ t('employer.ui.published-value1-expires-value2', undefined, { value1: (formatDate(job.published_at)), value2: (formatDate(job.expires_at)) }) }}</p>
          <RichTextContent :value="job.form?.description ?? job.description" class="text-sm text-strong" />
          <div v-if="job.form?.hiring_process_document || job.form?.hiring_process" class="ui-section-flow">
            <h3 class="text-card-title">{{ t('editor.hiringProcess') }}</h3>
            <RichTextContent :value="job.form.hiring_process_document ?? job.form.hiring_process" class="text-sm text-strong" />
          </div>
        </section>

        <div v-if="actions.length || details" class="space-y-5">
          <form v-if="actions.length" :class="panel" class="space-y-3" @submit.prevent="lifecycle">
            <h2 class="font-semibold">{{ t('jobs.lifecycle.title') }}</h2>
            <FormErrorSummary :errors="lifecycleErrors" focus-on-error />
            <FormField name="action" :label="t('common.ui.action')" :loading="saving" :error="errors.action" required>
              <FormSelect v-model="selectedAction" :placeholder="t('employer.ui.choose-an-action')"
                :options="actions.map((value) => ({ value, label: t(jobActionLabels[value]) }))" />
            </FormField>
            <FormField name="expires_at" :error="errors.expires_at" :loading="saving" :label="t('employer.ui.new-expiration')" v-if="selectedAction === JobCommand.Extend" required>
              <FormInput v-model="expiresAt" type="datetime-local" />
            </FormField>
            <button type="submit" :class="primaryButton" :disabled="saving || !canRunAction">{{ t('common.ui.apply-action') }}</button>
          </form>

          <form v-if="details" :class="panel" class="space-y-3" @submit.prevent="saveDetails">
            <h2 class="font-semibold">{{ t('employer.ui.recruitment-targets') }}</h2>
            <p v-if="details.remaining !== null" class="text-sm text-secondary">{{ t('employer.ui.value1-open-positions', undefined, { value1: (details.remaining) }) }}</p>
            <FormErrorSummary :errors="recruitmentErrors" focus-on-error />
            <fieldset :disabled="!canAssign || saving" class="grid gap-3 sm:grid-cols-2">
              <FormField name="priority" :label="t('common.ui.priority')" :error="errors.priority" :loading="saving">
                <FormSelect v-model="form.priority" :options="jobPriorities.map((value) => ({ value, label: t('common.priority.' + value) }))" />
              </FormField>
              <FormField :label="t('employer.ui.number-of-openings')" required name="openings" :error="errors.openings" :loading="saving">
                <FormInput v-model.number="form.openings" type="number" min="1" max="10000" />
              </FormField>
              <FormField :label="t('common.ui.responsible-recruiter')" name="assigned_to" :error="errors.assigned_to" :loading="saving" class="sm:col-span-2">
                <FormSelect v-model="form.assigned_to">
                  <template #options>
                    <option :value="null">{{ t('employer.ui.unassigned') }}</option>
                    <option v-for="recruiter in recruiters ?? []" :key="recruiter.id" :value="recruiter.id">{{ recruiter.name }}</option>
                  </template>
                </FormSelect>
              </FormField>
              <button v-if="moreRecruiters" type="button" :class="secondaryButton" :disabled="recruitersBusy" @click="loadRecruiters">
                {{ t('jobs.search.next') }}
              </button>
              <p v-if="recruiterError && recruiters?.length" class="text-sm text-danger" role="alert">{{ recruiterError }}</p>
            </fieldset>
            <button v-if="canAssign" type="submit" :class="secondaryButton" :disabled="saving">{{ t('employer.ui.save-recruitment-targets') }}</button>
          </form>
        </div>
      </div>
      <section v-if="job.history?.length" :class="panel" class="ui-section-flow">
        <h2 class="font-semibold">{{ t('common.ui.change-history') }}</h2>
        <ol class="divide-y divide-subtle text-sm">
          <li v-for="change in job.history" :key="change.id" class="py-2">
            {{ change.action.replaceAll('.', ' ') }} · {{ formatDate(change.created_at) }}
            <span v-if="change.actor_id" class="text-muted"> {{ t('employer.ui.account-value1', undefined, { value1: (change.actor_id) }) }}</span>
            <details v-if="Object.keys(change.meta?.after ?? {}).length" class="mt-1 text-secondary">
              <summary class="cursor-pointer">{{ t('employer.ui.changed-fields') }}</summary>
              <dl class="mt-2 space-y-2 pl-3">
                <div v-for="(value, key) in change.meta.after" :key="key">
                  <dt class="font-medium">{{ humanize(key) }}</dt>
                  <dd class="break-words whitespace-pre-wrap text-secondary">{{ t('employer.ui.previous-value1-updated-value2', undefined, { value1: (change.meta.before?.[key] ?? '—'), value2: (value ?? '—') }) }}</dd>
                </div>
              </dl>
            </details>
            <p v-else-if="change.meta?.fields?.length" class="mt-1 text-secondary">{{ change.meta.fields.map(humanize).join(', ') }}</p>
          </li>
        </ol>
      </section>
    </div>
  </WorkspaceStatus>
</template>
