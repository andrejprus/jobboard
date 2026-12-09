<script setup>
import { ref } from 'vue';
import { UiButton, UiConfirmDialog, UiDataTable, UiHeading, UiLink } from '@/components/ui';
import { employerApi } from '../api';
import { useOperation, useWorkspaceData } from '../workspace';

const page = ref(1);
const deleting = ref(null);
const opened = ref(false);
const { data, meta, loading, error, load, params, scoped } = useWorkspaceData('/job-form/drafts', { filters: () => ({ page: page.value }) });
const { saving, problem, submit } = useOperation();
const columns = [{ key: 'title', label: 'Vacancy draft' }, { key: 'updated_at', label: 'Last edited' }, { key: 'actions', label: 'Actions' }];

function ask(row) {
    deleting.value = row;
    opened.value = true;
}

function remove() {
    if (!deleting.value) return;
    submit(async () => {
        await employerApi.delete(`/job-form/drafts/${deleting.value.id}`, { params: params.value, data: { revision: deleting.value.revision } });
        opened.value = false;
        deleting.value = null;
        await load();
    });
}

function editor(row) {
    return scoped(row.job_id ? `/employer/jobs/${row.job_id}/edit` : '/employer/jobs/new', { draft_id: row.id });
}
</script>

<template>
  <header class="mb-5 flex flex-wrap items-center justify-between gap-3">
    <UiHeading as="h1">My vacancy drafts</UiHeading>
    <UiButton :to="scoped('/employer/jobs/new')">Create vacancy</UiButton>
  </header>
  <UiDataTable :columns="columns" :rows="data ?? []" :loading="loading" :error="error" caption="Your vacancy drafts"
    :page="meta.current_page ?? page" :last-page="meta.last_page ?? 1" :total="meta.total ?? null" empty-title="No saved drafts"
    @retry="load" @update:page="page = $event">
    <template #cell-title="{ row }"><UiLink :to="editor(row)">{{ row.title || 'Untitled vacancy' }}</UiLink></template>
    <template #cell-actions="{ row }"><UiButton variant="ghost" size="sm" @click="ask(row)">Delete draft</UiButton></template>
  </UiDataTable>
  <UiConfirmDialog v-model:open="opened" title="Delete vacancy draft?" description="The saved draft will be removed."
    confirm-label="Delete draft" :loading="saving" :close-on-confirm="false" @confirm="remove">
    <p v-if="problem" role="alert" class="text-sm text-danger">{{ problem }}</p>
  </UiConfirmDialog>
</template>
