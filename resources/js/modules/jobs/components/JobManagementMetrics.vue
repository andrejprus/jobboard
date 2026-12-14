<script setup>
import UiIcon from '@/components/icons/UiIcon.vue';
import { formatNumber } from '@/localization/format';
import { useLanguageStore } from '@/stores/language';

defineProps({ job: { type: Object, required: true } });
const { text: t } = useLanguageStore();
const metrics = [
    ['views_count', 'employer.ui.views', 'view'],
    ['saves_count', 'employer.ui.saved', 'bookmark'],
    ['applications_count', 'navigation.admin.applications', 'resume'],
    ['interviews_count', 'navigation.candidate.interviews', 'interview'],
    ['offers_count', 'employer.ui.offers', 'briefcase'],
    ['hired_count', 'employer.ui.hired', 'confirm'],
    ['openings', 'employer.jobs.totalOpenings', 'jobs'],
    ['remaining', 'jobForm.ui.open-positions', 'candidates'],
];
</script>

<template>
  <dl class="employer-job-metrics">
    <div v-for="[field, label, icon] in metrics" :key="field" class="flex min-w-0 items-center justify-between gap-2">
      <dt class="flex min-w-0 items-center gap-1 wrap-anywhere text-secondary"><UiIcon :name="icon" class="shrink-0" decorative />{{ t(label) }}</dt>
      <dd :data-test="`job-metric-${field}`" class="font-semibold tabular-nums text-strong">{{ job[field] == null ? '—' : formatNumber(job[field]) }}</dd>
    </div>
  </dl>
</template>
