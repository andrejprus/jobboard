<script setup lang="ts">
import StateBlock from '@/components/feedback/StateBlock.vue';
import { useLanguageStore } from '@/stores/language';
import { useAdminDashboard } from '../composables/useAdminDashboard';
import AdminDashboardFilters from './AdminDashboardFilters.vue';
import DashboardResults from './DashboardResults.vue';

const { text: t } = useLanguageStore();
const { data, loading, error, load, requested, apply } = useAdminDashboard();
</script>

<template>
    <AdminDashboardFilters :selection="requested" :loading="loading" :apply="apply" />
    <StateBlock v-if="error" state="error" :message="error" :action-label="t('common.retry')" @action="load" />
    <StateBlock v-else-if="loading && !data" state="loading" layout="dashboard" />
    <DashboardResults v-else-if="data" :data="data" :loading="loading" />
</template>
