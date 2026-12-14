<script setup lang="ts">
import { computed, defineAsyncComponent } from 'vue';
import MetricBreakdown from '@/components/dashboard/MetricBreakdown.vue';
import type { IconName } from '@/components/icons/registry';
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import { formatDate, formatNumber } from '@/localization/format';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import type { AdminDashboardResponse, CountedLabel } from '@/types/openapi.generated';

const UiChart = defineAsyncComponent(() => import('@/components/charts/UiChart.vue'));
type Summary = AdminDashboardResponse['data'];
const props = defineProps<{
    registrations: Summary['registrations'];
    trend: Summary['registration_trend'];
    pending: number;
}>();
const auth = useAuthStore();
const language = useLanguageStore();
const { text: t } = language;

const months = computed(() => props.trend.map(({ label, value }) => ({
    label: formatDate(label, { month: 'short' }, language.current) || label,
    detailLabel: formatDate(label, { month: 'long', year: 'numeric' }, language.current) || label,
    value,
})));
const periods = computed<(CountedLabel & { icon: IconName })[]>(() => [
    { icon: 'time', label: t('admin.ui.today'), value: props.registrations.today },
    { icon: 'lucide:calendar-days', label: t('admin.ui.this-week'), value: props.registrations.week },
    { icon: 'calendar', label: t('admin.ui.this-month'), value: props.registrations.month },
    { icon: 'lucide:calendar-range', label: t('admin.ui.this-year'), value: props.registrations.year },
]);
</script>

<template>
    <UiRegion class="dashboard-registrations">
        <UiChart class="dashboard-trend" :title="t('admin.ui.registrations-by-month')" :data="months"
            bar-class="fill-info" :height="180" show-table-control />
        <UiRegion class="dashboard-registration-summary">
            <MetricBreakdown icon="register" :title="t('admin.ui.new-registrations')" :rows="periods" />
            <UiCard variant="surface" class="dashboard-verification">
                <UiHeading as="h2" size="sm">{{ t('admin.ui.verification-queue') }}</UiHeading>
                <strong class="tabular-nums text-strong">{{ formatNumber(pending, undefined, language.current) }}</strong>
                <UiButton v-if="auth.can('admin.companies')" :to="{ name: 'admin.verification' }" icon="verification" variant="secondary" size="sm">
                    {{ t('admin.ui.review-companies') }}
                </UiButton>
            </UiCard>
        </UiRegion>
    </UiRegion>
</template>
