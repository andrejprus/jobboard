<script setup>
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiText from '@/components/ui/UiText.vue';
import { RecruitmentDocuments } from '@/modules/media/components/documents';
import { pagePath } from '../../../router/pagePath.ts';
import * as apiRoutes from '@/generated/apiRoutes';

import UiButton from '@/components/ui/UiButton.vue';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import { useConfirmation } from '@/composables/useConfirmation';
import { useDraftGuard } from '@/composables/useDraftGuard';
import UiForm from '@/components/forms/UiForm.vue';
import { richTextFromPlain } from '@/components/forms/richTextContent';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import FormErrorSummary from '@/components/forms/FormErrorSummary.vue';
import { FormInput } from '@/components/forms';
import { TaskPriority, TaskStatus } from '@/generated/enums';
import { useFieldValidation } from '@/components/forms/validationErrors';
import { createRecruitmentTask, updateRecruitmentTask } from '@/modules/recruitment/api';
import { defineAsyncComponent, computed, inject, reactive, ref, watch } from 'vue';
import { matchedRouteKey, onBeforeRouteUpdate } from 'vue-router';
import { useAuthStore } from '@/stores/auth';
import UiDataTable from '@/components/tables/UiDataTable.vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
import FormField from '@/components/forms/FormField.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import { useLanguageStore } from '@/stores/language';
import OperationNotice from '../../../components/feedback/OperationNotice.vue';
import { formatDate, panel, primaryButton, secondaryButton, useOperation, useWorkspaceData } from '../../../composables/employerWorkspace';

const FormRichTextEditor = defineAsyncComponent(() => import('@/components/forms/FormRichTextEditor.vue'));

const page = ref(1);
const filter = ref('');
const editing = ref(null);
const auth = useAuthStore();
const language = useLanguageStore();
const form = reactive({ title: '', description: '', priority: TaskPriority.Normal, status: TaskStatus.Open, job_id: null, application_id: null, assigned_to: null, due_at: '' });
const { data, meta, loading, error, errorState, load, params, scoped } = useWorkspaceData(apiRoutes.audienceEmployerTasksIndex(), { filters: () => ({ page: page.value, status: filter.value || undefined }) });
const { data: jobs } = useWorkspaceData(apiRoutes.audienceEmployerJobsIndex(), { filters: () => ({ per_page: 50 }) });
const { data: applications } = useWorkspaceData(() => form.job_id ? apiRoutes.audienceEmployerApplicationsIndex() : null, { filters: () => ({ job_id: form.job_id, per_page: 50 }) });
const { data: recruiters, hasNext: moreRecruiters, loadNext: loadRecruiters, loading: recruitersBusy, error: recruiterError } = useWorkspaceData(() => form.job_id ? apiRoutes.audienceEmployerTeamEligible() : null, { filters: () => ({ job_id: form.job_id, ability: 'tasks.manage' }) });
const { saving, notice, problem, errors, submit } = useOperation();
const validation = useFieldValidation(errors);
const columns = [{ key: 'title', labelKey: 'employer.ui.task' }, { key: 'status', labelKey: 'common.ui.status' }, { key: 'priority', labelKey: 'common.ui.priority' }, { key: 'due_at', labelKey: 'employer.ui.due' }, { key: 'actions', labelKey: 'common.ui.actions' }];

const values = computed(() => JSON.stringify({
    ...form, description: typeof form.description === 'string' ? richTextFromPlain(form.description) : form.description,
}));
const baseline = ref(values.value);
const dirty = computed(() => values.value !== baseline.value);
const dialog = useConfirmation();
const { confirmation, canLeave } = useDraftGuard(() => dirty.value, () => saving.value, dialog);
if (inject(matchedRouteKey, null)?.value) {
    onBeforeRouteUpdate((next, previous) => next.query.company_id === previous.query.company_id || canLeave());
}
watch([() => params.value.company_id, () => auth.user?.id], () => {
    dialog.cancel();
    setTask(null);
});

async function edit(row) {
    if (await canLeave()) setTask(row);
}

