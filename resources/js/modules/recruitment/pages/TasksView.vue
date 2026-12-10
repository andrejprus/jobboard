<script setup>
import { TaskPriority, TaskStatus } from '@/generated/enums';
import FormError from '@/components/forms/FormError.vue';
import { useFieldValidation } from '@/components/forms/validationErrors';
import { createRecruitmentTask, updateRecruitmentTask } from '@/modules/recruitment/api';
import { computed, reactive, ref } from 'vue';
import UiDataTable from '@/components/tables/UiDataTable.vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
import FormField from '@/components/forms/FormField.vue';
import FormRichTextEditor from '@/components/forms/FormRichTextEditor.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import { useLanguageStore } from '@/stores/language';
import OperationNotice from '../../../components/feedback/OperationNotice.vue';
import { field, formatDate, panel, primaryButton, secondaryButton, useOperation, useWorkspaceData } from '../../../composables/employerWorkspace';

const page = ref(1);
const filter = ref('');
const editing = ref(null);
const language = useLanguageStore();
const form = reactive({ title: '', description: '', priority: TaskPriority.Normal, status: TaskStatus.Open, job_id: null, application_id: null, assigned_to: null, due_at: '' });
const { data, meta, loading, error, load, params, scoped } = useWorkspaceData('/tasks', { filters: () => ({ page: page.value, status: filter.value || undefined }) });
const { data: jobs } = useWorkspaceData('/jobs', { filters: () => ({ per_page: 50 }) });
const { data: applications } = useWorkspaceData(() => form.job_id ? '/applications' : null, { filters: () => ({ job_id: form.job_id, per_page: 50 }) });
const { data: recruiters, hasNext: moreRecruiters, loadNext: loadRecruiters, loading: recruitersBusy, error: recruiterError } = useWorkspaceData(() => form.job_id ? '/team/eligible' : null, { filters: () => ({ job_id: form.job_id, ability: 'tasks.manage' }) });
const { saving, notice, problem, errors, submit } = useOperation();
const validation = useFieldValidation(errors);
const columns = [{ key: 'title', labelKey: 'employer.ui.task' }, { key: 'status', labelKey: 'common.ui.status' }, { key: 'priority', labelKey: 'common.ui.priority' }, { key: 'due_at', labelKey: 'employer.ui.due' }, { key: 'actions', labelKey: 'common.ui.actions' }];

function edit(row) {
    editing.value = row?.id ?? null;
    const date = row?.due_at ? new Date(row.due_at.replace(' ', 'T') + 'Z') : null;
    form.title = row?.title ?? '';
    form.description = row?.description_document ?? row?.description ?? '';
    form.priority = row?.priority ?? TaskPriority.Normal;
    form.status = row?.status ?? TaskStatus.Open;
    form.job_id = row?.job_id ?? null;
    form.application_id = row?.application_id ?? null;
    form.assigned_to = row?.assigned_to ?? null;
    form.due_at = date ? new Date(date.getTime() - date.getTimezoneOffset() * 60000).toISOString().slice(0, 16) : '';
}

