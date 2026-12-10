<script setup>
import { useLanguageStore } from '@/stores/language';
import { ref } from 'vue';
import { UiButton, UiConfirmDialog, UiDataTable, UiHeading, UiLink } from '@/components/ui';
import { jobEditorApi } from '../api/editor';
import { useOperation, useWorkspaceData } from '../../../composables/employerWorkspace';

const page = ref(1);
const deleting = ref(null);
const opened = ref(false);
const { data, meta, loading, error, load, params, scoped } = useWorkspaceData('/job-form/drafts', { filters: () => ({ page: page.value }) });
const { saving, problem, submit } = useOperation();
const columns = [{ key: 'title', labelKey: 'jobForm.ui.vacancy-draft' }, { key: 'updated_at', labelKey: 'jobForm.ui.last-edited' }, { key: 'actions', labelKey: 'common.ui.actions' }];

function ask(row) {
    deleting.value = row;
    opened.value = true;
}

function remove() {
    if (!deleting.value) return;
    submit(async () => {
        await jobEditorApi.deleteDraft(deleting.value.id, deleting.value.revision, { params: params.value });
        opened.value = false;
        deleting.value = null;
        await load();
    });
}

function editor(row) {
    return scoped(row.job_id ? `/employer/jobs/${row.job_id}/edit` : '/employer/jobs/new', { draft_id: row.id });
}

const { text: uiText } = useLanguageStore();
</script>

<template>
  <header class="mb-5 flex flex-wrap items-center justify-between gap-3">
    <UiHeading as="h1">{{ uiText('jobForm.ui.my-vacancy-drafts') }}</UiHeading>
    <UiButton :to="scoped('/employer/jobs/new')">{{ uiText('common.ui.create-vacancy') }}</UiButton>
  </header>
  <UiDataTable :columns="columns" :rows="data ?? []" :loading="loading" :error="error" :caption="uiText('jobForm.ui.your-vacancy-drafts')"
    :page="meta.current_page ?? page" :last-page="meta.last_page ?? 1" :total="meta.total ?? null" :empty-title="uiText('jobForm.ui.no-saved-drafts')"
    @retry="load" @update:page="page = $event">
    <template #cell-title="{ row }"><UiLink :to="editor(row)">{{ row.title || uiText('jobForm.draft.untitled') }}</UiLink></template>
    <template #cell-actions="{ row }"><UiButton variant="ghost" size="sm" @click="ask(row)">{{ uiText('jobForm.ui.delete-draft') }}</UiButton></template>
  </UiDataTable>
  <UiConfirmDialog v-model:open="opened" :title="uiText('jobForm.ui.delete-vacancy-draft')" :description="uiText('jobForm.draft.deleteConfirmation')"
    :confirm-label="uiText('jobForm.ui.delete-draft')" :loading="saving" :close-on-confirm="false" @confirm="remove">
    <p v-if="problem" role="alert" class="text-sm text-danger">{{ problem }}</p>
  </UiConfirmDialog>
</template>
