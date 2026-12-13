<script setup>
import UiRecordList from '@/components/data-display/UiRecordList.vue';
import { pagePath } from '../../../router/pagePath.ts';
import * as apiRoutes from '@/generated/apiRoutes';

import UiIcon from '@/components/icons/UiIcon.vue';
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
const { data, response, loading, error, errorState, load, params, scoped } = useWorkspaceData(apiRoutes.audienceEmployerFavoriteCandidatesIndex(), { filters: () => ({ page: page.value }) });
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
    <template #actions><UiButton variant="secondary" :to="scoped(pagePath('employer.candidate-search'))" class="ui-button workspace-button workspace-button-secondary"><UiIcon name="candidate-search" size="inline" /> {{ t('navigation.employer.candidate-search') }}</UiButton></template>
  </PageHeader>
  <OperationNotice :notice="notice" :problem="problem" />
  <WorkspaceStatus :loading="loading" :error="error" :error-state="errorState" @retry="load">
    <UiRecordList v-if="data?.length" class="divide-y divide-subtle rounded-lg border border-subtle bg-surface" :items="data"
      item-class="flex flex-wrap items-start justify-between gap-2" v-slot="{ item: candidate }">
      <CandidateSummary :candidate="candidate" />
      <UiButton icon="delete" class="m-3" variant="secondary" :disabled="saving" :aria-label="t('common.actions.removeNamed', undefined, { name: candidate.name })"
        @click="remove(candidate.id)">{{ t('common.ui.remove') }}</UiButton>
    </UiRecordList>
    <StateBlock v-else :title="t('employer.workspace.noFavorites')" />
    <UiPagination class="mt-4" :page="page" :last-page="response?.last_page ?? 1" size="md" compact @update:page="page = $event" />
  </WorkspaceStatus>
</template>
