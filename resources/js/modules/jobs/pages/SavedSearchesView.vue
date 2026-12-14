<script setup>
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import { useConfirmation } from '@/composables/useConfirmation';
import UiText from '@/components/ui/UiText.vue';
import SavedSearchList from '../components/SavedSearchList.vue';
import { ref, watch } from 'vue';
import UiButton from '@/components/ui/UiButton.vue';
import { deleteSavedSearch, listSavedSearches } from '@/modules/jobs/api/candidateJobs';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import PageHeader from '@/components/layouts/PageHeader.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import UiPagination from '@/components/navigation/UiPagination.vue';
import { button, useCandidateResource, useMutation } from '../../../composables/candidateWorkspace';

const auth = useAuthStore();
const { confirmation, runConfirmed, dismiss } = useConfirmation();
const { data, meta, busy, error, errorState, refresh } = useCandidateResource((page) => listSavedSearches({ params: { page } }));
const { saving, issue, notice, mutate } = useMutation();

function remove(id) {
    const search = data.value.find((row) => row.id === id);
    if (!search || saving.value) return;
    runConfirmed(() => ({
        title: uiText('confirmation.account.removeSearch'), description: search.title,
        confirmLabel: uiText('common.ui.remove'), confirmIcon: 'delete',
    }), async () => await mutate(async () => {
        await deleteSavedSearch(id);
        await refresh(data.value.length === 1 ? Math.max(1, meta.value.current_page - 1) : meta.value.current_page);
    }, uiText('employer.workspace.searchRemoved')) || issue.value);
}

const editor = ref();
function renamed(id, title) {
    data.value = data.value.map(row => row.id === id ? { ...row, title } : row);
}
const language = useLanguageStore();
const { text: uiText } = language;
watch(() => auth.user?.id, () => {
    dismiss();
    editor.value = undefined;
    data.value = null;
    issue.value = notice.value = '';
    if (auth.isSeeker) refresh();
});
watch(() => editor.value?.locale ?? language.current, () => refresh(meta.value.current_page ?? 1));
</script>

<template>
    <PageHeader :title="uiText('navigation.candidate.saved-searches')" :description="uiText('candidate.discovery.emptyHint')">
        <template #actions>
            <UiButton icon="forward" variant="secondary" :to="{ name: 'candidate.saved-matches' }" :class="button">{{ uiText('candidate.dashboard.viewSavedSearchMatches') }}</UiButton>
            <UiButton icon="jobs" variant="secondary" :to="{ name: 'candidate.jobs' }" :class="button">{{ uiText('navigation.candidate.jobs') }}</UiButton>
        </template>
    </PageHeader>
    <UiText inherit v-if="issue && !confirmation.open" role="alert" class="mb-3 text-sm text-danger">{{ issue }}</UiText>
    <UiText inherit v-if="notice" role="status" class="mb-3 text-sm text-success">{{ notice }}</UiText>
    <StateBlock v-if="busy && !data?.length" state="loading" />
    <StateBlock v-else-if="error" :state="errorState" :message="error" :action-label="uiText('jobs.search.retry')" @action="refresh()" />
    <StateBlock v-else-if="!data?.length" :title="uiText('candidate.ui.no-saved-searches')" :message="uiText('candidate.savedSearches.emptyHint')" />
    <SavedSearchList v-else :searches="data" :saving="saving || busy || confirmation.open" :editing="editor?.id" @remove="remove" @renamed="renamed"
        @editing="editor = $event == null ? undefined : { id: $event, locale: language.current }" />
    <UiPagination class="mt-5" :page="meta.current_page" :last-page="meta.last_page" :loading="busy" :disabled="!!editor" size="md" compact @update:page="refresh" />
    <UiConfirmDialog v-bind="confirmation" />
</template>
