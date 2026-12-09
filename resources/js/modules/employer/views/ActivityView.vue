<script setup>
import { ref } from 'vue';
import DataTable from '@/components/tables/DataTable.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import OperationNotice from '../components/OperationNotice.vue';
import { useLanguageStore } from '@/stores/language';
import { employerApi } from '../api';
import { formatDate, secondaryButton, useOperation, useWorkspaceData } from '../workspace';

const page = ref(1);
const language = useLanguageStore();
const { data, meta, loading, error, load, params, scoped } = useWorkspaceData('/notifications', { filters: () => ({ page: page.value }) });
const { saving, problem, submit } = useOperation();
const columns = [
    { key: 'action', label: 'Update' }, { key: 'actor', label: 'By' }, { key: 'created_at', label: 'When' }, { key: 'read_at', label: 'Read status' },
];
const labels = {
    'team.added': 'Team member added', 'team.updated': 'Team member updated', 'company.updated': 'Company profile updated',
    'pipeline.stages_updated': 'Pipeline stages updated', 'application.assigned': 'Applicant assigned',
    'interview.scheduled': 'Interview scheduled', 'interview.rescheduled': 'Interview rescheduled',
    'interview.cancelled': 'Interview cancelled', 'interview.completed': 'Interview completed',
    'interview.responded': 'Candidate answered an interview invitation',
    'job.recruitment_updated': 'Vacancy recruitment targets updated', 'task.created': 'Task created',
    'task.updated': 'Task updated', 'scorecard.saved': 'Scorecard saved',
    'application.received': 'New application received', 'task.due': 'Task due',
};
const actionLabel = (action) => language.text(`offers.activity.${action}`, labels[action] ?? action);

function markRead(id) {
    submit(async () => {
        await employerApi.patch(`/notifications/${id}/read`, {}, { params: params.value });
        await load();
    });
}

function target(row) {
    if (row.subject_type === 'application') return scoped(`/employer/applications/${row.subject_id}`);
    if (row.subject_type === 'interview') return scoped('/employer/calendar');
    if (row.subject_type === 'task') return scoped('/employer/tasks');
    return null;
}
</script>

<template>
  <PageHeader title="Hiring updates" :description="meta.unread ? `${meta.unread} unread updates in this workspace` : ''" />
  <OperationNotice class="mb-4" :problem="problem" />
  <DataTable :columns="columns" :rows="data ?? []" caption="Recruitment updates" :loading="loading" :error="error"
    :page="meta.current_page ?? page" :last-page="meta.last_page ?? 1" :total="meta.total ?? null"
    empty-title="No hiring updates recorded" @retry="load" @update:page="page = $event">
    <template #cell-action="{ row }">
      <RouterLink v-if="target(row)" :to="target(row)" class="font-medium text-info hover:underline">{{ actionLabel(row.action) }}</RouterLink>
      <span v-else>{{ actionLabel(row.action) }}</span>
    </template>
    <template #cell-actor="{ row }">{{ row.actor ?? '—' }}</template>
    <template #cell-created_at="{ row }">{{ formatDate(row.created_at) }}</template>
    <template #cell-read_at="{ row }">
      <span v-if="row.read_at" class="text-muted">Read</span>
      <button v-else type="button" :class="secondaryButton" :disabled="saving" @click="markRead(row.id)">Mark read</button>
    </template>
  </DataTable>
</template>
