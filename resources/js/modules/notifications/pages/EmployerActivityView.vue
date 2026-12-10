<script setup>
import { readEmployerNotification } from '@/modules/notifications/api';
import { refreshWorkspaceIndicators } from '@/composables/useWorkspaceIndicators';
import { ref, watch } from 'vue';
import CursorControls from '@/components/navigation/CursorControls.vue';
import UiDataTable from '@/components/tables/UiDataTable.vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import OperationNotice from '../../../components/feedback/OperationNotice.vue';
import { useLanguageStore } from '@/stores/language';
import { formatDate, secondaryButton, useCompanyContext, useOperation, useWorkspaceData } from '../../../composables/employerWorkspace';

const cursor = ref(null);
const { companyId } = useCompanyContext();
watch(companyId, () => { cursor.value = null; }, { flush: 'sync' });

const language = useLanguageStore();
const { data, meta, loading, error, load, params, scoped } = useWorkspaceData('/notifications', {
    filters: () => ({ pagination: 'cursor', ...(cursor.value ? { cursor: cursor.value } : {}) }),
});
const { saving, problem, submit } = useOperation();
const columns = [
    { key: 'action', labelKey: 'employer.ui.update' }, { key: 'actor', labelKey: 'employer.ui.by' }, { key: 'created_at', labelKey: 'employer.ui.when' }, { key: 'read_at', labelKey: 'employer.ui.read-status' },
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
        await readEmployerNotification(id, {}, { params: params.value });
        refreshWorkspaceIndicators();
        await load();
    });
}

function target(row) {
    if (row.subject_type === 'application') return scoped(`/employer/applications/${row.subject_id}`);
    if (row.subject_type === 'interview') return scoped('/employer/calendar');
    if (row.subject_type === 'task') return scoped('/employer/tasks');
    return null;
}

const { text: uiText } = useLanguageStore();
</script>

<template>
  <PageHeader :title="uiText('employer.ui.hiring-updates')" :description="meta.unread ? uiText('employer.activity.unreadCount', undefined, { count: meta.unread }) : ''" />
  <OperationNotice class="mb-4" :problem="problem" />
  <UiDataTable :columns="columns" :rows="data ?? []" :caption="uiText('employer.ui.recruitment-updates')" :loading="loading" :error="error"
    :empty-title="uiText('employer.ui.no-hiring-updates-recorded')" @retry="load">
    <template #cell-action="{ row }">
      <div v-if="row.subject_type === 'notification'" class="space-y-1">
        <p class="font-medium text-strong">{{ row.title }}</p>
        <RichTextContent :value="row.message_document ?? row.message" class="text-secondary" />
      </div>
      <RouterLink v-else-if="target(row)" :to="target(row)" class="font-medium text-info hover:underline">{{ actionLabel(row.action) }}</RouterLink>
      <span v-else>{{ actionLabel(row.action) }}</span>
    </template>
    <template #cell-actor="{ row }">{{ row.actor ?? '—' }}</template>
    <template #cell-created_at="{ row }">{{ formatDate(row.created_at) }}</template>
    <template #cell-read_at="{ row }">
      <span v-if="row.read_at" class="text-muted">{{ uiText('employer.ui.read') }}</span>
      <button v-else type="button" :class="secondaryButton" :disabled="saving" @click="markRead(row.id)">{{ uiText('employer.ui.mark-read') }}</button>
    </template>
  </UiDataTable>
  <CursorControls :previous="Boolean(meta.prev_cursor)" :next="Boolean(meta.next_cursor)" :busy="loading" class="mt-4"
    @previous="cursor = meta.prev_cursor" @next="cursor = meta.next_cursor" />
</template>
