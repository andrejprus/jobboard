<script setup>
import UiIcon from '@/components/icons/UiIcon.vue';
import { formatNumber } from '@/localization/format';
import { useLanguageStore } from '@/stores/language';

defineProps({ job: { type: Object, required: true } });
const { text: t } = useLanguageStore();
const metrics = [
    ['views_count', 'employer.ui.views'],
    ['saves_count', 'employer.ui.saved'],
    ['applications_count', 'navigation.admin.applications'],
    ['interviews_count', 'navigation.candidate.interviews'],
    ['offers_count', 'employer.ui.offers'],
    ['hired_count', 'employer.ui.hired'],
    ['openings', 'employer.jobs.totalOpenings'],
    ['remaining', 'jobForm.ui.open-positions'],
];
</script>

<template>
  <dl class="grid min-w-0 grid-cols-2 gap-x-3 gap-y-2 text-sm sm:gap-x-5">
    <div v-for="[field, label] in metrics" :key="field" class="min-w-0">
      <dt class="wrap-anywhere text-secondary"><UiIcon name="statistics" class="me-1" decorative /> {{ t(label) }}</dt>
      <dd :data-test="`job-metric-${field}`" class="font-semibold tabular-nums text-strong">{{ job[field] == null ? '—' : formatNumber(job[field]) }}</dd>
    </div>
  </dl>
</template>
