<script setup lang="ts">
import UiRegion from '@/components/layouts/UiRegion.vue';
import QualityReportPanel from '@/modules/settings/components/QualityReportPanel.vue';
import QualityDatasetsPanel from '@/modules/settings/components/QualityDatasetsPanel.vue';
import { computed } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import StateBlock from '@/components/feedback/StateBlock.vue';
import AdminPageHeader from '@/modules/admin/components/AdminPageHeader.vue';
import { errorMessage } from '@/localization/apiErrors';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import type { AccountResponse } from '@/types/openapi.generated';
import { loadPlatformQuality } from '@/modules/settings/quality/api';

const auth = useAuthStore();
const language = useLanguageStore();
const { text: t } = language;

const { data, error, isPending, isFetching, refetch } = useQuery({
    queryKey: computed(() => ['admin', (auth.user as AccountResponse['data'] | null)?.id, language.current, 'platform-quality'] as const),
    queryFn: ({ signal }) => loadPlatformQuality({ signal }),
    select: (result) => result.data,
    gcTime: 0,
    retry: false,
});
</script>

<template>
  <UiRegion as="section" class="space-y-5">
    <AdminPageHeader :title="t('platform_quality.title')" :description="t('platform_quality.description')" />
    <StateBlock v-if="isPending" state="loading" />
    <StateBlock v-else-if="error" state="error" :message="errorMessage(error)" :action-label="t('common.retry')" @action="refetch()" />
    <template v-else-if="data">
      <QualityDatasetsPanel :datasets="data.datasets" :observed-at="data.observed_at" :fetching="isFetching" @refresh="refetch()" />
      <QualityReportPanel :report="data.latest_report" />
    </template>
  </UiRegion>
</template>
