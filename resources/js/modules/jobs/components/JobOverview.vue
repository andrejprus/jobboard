<script setup lang="ts">
import type { PublicJob } from '@/types/openapi.generated';
import { formatDate } from '@/localization/format';
import { useLanguageStore } from '@/stores/language';
import UiHeading from '@/components/ui/UiHeading.vue';
import JobSalary from '@/components/jobs/JobSalary.vue';
import UiDescriptionList from '@/components/data-display/UiDescriptionList.vue';

defineProps<{
    job: PublicJob;
    facts: { key: string; label: string; value: string }[];
    salary?: string;
    postedAt?: string;
}>();
const language = useLanguageStore();
const { text: t } = language;
</script>

<template>
  <section v-if="facts.length || salary" class="job-detail-panel" aria-labelledby="job-overview">
    <div v-if="salary" class="space-y-1 border-b border-subtle pb-3 tabular-nums">
      <UiHeading as="h2" size="sm" id="job-compensation">{{ t('jobs.detail.compensation') }}</UiHeading>
      <JobSalary :source="job.form?.salary" :legacy="job.salary_range" :currency="job.currency" />
    </div>
    <UiHeading as="h2" size="sm" id="job-overview">{{ t('jobs.detail.overview') }}</UiHeading>
    <UiDescriptionList :items="facts">
      <template #value="{ item }">
        <time v-if="item.key === 'posted' && postedAt" :datetime="postedAt" :title="formatDate(postedAt, { dateStyle: 'medium' }, language.current)">{{ item.value }}</time>
        <span v-else>{{ item.value }}</span>
      </template>
    </UiDescriptionList>
  </section>
</template>