function setTask(row) {
    editing.value = row?.id ?? null;
    errors.value = {};
    problem.value = '';
    notice.value = '';
    const date = row?.due_at ? new Date(row.due_at) : null;
    form.title = row?.title ?? '';
    form.description = row?.description_document ?? row?.description ?? '';
    form.priority = row?.priority ?? TaskPriority.Normal;
    form.status = row?.status ?? TaskStatus.Open;
    form.job_id = row?.job_id ?? null;
    form.application_id = row?.application_id ?? null;
    form.assigned_to = row?.assigned_to ?? null;
    form.due_at = date ? new Date(date.getTime() - date.getTimezoneOffset() * 60000).toISOString().slice(0, 16) : '';
    baseline.value = values.value;
}

function save() {
    submit(async () => {
        const { description, ...values } = form;
        const input = { ...values, due_at: form.due_at ? new Date(form.due_at).toISOString() : null };
        if (typeof description === 'string') input.description = description || null;
        else input.description_document = description;
        if (editing.value) await updateRecruitmentTask(editing.value, input, { params: params.value });
        else await createRecruitmentTask(input, { params: params.value });
        setTask(null);
        await load();
    }, uiText('employer.ui.task-saved'));
}

function complete(id) {
    submit(async () => {
        await updateRecruitmentTask(id, { status: TaskStatus.Done }, { params: params.value });
        await load();
    }, uiText('employer.ui.task-completed'));
}

const { text: uiText } = useLanguageStore();
const statusLabels = {
    [TaskStatus.Open]: 'employer.tasks.status.open',
    [TaskStatus.InProgress]: 'employer.ui.in-progress',
    [TaskStatus.Done]: 'employer.ui.done',
};
const taskStatusLabel = (status) => uiText(statusLabels[status]);
const priorityLabel = (priority) => uiText(`common.priority.${priority}`);
const statusOptions = computed(() => Object.values(TaskStatus).map(value => ({ value, label: taskStatusLabel(value) })));
const priorityOptions = computed(() => Object.values(TaskPriority).map(value => ({ value, label: priorityLabel(value) })));
</script>

