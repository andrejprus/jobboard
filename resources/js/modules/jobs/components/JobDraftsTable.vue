<script setup>
import { pagePath } from '../../../router/pagePath.ts';
import * as apiRoutes from '@/generated/apiRoutes';

import { useLanguageStore } from '@/stores/language';
import { ref, watch } from 'vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiDataTable from '@/components/tables/UiDataTable.vue';
import UiLink from '@/components/ui/UiLink.vue';
import { jobEditorApi } from '../api/editor';
import { formatDate, useOperation, useWorkspaceData } from '@/composables/employerWorkspace';

const props = defineProps({ newOnly: Boolean, search: { type: String, default: '' } });
const page = ref(1);
const deleting = ref(null);
const opened = ref(false);
const { data, meta, loading, error, errorState, load, params, scoped } = useWorkspaceData(apiRoutes.audienceEmployerJobFormDraftsIndex(), { filters: () => ({
    page: page.value, new_only: props.newOnly ? 1 : undefined, search: props.search || undefined,
}) });
watch(() => [props.search, params.value.company_id], () => {
    page.value = 1;
    opened.value = false;
    deleting.value = null;
}, { flush: 'sync' });
const { saving, problem, submit } = useOperation();
const columns = [{ key: 'title', labelKey: 'jobForm.ui.vacancy-draft' }, { key: 'updated_at', labelKey: 'jobForm.ui.last-edited' }, { key: 'actions', labelKey: 'common.ui.actions' }];

function ask(row) {
    problem.value = '';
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
        if (meta.value.last_page && page.value > meta.value.last_page) page.value = meta.value.last_page;
    });
}

function editor(row) {
    return scoped(row.job_id ? pagePath('employer.jobs.edit', { id: row.job_id }) : pagePath('employer.jobs.new'), { draft_id: row.id });
}

const { text: uiText } = useLanguageStore();
</script>

<template>
  <UiDataTable table-key="employer.job-drafts" :columns="columns" :rows="data ?? []" :loading="loading" :error="error" :error-state="errorState" :caption="uiText('jobForm.ui.your-vacancy-drafts')"
    :page="meta.current_page ?? page" :last-page="meta.last_page ?? 1" :total="meta.total ?? null" :empty-title="uiText('jobForm.ui.no-saved-drafts')"
    @retry="load" @update:page="page = $event">
    <template #cell-title="{ row }">
      <UiLink purpose="record" :to="editor(row)" class="inline-flex items-center gap-2 wrap-anywhere font-semibold text-info underline">
        <UiIcon name="draft" class="shrink-0" decorative />{{ row.title || uiText('jobForm.draft.untitled') }}
      </UiLink>
    </template>
    <template #cell-updated_at="{ row }"><time class="tabular-nums text-secondary" :datetime="row.updated_at">{{ formatDate(row.updated_at) }}</time></template>
    <template #cell-actions="{ row }"><UiButton icon="delete" variant="ghost" size="sm" aria-haspopup="dialog" @click="ask(row)">{{ uiText('jobForm.ui.delete-draft') }}</UiButton></template>
  </UiDataTable>
  <UiConfirmDialog v-model:open="opened" :title="uiText('jobForm.ui.delete-vacancy-draft')" :description="[deleting?.title, uiText('jobForm.draft.deleteConfirmation')].filter(Boolean).join(' · ')" confirm-icon="delete"
    :confirm-label="uiText('jobForm.ui.delete-draft')" :loading="saving" :close-on-confirm="false" :error="problem" @confirm="remove" />
</template>
