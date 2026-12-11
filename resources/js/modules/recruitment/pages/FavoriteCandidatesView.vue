<script setup>
import CandidateSummary from '@/components/candidates/CandidateSummary.vue';
import OperationNotice from '@/components/feedback/OperationNotice.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import WorkspaceStatus from '@/components/feedback/WorkspaceStatus.vue';
import UiPagination from '@/components/navigation/UiPagination.vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { useOperation, useWorkspaceData } from '@/composables/employerWorkspace';
import { useLanguageStore } from '@/stores/language';
import { ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { removeCandidateFavorite } from '../api/workspace';

const route = useRoute();
const page = ref(1);
watch(() => route.query.company_id, () => { page.value = 1; });
const { data, response, loading, error, errorState, load, params, scoped } = useWorkspaceData('/favorite-candidates', { filters: () => ({ page: page.value }) });
const { saving, problem, notice, submit } = useOperation();
const { text: t } = useLanguageStore();

function remove(candidate) {
    submit(async () => {
        await removeCandidateFavorite(candidate, { params: params.value });
        if (data.value?.length === 1 && page.value > 1) page.value--;
        else await load();
    }, t('employer.workspace.favoriteRemoved'));
}
</script>

<template>
  <PageHeader :title="t('navigation.employer.favorite-candidates')">
    <template #actions><RouterLink :to="scoped('/employer/candidate-search')" class="ui-button workspace-button workspace-button-secondary">{{ t('navigation.employer.candidate-search') }}</RouterLink></template>
  </PageHeader>
  <OperationNotice :notice="notice" :problem="problem" />
  <WorkspaceStatus :loading="loading" :error="error" :error-state="errorState" @retry="load">
    <ul v-if="data?.length" class="divide-y divide-subtle rounded-lg border border-subtle bg-surface">
      <li v-for="candidate in data" :key="candidate.id" class="flex flex-wrap items-start justify-between gap-2">
        <CandidateSummary :candidate="candidate" />
        <UiButton icon="delete" class="m-3" variant="secondary" :disabled="saving" :aria-label="t('common.actions.removeNamed', undefined, { name: candidate.name })"
          @click="remove(candidate.id)">{{ t('common.ui.remove') }}</UiButton>
      </li>
    </ul>
    <StateBlock v-else :title="t('employer.workspace.noFavorites')" />
    <UiPagination class="mt-4" :page="page" :last-page="response?.last_page ?? 1" size="md" compact @update:page="page = $event" />
  </WorkspaceStatus>
</template>
