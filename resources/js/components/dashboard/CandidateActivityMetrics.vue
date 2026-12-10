<script setup>
import UiStatCard from '@/components/charts/UiStatCard.vue';
import { activityMetrics } from '@/composables/candidateWorkspace';
import { useLanguageStore } from '@/stores/language';

defineProps({ stats: { type: Object, required: true } });

const { text: t } = useLanguageStore();
</script>

<template>
    <section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4" :aria-label="t('dashboard.candidate.statistics')">
        <UiStatCard v-for="metric in activityMetrics" :key="metric.key"
            :label="t(metric.label)" :value="stats[metric.key]" :hint="t(metric.hint)" />
    </section>
</template>
