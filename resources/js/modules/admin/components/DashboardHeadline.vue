<script setup lang="ts">
import { computed, useId } from 'vue';
import UiStatCard from '@/components/charts/UiStatCard.vue';
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import type { AdminDashboardResponse } from '@/types/openapi.generated';
import type { IconName } from '@/components/icons/registry';
import type { PageName } from '@/router/pagePath';

type Summary = AdminDashboardResponse['data'];
type Card = {
    route: PageName;
    ability: string;
    label: string;
    value: number;
    icon: IconName;
    tone?: 'warning' | 'danger';
};

const props = defineProps<Pick<Summary, 'metrics' | 'technical'>>();
const auth = useAuthStore();
const { text: t } = useLanguageStore();
const id = useId();
const cards = computed(() => {
    const { metrics, technical } = props;
    const items: Card[] = [
        { route: 'admin.users', ability: 'admin.users', label: t('navigation.admin.users'), value: metrics.users, icon: 'candidates' },
        { route: 'admin.companies', ability: 'admin.companies', label: t('navigation.admin.companies'), value: metrics.companies, icon: 'companies' },
        { route: 'admin.jobs', ability: 'admin.jobs', label: t('admin.dashboard.activeJobs'), value: metrics.jobs_active, icon: 'jobs' },
        { route: 'admin.applications', ability: 'admin.jobs', label: t('navigation.admin.applications'), value: metrics.applications, icon: 'lucide:file-user' },
        { route: 'admin.moderation', ability: 'admin.moderation', label: t('admin.dashboard.openComplaints'), value: metrics.reports_open, icon: 'flag', tone: 'warning' },
    ];
    if (technical) items.push({
        route: 'admin.monitoring', ability: 'admin.technical', label: t('admin.ui.api-errors'),
        value: technical.error_requests, icon: 'error', tone: 'danger',
    });
    return items;
});
</script>

<template>
    <UiRegion class="dashboard-headline" :data-count="cards.length">
        <UiStatCard v-for="item in cards" :key="item.route" class="dashboard-stat"
            :icon="item.icon" :label="item.label" :value="item.value" :data-tone="item.value > 0 ? item.tone : undefined">
            <template v-if="auth.can(item.ability)" #label>
                <UiButton unstyled :to="{ name: item.route }" icon="chevron-right" class="dashboard-stat-link"
                    :aria-describedby="id + item.route">{{ item.label }}</UiButton>
            </template>
            <template #value="{ formatted }"><span :id="id + item.route">{{ formatted }}</span></template>
        </UiStatCard>
    </UiRegion>
</template>
