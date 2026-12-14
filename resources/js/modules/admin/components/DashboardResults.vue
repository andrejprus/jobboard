<script setup lang="ts">
import { computed } from 'vue';
import UiRegion from '@/components/layouts/UiRegion.vue';
import { useAuthStore } from '@/stores/auth';
import type { AdminDashboardResponse } from '@/types/openapi.generated';
import DashboardHeadline from './DashboardHeadline.vue';
import DashboardRegistrations from './DashboardRegistrations.vue';
import DashboardBreakdowns from './DashboardBreakdowns.vue';
import DashboardHealth from './DashboardHealth.vue';

const props = defineProps<{ data: AdminDashboardResponse['data']; loading: boolean }>();
const auth = useAuthStore();
// An administrator can lose technical access while the overview remains open.
const technical = computed(() => auth.can('admin.technical') ? props.data.technical : undefined);
</script>

<template>
    <UiRegion class="dashboard-results" :aria-busy="loading">
        <DashboardHeadline :metrics="data.metrics" :technical="technical" />
        <DashboardRegistrations :registrations="data.registrations" :trend="data.registration_trend" :pending="data.metrics.companies_pending" />
        <DashboardBreakdowns :data="data" />
        <DashboardHealth v-if="technical" :technical="technical" />
    </UiRegion>
</template>
