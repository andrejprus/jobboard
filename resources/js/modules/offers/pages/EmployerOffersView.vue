<script setup>
import UiText from '@/components/ui/UiText.vue';
import UiLink from '@/components/ui/UiLink.vue';
import { pagePath } from '../../../router/pagePath.ts';
import * as apiRoutes from '@/generated/apiRoutes';

import UiAvatar from '@/components/data-display/UiAvatar.vue';
import UiStatusBadge from '@/components/data-display/UiStatusBadge.vue';
import UiDataTable from '@/components/tables/UiDataTable.vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
import { formatDate, useWorkspaceData } from '@/composables/employerWorkspace';
import { useLanguageStore } from '@/stores/language';
import { ref, watch } from 'vue';
import { useRoute } from 'vue-router';

const route = useRoute();
const { text: t } = useLanguageStore();
const page = ref(1);
watch(() => route.query.company_id, () => { page.value = 1; });
const { data, meta, loading, error, errorState, load, scoped } = useWorkspaceData(apiRoutes.audienceEmployerOffersIndex(), { filters: () => ({ page: page.value }) });
const columns = [
    { key: 'title', labelKey: 'navigation.candidate.offers' },
    { key: 'candidate', labelKey: 'common.ui.candidate' },
    { key: 'job', labelKey: 'common.ui.vacancy' },
    { key: 'status', labelKey: 'common.ui.status' },
    { key: 'updated_at', labelKey: 'applications.history.updatedAt' },
];
</script>

<template>
  <PageHeader :title="t('navigation.candidate.offers')" :description="t('employer.workspace.offersIntro')" />
  <UiDataTable table-key="employer.offers" :columns="columns" :rows="data ?? []" :caption="t('navigation.candidate.offers')"
    :loading="loading" :error="error" :error-state="errorState" :empty-title="t('employer.workspace.noOffers')"
    :page="meta.current_page ?? page" :last-page="meta.last_page ?? 1" :total="meta.total ?? null" @retry="load" @update:page="page = $event">
    <template #cell-title="{ row }">
      <UiLink :to="scoped(pagePath('employer.applications.show', { id: row.application_id }), { panel: 'offers' })" purpose="record" class="font-semibold">{{ row.title }}</UiLink>
    </template>
    <template #cell-candidate="{ row }">
      <UiText as="span" inherit v-if="row.candidate" class="inline-flex items-center gap-2">
        <UiAvatar :name="row.candidate" :src="row.candidate_avatar_url" :size="32" decorative />
        <UiText as="span" inherit class="min-w-0 wrap-anywhere">{{ row.candidate }}</UiText>
      </UiText>
    </template>
    <template #cell-status="{ row }">
      <UiStatusBadge :status="row.status" :label="t('offers.status.' + row.status)" />
    </template>
    <template #cell-updated_at="{ row }">{{ formatDate(row.updated_at) }}</template>
  </UiDataTable>
</template>
