<script setup>
import { reactive, ref } from 'vue';
import DataTable from '@/components/tables/DataTable.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import OperationNotice from '../components/OperationNotice.vue';
import { employerApi } from '../api';
import { field, formatDate, humanize, panel, primaryButton, secondaryButton, useOperation, useWorkspaceData } from '../workspace';

const page = ref(1);
const filter = ref('');
const editing = ref(null);
const form = reactive({ title: '', description: '', priority: 'normal', status: 'open', job_id: null, application_id: null, assigned_to: null, due_at: '' });
const { data, meta, loading, error, load, params, scoped } = useWorkspaceData('/tasks', { filters: () => ({ page: page.value, status: filter.value || undefined }) });
const { data: jobs } = useWorkspaceData('/jobs', { filters: () => ({ per_page: 50 }) });
const { data: applications } = useWorkspaceData(() => form.job_id ? '/applications' : null, { filters: () => ({ job_id: form.job_id, per_page: 50 }) });
const { data: recruiters } = useWorkspaceData(() => form.job_id ? '/team/eligible' : null, { filters: () => ({ job_id: form.job_id, ability: 'tasks.manage' }) });
const { saving, notice, problem, submit } = useOperation();
const columns = [{ key: 'title', label: 'Task' }, { key: 'status', label: 'Status' }, { key: 'priority', label: 'Priority' }, { key: 'due_at', label: 'Due' }, { key: 'actions', label: 'Actions' }];

function edit(row) {
    editing.value = row?.id ?? null;
    const date = row?.due_at ? new Date(row.due_at.replace(' ', 'T') + 'Z') : null;
    form.title = row?.title ?? '';
    form.description = row?.description ?? '';
    form.priority = row?.priority ?? 'normal';
    form.status = row?.status ?? 'open';
    form.job_id = row?.job_id ?? null;
    form.application_id = row?.application_id ?? null;
    form.assigned_to = row?.assigned_to ?? null;
    form.due_at = date ? new Date(date.getTime() - date.getTimezoneOffset() * 60000).toISOString().slice(0, 16) : '';
}

function save() {
    submit(async () => {
        const input = { ...form, due_at: form.due_at ? new Date(form.due_at).toISOString() : null };
        if (editing.value) await employerApi.patch(`/tasks/${editing.value}`, input, { params: params.value });
        else await employerApi.post('/tasks', input, { params: params.value });
        edit(null);
        await load();
    }, 'Task saved.');
}

function complete(id) {
    submit(async () => {
        await employerApi.patch(`/tasks/${id}`, { status: 'done' }, { params: params.value });
        await load();
    }, 'Task completed.');
}
</script>

<template>
  <PageHeader title="Recruitment tasks" description="Assign follow-ups and track what is due." />
  <OperationNotice class="mb-4" :notice="notice" :problem="problem" />
  <div class="grid items-start gap-5 xl:grid-cols-[1.4fr_1fr]">
    <div>
      <label class="mb-4 block max-w-xs space-y-1 text-sm"><span>Status</span>
        <select v-model="filter" :class="field" @change="page = 1">
          <option value="">All tasks</option><option value="open">Open</option><option value="in_progress">In progress</option><option value="done">Done</option>
        </select>
      </label>
      <DataTable :columns="columns" :rows="data ?? []" caption="Company tasks" :loading="loading" :error="error"
        :page="meta.current_page ?? page" :last-page="meta.last_page ?? 1" :total="meta.total ?? null" @retry="load" @update:page="page = $event">
        <template #cell-title="{ row }">
          <button type="button" class="font-semibold text-primary-700 hover:underline" @click="edit(row)">{{ row.title }}</button>
          <p v-if="row.description" class="mt-1 text-xs text-gray-600">{{ row.description }}</p>
        </template>
        <template #cell-status="{ row }">{{ humanize(row.status) }}</template>
        <template #cell-priority="{ row }">{{ humanize(row.priority) }}</template>
        <template #cell-due_at="{ row }">{{ formatDate(row.due_at) }}</template>
        <template #cell-actions="{ row }">
          <RouterLink v-if="row.application_id" :to="scoped(`/employer/applications/${row.application_id}`)" class="block text-xs text-primary-700">Application</RouterLink>
          <button v-if="row.status !== 'done'" type="button" class="text-xs font-semibold text-primary-700" :disabled="saving" @click="complete(row.id)">Complete</button>
        </template>
      </DataTable>
    </div>

    <form v-if="!error" :class="panel" class="space-y-3" @submit.prevent="save">
      <h2 class="font-semibold">{{ editing ? 'Edit task' : 'New task' }}</h2>
      <label class="block space-y-1 text-sm"><span>Title</span><input v-model="form.title" :class="field" required maxlength="150"></label>
      <label class="block space-y-1 text-sm"><span>Description</span><textarea v-model="form.description" :class="field" rows="3" maxlength="4000" /></label>
      <label class="block space-y-1 text-sm"><span>Due date</span><input v-model="form.due_at" :class="field" type="datetime-local"></label>
      <label class="block space-y-1 text-sm">
        <span>Priority</span>
        <select v-model="form.priority" :class="field"><option v-for="priority in ['low', 'normal', 'high', 'urgent']" :key="priority" :value="priority">{{ humanize(priority) }}</option></select>
      </label>
      <label class="block space-y-1 text-sm">
        <span>Status</span>
        <select v-model="form.status" :class="field"><option v-for="status in ['open', 'in_progress', 'done']" :key="status" :value="status">{{ humanize(status) }}</option></select>
      </label>
      <label class="block space-y-1 text-sm">
        <span>Associated vacancy</span>
        <select v-model="form.job_id" :class="field" @change="form.application_id = null; form.assigned_to = null">
          <option :value="null">No vacancy</option><option v-for="job in jobs ?? []" :key="job.id" :value="job.id">{{ job.title }}</option>
        </select>
      </label>
      <label v-if="form.job_id" class="block space-y-1 text-sm">
        <span>Associated application</span>
        <select v-model="form.application_id" :class="field">
          <option :value="null">No application</option><option v-for="item in applications ?? []" :key="item.id" :value="item.id">{{ item.candidate.name }}</option>
        </select>
      </label>
      <label v-if="form.job_id" class="block space-y-1 text-sm">
        <span>Assignee</span>
        <select v-model="form.assigned_to" :class="field">
          <option :value="null">Unassigned</option><option v-for="recruiter in recruiters ?? []" :key="recruiter.id" :value="recruiter.id">{{ recruiter.name }}</option>
        </select>
      </label>
      <div class="flex gap-2">
        <button type="submit" :class="primaryButton" :disabled="saving">Save task</button>
        <button v-if="editing" type="button" :class="secondaryButton" @click="edit(null)">Cancel</button>
      </div>
    </form>
  </div>
</template>
