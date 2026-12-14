<script setup>
import * as apiRoutes from '@/generated/apiRoutes';

import { pagePath } from '../../../router/pagePath.ts';
import UiForm from '@/components/forms/UiForm.vue';
import { JobCommand, JobFormIntent } from '@/generated/enums';
import { computed, ref, useId, watch } from 'vue';
import { useRouter } from 'vue-router';
import { bulkChangeJobLifecycle, changeJobLifecycle, duplicateJob, saveMatchingRequirements } from '@/modules/jobs/api';
import { useLanguageStore } from '@/stores/language';
import { formatJobSalary } from '@/modules/jobs/utils/jobPresentation';
import { formatDate, useOperation, useWorkspaceData } from '@/composables/employerWorkspace';
import FormDatePicker from '@/components/forms/FormDatePicker.vue';
import FormField from '@/components/forms/FormField.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import OperationNotice from '@/components/feedback/OperationNotice.vue';
import WorkspaceStatus from '@/components/feedback/WorkspaceStatus.vue';
import JobClosingDialog from './JobClosingDialog.vue';
import UiModal from '@/components/overlays/UiModal.vue';
import UiButton from '@/components/ui/UiButton.vue';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import { jobActionIcons, jobActionLabels, jobBulkActions } from '../utils/management';

const props = defineProps({
    job: { type: Object, default: null },
    ids: { type: Array, default: () => [] },
    bulkAction: { type: String, default: '' },
});
const emit = defineEmits(['close', 'updated']);
const router = useRouter();
const formId = useId();
const language = useLanguageStore();
const { text: t } = language;
const action = ref(props.bulkAction || '');
const expires = ref('');
const assignee = ref(props.job?.recruiter?.id ?? null);
const { saving, problem, errors, submit } = useOperation();
const preview = useWorkspaceData(() => action.value === 'preview' && props.job?.id ? apiRoutes.audienceEmployerJobsShow(props.job.id) : null);
const recruiters = useWorkspaceData(() => action.value === 'assign' ? apiRoutes.audienceEmployerTeamEligible() : null,
    { filters: () => ({ job_id: props.job?.id }) });
const { params, scoped } = preview;
const query = { ...params.value };
const recruiterOptions = computed(() => {
    const eligible = recruiters.data.value ?? [];
    const current = props.job?.recruiter;
    return [
        ...eligible.map(({ id, name }) => ({ value: id, label: name })),
        ...(!current || eligible.some(({ id }) => id === current.id) ? [] : [{ value: current.id, label: current.name }]),
    ];
});
const title = computed(() => action.value ? t(jobActionLabels[action.value]) : t('common.ui.actions'));
const isBulk = computed(() => props.ids.length > 0);
const closing = computed(() => [JobCommand.Close, JobCommand.Archive].includes(action.value));
const needsConfirmation = computed(() => jobBulkActions.includes(action.value));
const confirming = computed(() => action.value === 'assign' || needsConfirmation.value);
const salary = computed(() => formatJobSalary(
    props.job?.salary, props.job?.salary_range, props.job?.currency, language.current, t,
));

watch(action, () => {
    expires.value = '';
    assignee.value = props.job?.recruiter?.id ?? null;
});

function choose(next) {
    const id = props.job.id;
    const target = {
        edit: () => scoped(pagePath('employer.jobs.edit', { id })),
        [JobCommand.Publish]: () => scoped(pagePath('employer.jobs.edit', { id }), { intent: JobFormIntent.Publish }),
        applications: () => scoped(pagePath('employer.candidates'), { job_id: String(id) }),
        statistics: () => scoped(pagePath('employer.analytics'), { job_id: String(id) }),
    }[next];
    if (target) {
        emit('close');
        return router.push(target());
    }
    action.value = next;
    if (next === JobCommand.Copy) {
        return submit(async () => {
            const result = await duplicateJob(id, {}, { params: query });
            emit('close');
            await router.push(scoped(pagePath('employer.jobs.new'), { draft_id: String(result.data.id) }));
        });
    }
}

function apply() {
    return submit(async () => {
        if (action.value === 'assign') {
            await saveMatchingRequirements(props.job.id, { assigned_to: assignee.value }, { params: query });
        } else {
            const values = { action: action.value };
            if (action.value === JobCommand.Extend) {
                const end = new Date(`${expires.value}T23:59:59`);
                values.expires_at = end.toISOString();
            }
            if (isBulk.value) await bulkChangeJobLifecycle({ ...values, job_ids: props.ids }, { params: query });
            else await changeJobLifecycle(props.job.id, values, { params: query });
        }
        emit('updated', action.value === 'assign'
            ? t('employer.ui.recruiter-assignment-saved')
            : isBulk.value ? t('employer.jobs.bulkCompleted', undefined, { count: props.ids.length }) : t('employer.ui.vacancy-updated'));
    });
}
</script>