<template>
  <PageHeader :title="uiText('employer.ui.recruitment-tasks')" :description="uiText('employer.tasks.intro')" />
  <OperationNotice class="mb-4" :notice="notice" :problem="problem" />
  <UiRegion layout="sidebar">
    <UiRegion>
      <FormField icon="verification" class="mb-4 max-w-xs" :label="uiText('common.ui.status')">
        <FormSelect v-model="filter" :options="statusOptions" :placeholder="uiText('employer.ui.all-tasks')" @update:model-value="page = 1" />
      </FormField>
      <UiDataTable table-key="employer.tasks" :columns="columns" :rows="data ?? []" :caption="uiText('employer.ui.company-tasks')" :loading="loading" :error="error" :error-state="errorState"
        :page="meta.current_page ?? page" :last-page="meta.last_page ?? 1" :total="meta.total ?? null" @retry="load" @update:page="page = $event">
        <template #cell-title="{ row }">
          <UiButton unstyled type="button" class="font-semibold text-info hover:underline" :disabled="saving" :aria-haspopup="dirty ? 'dialog' : undefined" @click="edit(row)"><UiIcon name="edit" size="inline" /> {{ row.title }}</UiButton>
          <RichTextContent v-if="row.description" :value="row.description_document ?? row.description" class="mt-1 text-xs text-secondary" />
          <UiText inherit v-if="row.assignee?.name" class="mt-2 flex items-center gap-2 text-sm text-secondary">
            <UiAvatar :name="row.assignee.name" :src="row.assignee.avatar_url" :size="24" decorative />
            <UiText as="span" inherit class="min-w-0 wrap-anywhere">{{ uiText('employer.ui.assignee') }} · {{ row.assignee.name }}</UiText>
          </UiText>
          <RecruitmentDocuments subject="task" :owner="row.id" :company-id="params.company_id" class="mt-2" />
        </template>
        <template #cell-status="{ row }">{{ taskStatusLabel(row.status) }}</template>
        <template #cell-priority="{ row }">{{ priorityLabel(row.priority) }}</template>
        <template #cell-due_at="{ row }">{{ formatDate(row.due_at) }}</template>
        <template #cell-actions="{ row }">
          <UiButton v-if="row.application_id" :to="scoped(pagePath('employer.applications.show', { id: row.application_id }))" icon="document" variant="ghost" size="sm">{{ uiText('common.ui.application') }}</UiButton>
          <UiButton unstyled v-if="row.status !== TaskStatus.Done" type="button" class="text-xs font-semibold text-info" :disabled="saving" @click="complete(row.id)"><UiIcon name="confirm" size="inline" /> {{ uiText('employer.ui.complete') }}</UiButton>
        </template>
      </UiDataTable>
    </UiRegion>

    <UiForm :validation-route="editing ? 'audience.employer.tasks.update' : 'audience.employer.tasks.store'" :validation-values="form" v-if="!error" :class="panel" class="ui-editor-form" @submit="save">
      <FormErrorSummary :errors="errors" focus-on-error />
      <UiHeading as="h2" class="ui-editor-heading"><UiIcon name="lucide:list-checks" decorative />{{ editing ? uiText('employer.ui.edit-task') : uiText('employer.ui.new-task') }}</UiHeading>
      <FormField :label="uiText('common.ui.title')" required name="title" :error="validation.messages('title')" :loading="saving">
        <FormInput v-model="form.title" maxlength="150" />
      </FormField>
      <FormField id="recruitment-task-description" name="description_document" :error="errors.description_document ?? errors.description" :label="language.text('editor.taskDescription')" :disabled="saving">
        <FormRichTextEditor v-model="form.description" format="json" />
      </FormField>
      <FormField icon="calendar" :label="uiText('employer.ui.due-date')" name="due_at" :error="validation.messages('due_at')" :loading="saving">
        <FormInput v-model="form.due_at" type="datetime-local" />
      </FormField>
      <FormField name="priority" :label="uiText('common.ui.priority')" :error="validation.messages('priority')" :loading="saving">
        <FormSelect v-model="form.priority" :options="priorityOptions" />
      </FormField>
      <FormField name="status" :label="uiText('common.ui.status')" :error="validation.messages('status')" :loading="saving">
        <FormSelect v-model="form.status" :options="statusOptions" />
      </FormField>
      <FormField :label="uiText('employer.ui.associated-vacancy')" name="job_id" :error="validation.messages('job_id')" :loading="saving">
        <FormSelect v-model="form.job_id" @change="form.application_id = null; form.assigned_to = null" :placeholder="uiText('employer.ui.no-vacancy')" :empty-value="null"
          :options="(jobs ?? []).map(({ id, title }) => ({ value: id, label: title }))" />
      </FormField>
      <FormField :label="uiText('employer.ui.associated-application')" v-if="form.job_id" name="application_id" :error="validation.messages('application_id')" :loading="saving">
        <FormSelect v-model="form.application_id" :placeholder="uiText('employer.ui.no-application')" :empty-value="null"
          :options="(applications ?? []).map(({ id, candidate }) => ({ value: id, label: candidate.name }))" />
      </FormField>
      <FormField icon="candidates" :label="uiText('employer.ui.assignee')" v-if="form.job_id" name="assigned_to" :error="validation.messages('assigned_to')" :loading="saving">
        <FormSelect v-model="form.assigned_to" :placeholder="uiText('employer.ui.unassigned')" :empty-value="null"
          :options="recruiters ?? []" />
      </FormField>
      <UiButton variant="secondary" v-if="moreRecruiters" type="button" :class="secondaryButton" :disabled="recruitersBusy" @click="loadRecruiters">
        <UiIcon name="forward" size="inline" /> {{ language.text('jobs.search.next') }}
      </UiButton>
      <UiText inherit v-if="recruiterError && recruiters?.length" class="text-sm text-danger" role="alert">{{ recruiterError }}</UiText>
      <UiRegion class="ui-editor-actions">
        <UiButton type="submit" :class="primaryButton" :loading="saving"><UiIcon name="save" size="inline" /> {{ uiText('employer.ui.save-task') }}</UiButton>
        <UiButton variant="secondary" v-if="editing" type="button" :class="secondaryButton" :disabled="saving" :aria-haspopup="dirty ? 'dialog' : undefined" @click="edit(null)"><UiIcon name="close" size="inline" /> {{ uiText('editor.cancel') }}</UiButton>
      </UiRegion>
    </UiForm>
  </UiRegion>
  <UiConfirmDialog v-bind="confirmation" />
</template>