function save() {
    submit(async () => {
        const { description, ...values } = form;
        const input = { ...values, due_at: form.due_at ? new Date(form.due_at).toISOString() : null };
        if (typeof description === 'string') input.description = description || null;
        else input.description_document = description;
        if (editing.value) await updateRecruitmentTask(editing.value, input, { params: params.value });
        else await createRecruitmentTask(input, { params: params.value });
        edit(null);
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
  <div class="grid items-start gap-5 xl:layout-main-side">
    <div>
      <label class="mb-4 block max-w-xs space-y-1 text-sm"><span>{{ uiText('common.ui.status') }}</span>
        <FormSelect v-model="filter" :options="statusOptions" :placeholder="uiText('employer.ui.all-tasks')" @update:model-value="page = 1" />
      </label>
      <UiDataTable :columns="columns" :rows="data ?? []" :caption="uiText('employer.ui.company-tasks')" :loading="loading" :error="error"
        :page="meta.current_page ?? page" :last-page="meta.last_page ?? 1" :total="meta.total ?? null" @retry="load" @update:page="page = $event">
        <template #cell-title="{ row }">
          <button type="button" class="font-semibold text-info hover:underline" @click="edit(row)">{{ row.title }}</button>
          <RichTextContent v-if="row.description" :value="row.description_document ?? row.description" class="mt-1 text-xs text-secondary" />
        </template>
        <template #cell-status="{ row }">{{ taskStatusLabel(row.status) }}</template>
        <template #cell-priority="{ row }">{{ priorityLabel(row.priority) }}</template>
        <template #cell-due_at="{ row }">{{ formatDate(row.due_at) }}</template>
        <template #cell-actions="{ row }">
          <RouterLink v-if="row.application_id" :to="scoped(`/employer/applications/${row.application_id}`)" class="block text-xs text-info">{{ uiText('common.ui.application') }}</RouterLink>
          <button v-if="row.status !== TaskStatus.Done" type="button" class="text-xs font-semibold text-info" :disabled="saving" @click="complete(row.id)">{{ uiText('employer.ui.complete') }}</button>
        </template>
      </UiDataTable>
    </div>

    <form v-if="!error" :class="panel" class="space-y-3" @submit.prevent="save">
      <h2 class="font-semibold">{{ editing ? uiText('employer.ui.edit-task') : uiText('employer.ui.new-task') }}</h2>
      <label class="block space-y-1 text-sm"><span>{{ uiText('common.ui.title') }}</span><input v-model="form.title" v-bind="validation.attrs('title')" :class="field" required maxlength="150"></label>
      <FormError :id="validation.id('title')" :messages="validation.messages('title')" />
      <FormField id="recruitment-task-description" name="description" :error="errors.description_document ?? errors.description" :label="language.text('editor.taskDescription')" :disabled="saving">
        <FormRichTextEditor v-model="form.description" format="json" />
      </FormField>
      <label class="block space-y-1 text-sm"><span>{{ uiText('employer.ui.due-date') }}</span><input v-model="form.due_at" v-bind="validation.attrs('due_at')" :class="field" type="datetime-local"></label>
      <FormError :id="validation.id('due_at')" :messages="validation.messages('due_at')" />
      <label class="block space-y-1 text-sm">
        <span>{{ uiText('common.ui.priority') }}</span>
        <FormSelect v-model="form.priority" v-bind="validation.attrs('priority')" :options="priorityOptions" />
      </label>
      <FormError :id="validation.id('priority')" :messages="validation.messages('priority')" />
      <label class="block space-y-1 text-sm">
        <span>{{ uiText('common.ui.status') }}</span>
        <FormSelect v-model="form.status" v-bind="validation.attrs('status')" :options="statusOptions" />
      </label>
      <FormError :id="validation.id('status')" :messages="validation.messages('status')" />
      <label class="block space-y-1 text-sm">
        <span>{{ uiText('employer.ui.associated-vacancy') }}</span>
        <select v-model="form.job_id" v-bind="validation.attrs('job_id')" :class="field" @change="form.application_id = null; form.assigned_to = null">
          <option :value="null">{{ uiText('employer.ui.no-vacancy') }}</option><option v-for="job in jobs ?? []" :key="job.id" :value="job.id">{{ job.title }}</option>
        </select>
      </label>
      <FormError :id="validation.id('job_id')" :messages="validation.messages('job_id')" />
      <label v-if="form.job_id" class="block space-y-1 text-sm">
        <span>{{ uiText('employer.ui.associated-application') }}</span>
        <select v-model="form.application_id" v-bind="validation.attrs('application_id')" :class="field">
          <option :value="null">{{ uiText('employer.ui.no-application') }}</option><option v-for="item in applications ?? []" :key="item.id" :value="item.id">{{ item.candidate.name }}</option>
        </select>
      </label>
      <FormError :id="validation.id('application_id')" :messages="validation.messages('application_id')" />
      <label v-if="form.job_id" class="block space-y-1 text-sm">
        <span>{{ uiText('employer.ui.assignee') }}</span>
        <select v-model="form.assigned_to" v-bind="validation.attrs('assigned_to')" :class="field">
          <option :value="null">{{ uiText('employer.ui.unassigned') }}</option><option v-for="recruiter in recruiters ?? []" :key="recruiter.id" :value="recruiter.id">{{ recruiter.name }}</option>
        </select>
      </label>
      <FormError :id="validation.id('assigned_to')" :messages="validation.messages('assigned_to')" />
      <button v-if="moreRecruiters" type="button" :class="secondaryButton" :disabled="recruitersBusy" @click="loadRecruiters">
        {{ language.text('jobs.search.next') }}
      </button>
      <p v-if="recruiterError && recruiters?.length" class="text-sm text-danger" role="alert">{{ recruiterError }}</p>
      <div class="flex gap-2">
        <button type="submit" :class="primaryButton" :disabled="saving">{{ uiText('employer.ui.save-task') }}</button>
        <button v-if="editing" type="button" :class="secondaryButton" @click="edit(null)">{{ uiText('editor.cancel') }}</button>
      </div>
    </form>
  </div>
</template>