<template>
  <JobClosingDialog v-if="closing" :action="action" :job="job" :count="ids.length" :error="problem" :saving="saving"
    @cancel="emit('close')" @confirm="apply" />
  <UiModal v-else open scrollable :editor-icon="jobActionIcons[action] || 'more'" :title="title" :description="job?.title" :close-label="t('common.ui.close')" :busy="saving" @close="emit('close')">
    <div v-if="!action" class="grid grid-cols-1 gap-2 sm:grid-cols-2">
      <UiButton :icon="jobActionIcons[name]" v-for="name in job.actions" :key="name" :aria-haspopup="[JobCommand.Close, JobCommand.Archive].includes(name) ? 'dialog' : undefined" variant="secondary" @click="choose(name)">{{ t(jobActionLabels[name]) }}</UiButton>
    </div>
    <WorkspaceStatus v-else-if="action === 'preview'" :loading="preview.loading.value" :error="preview.error.value" :error-state="preview.errorState.value" @retry="preview.load">
      <div v-if="preview.data.value" class="space-y-3">
        <p class="wrap-anywhere text-secondary">{{ [job.location, salary].filter(Boolean).join(' · ') }}</p>
        <p class="text-sm text-secondary">{{ t(`jobs.lifecycle.${job.lifecycle}`) }} · {{ formatDate(job.expires_at) }}</p>
        <RichTextContent :value="preview.data.value.form?.description ?? preview.data.value.description" class="wrap-anywhere text-strong" />
      </div>
    </WorkspaceStatus>
    <UiForm v-else-if="confirming" :id="formId" class="ui-editor-form"
      :validation-route="action === 'assign' ? 'audience.employer.jobs.recruitment.update' : isBulk ? 'audience.employer.jobs.bulk-actions' : 'audience.employer.jobs.action'"
      :validation-values="{ action, assigned_to: assignee, expires_at: expires }" @submit="apply">
      <p v-if="isBulk" class="text-secondary">{{ t('employer.jobs.selectionCount', undefined, { count: ids.length }) }}</p>
      <template v-if="action === 'assign'">
        <FormField name="assigned_to" icon="candidates" id="job-manage-recruiter" :label="t('common.ui.responsible-recruiter')" :error="errors.assigned_to">
          <FormSelect searchable v-model="assignee" :options="recruiterOptions" :empty-value="null" :placeholder="t('employer.ui.unassigned')" :disabled="saving || recruiters.loading.value || Boolean(recruiters.error.value)" />
        </FormField>
        <p v-if="recruiters.error.value" class="text-sm text-danger" role="alert">{{ recruiters.error.value }}</p>
        <UiButton icon="refresh" v-if="recruiters.error.value" variant="secondary" @click="recruiters.load">{{ t('jobs.search.retry') }}</UiButton>
        <UiButton icon="forward" v-if="recruiters.hasNext.value" variant="secondary" :disabled="recruiters.loading.value" @click="recruiters.loadNext">
          {{ t('jobs.search.next') }}
        </UiButton>
      </template>
      <FormField name="expires_at" icon="calendar" v-if="action === JobCommand.Extend" id="job-manage-expiration" :label="t('employer.ui.new-expiration')" :error="errors.expires_at" required>
        <FormDatePicker v-model="expires" :disabled="saving" />
      </FormField>
      <OperationNotice :notice="''" :problem="problem" />
    </UiForm>
    <template v-else-if="action === JobCommand.Copy">
      <p v-if="saving" role="status">{{ t('common.ui.loading') }}</p>
      <OperationNotice :notice="''" :problem="problem" />
      <UiButton icon="refresh" v-if="problem" variant="secondary" @click="choose(JobCommand.Copy)">{{ t('jobs.search.retry') }}</UiButton>
    </template>
    <template v-if="confirming" #footer>
        <UiButton icon="close" variant="secondary" :disabled="saving" @click="emit('close')">{{ t('editor.cancel') }}</UiButton>
        <UiButton :icon="jobActionIcons[action]" :form="formId" type="submit" :loading="saving" :loading-label="t('common.ui.loading')"
          :disabled="action === 'assign' && (recruiters.loading.value || Boolean(recruiters.error.value)) || action === JobCommand.Extend && !expires">
          {{ action === 'assign' ? t('employer.ui.assign-recruiter') : t('common.ui.apply-action') }}
        </UiButton>
    </template>
  </UiModal>
</template>
