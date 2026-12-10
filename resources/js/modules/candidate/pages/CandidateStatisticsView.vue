<script setup>
import PageHeader from '@/components/ui/PageHeader.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import { useCandidateResource } from '@/composables/candidateWorkspace';
import { loadCandidateStatistics } from '@/modules/candidate/api';
import CandidateActivityMetrics from '@/modules/candidate/components/CandidateActivityMetrics.vue';
import { useLanguageStore } from '@/stores/language';

const { text: t } = useLanguageStore();
const { data, busy, error, refresh } = useCandidateResource(loadCandidateStatistics);
</script>

<template>
    <PageHeader :title="t('dashboard.candidate.statistics')" :description="t('dashboard.candidate.statisticsDescription')" />
    <StateBlock v-if="busy" state="loading" />
    <StateBlock v-else-if="error" state="error" :message="error" :action-label="t('jobs.search.retry')" @action="refresh()" />
    <CandidateActivityMetrics v-else-if="data" :stats="data" />
</template>
