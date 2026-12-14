<script setup>
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiText from '@/components/ui/UiText.vue';
import UiRecordList from '@/components/data-display/UiRecordList.vue';
import { pagePath } from '../../../router/pagePath.ts';
import * as apiRoutes from '@/generated/apiRoutes';

import OperationNotice from '@/components/feedback/OperationNotice.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import WorkspaceStatus from '@/components/feedback/WorkspaceStatus.vue';
import UiPagination from '@/components/navigation/UiPagination.vue';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiLink from '@/components/ui/UiLink.vue';
import { formatDate, panel, secondaryButton, useOperation, useWorkspaceData } from '@/composables/employerWorkspace';
import { useLanguageStore } from '@/stores/language';
import { ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { removeSavedCandidateSearch } from '../api/workspace';

const route = useRoute();
const language = useLanguageStore();
const page = ref(1);
const deleting = ref(null);
watch(() => route.query.company_id, () => { page.value = 1; deleting.value = null; });
const { data, meta, loading, error, errorState, load, params, scoped } = useWorkspaceData(apiRoutes.audienceEmployerSavedSearchesIndex(), { locale: () => language.current, filters: () => ({ page: page.value }) });
const { saving, problem, notice, submit } = useOperation();
const { text: t } = useLanguageStore();

function remove() {
    const record = deleting.value;
    if (!record) return;
    submit(async () => {
        await removeSavedCandidateSearch(record.id, { params: params.value });
        deleting.value = null;
        if (data.value?.length === 1 && page.value > 1) page.value--;
        else await load();
    }, t('employer.workspace.searchRemoved'));
}
</script>

<template>
  <PageHeader :title="t('navigation.employer.alerts')">
    <template #actions>
      <UiButton icon="notifications" variant="secondary" :to="scoped(pagePath('employer.alerts'))">{{ t('common.ui.resume-alerts') }}</UiButton>
      <UiButton icon="candidate-search" variant="secondary" :to="scoped(pagePath('employer.candidate-search'))" :class="secondaryButton">{{ t('navigation.employer.candidate-search') }}</UiButton></template>
  </PageHeader>
  <OperationNotice :notice="notice" :problem="problem" />
  <WorkspaceStatus :loading="loading" :error="error" :error-state="errorState" @retry="load">
    <UiRecordList v-if="data?.length" :class="panel" class="divide-y divide-subtle" :items="data"
      item-class="flex flex-wrap items-start justify-between gap-3 py-3" v-slot="{ item: search }">
      <UiRegion class="min-w-0 wrap-anywhere">
        <UiLink :to="scoped(pagePath('employer.candidate-search'), { search_id: String(search.id) })" purpose="record" class="font-semibold">{{ search.name }}</UiLink>
        <UiText inherit v-if="search.filters?.search" class="text-sm text-secondary">{{ search.filters.search }}</UiText>
        <UiText inherit v-if="search.filter_labels?.length" class="text-sm text-secondary">{{ search.filter_labels.map(({ label }) => label).join(' · ') }}</UiText>
        <UiText as="time" inherit :datetime="search.created_at" class="text-xs text-muted">{{ formatDate(search.created_at) }}</UiText>
      </UiRegion>
      <UiButton icon="delete" variant="secondary" :disabled="saving" :aria-label="t('common.actions.removeNamed', undefined, { name: search.name })"
        aria-haspopup="dialog" @click="problem = ''; deleting = search">{{ t('common.ui.remove') }}</UiButton>
    </UiRecordList>
    <StateBlock v-else :title="t('employer.workspace.noSearches')" />
    <UiPagination class="mt-4" :page="page" :last-page="meta.last_page ?? 1" size="md" compact @update:page="page = $event" />
  </WorkspaceStatus>
  <UiConfirmDialog :open="deleting !== null" :title="t('common.actions.removeNamed', undefined, { name: deleting?.name })"
    :description="t('confirmation.hiring.removeSearch')" :error="problem" confirm-icon="delete"
    :confirm-label="t('common.ui.remove')" :cancel-label="t('editor.cancel')" :close-on-confirm="false"
    :loading="saving" @update:open="!$event && (deleting = null)" @confirm="remove" />
</template>
