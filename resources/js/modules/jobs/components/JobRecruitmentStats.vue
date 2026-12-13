<script setup lang="ts">
import UiStatCard from '@/components/charts/UiStatCard.vue';
import { useLanguageStore } from '@/stores/language';
import type { EmployerJob, JobRecruitmentResponse } from '@/types/openapi.generated';

defineProps<{ job: EmployerJob; details?: JobRecruitmentResponse['data'] | null }>();

const { text: t } = useLanguageStore();
</script>

<template>
  <div class="grid grid-cols-2 gap-3 md:grid-cols-3 2xl:grid-cols-6">
    <UiStatCard :label="t('employer.ui.views')" :value="job.views_count" />
    <UiStatCard :label="t('employer.ui.saved')" :value="details?.saves" />
    <UiStatCard :label="t('navigation.admin.applications')" :value="job.applications_count" />
    <UiStatCard :label="t('navigation.candidate.interviews')" :value="details?.interviews ?? undefined" />
    <UiStatCard :label="t('employer.ui.offers')" :value="details?.offers ?? undefined" />
    <UiStatCard :label="t('employer.ui.hired')" :value="details?.hired ?? undefined" />
  </div>
</template>
