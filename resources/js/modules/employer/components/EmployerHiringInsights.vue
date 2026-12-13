<script setup>
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiDescriptionItem from '@/components/data-display/UiDescriptionItem.vue';
import { pagePath } from '../../../router/pagePath.ts';
import UiHeading from '@/components/ui/UiHeading.vue';
import { defineAsyncComponent, computed } from 'vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiLink from '@/components/ui/UiLink.vue';
import { formatDate as localizedDate, formatNumber } from '@/localization/format';
import { useLanguageStore } from '@/stores/language';
import { panel } from '@/composables/employerWorkspace';

const props = defineProps({ insights: Object, canViewJobs: Boolean, scoped: Function });
const language = useLanguageStore();
const { text: t } = language;

const UiChart = defineAsyncComponent(() => import('@/components/charts/UiChart.vue'));
const number = (value) => formatNumber(value, undefined, language.current);
const rate = (value) => value == null ? '—' : formatNumber(value / 100, { style: 'percent', maximumFractionDigits: 1 }, language.current);
const conversion = computed(() => rate(props.insights?.application_conversion_rate));
const trends = [
    { key: 'publications', title: 'employer.dashboard.publicationTrend', unit: 'employer.ui.vacancies' },
    { key: 'applications', title: 'employer.dashboard.applicationTrend', unit: 'employer.dashboard.applications' },
    { key: 'hires', title: 'employer.dashboard.hiringTrend', unit: 'employer.ui.hires' },
];

function trend(field) {
    return (props.insights?.trend ?? []).filter((row) => Number.isFinite(row[field])).map(({ month, ...counts }) => {
        const [year, monthNumber] = month.split('-').map(Number);
        const date = new Date(year, monthNumber - 1, 1);
        return {
            label: localizedDate(date, { month: 'short' }, language.current),
            detailLabel: localizedDate(date, { month: 'long', year: 'numeric' }, language.current),
            value: counts[field],
        };
    });
}
</script>

<template>
    <section aria-labelledby="hiring-insights" class="space-y-3">
      <UiRegion layout="toolbar">
        <UiHeading as="h2" id="hiring-insights" class="text-section-title font-semibold text-strong">{{ t('navigation.employer.analytics') }}</UiHeading>
        <UiButton :to="scoped(pagePath('employer.analytics'))" icon="analytics" variant="ghost" size="sm">{{ t('employer.ui.view-all') }}</UiButton>
      </UiRegion>
      <div class="grid min-w-0 gap-4 lg:grid-cols-2 2xl:grid-cols-3">
        <UiChart v-for="series in trends" :key="series.key" :data="trend(series.key)" :title="t(series.title)"
          :value-label="t(series.unit)" :label-label="t('employer.ui.month')" show-table-control class="min-w-0" />
      </div>
      <div :class="panel" class="flex flex-wrap items-center justify-between gap-3">
        <div class="min-w-0">
          <UiHeading as="h3" class="font-semibold text-strong">{{ t('employer.dashboard.applicationConversion') }}</UiHeading>
          <p class="mt-1 text-sm text-secondary">{{ t('employer.dashboard.conversionHint') }}</p>
        </div>
        <div class="flex items-center gap-2">
          <UiIcon name="analytics" size="navigation" class="text-info" />
          <p class="text-section-title font-semibold tabular-nums text-strong">{{ conversion }}</p>
        </div>
      </div>
      <div :class="panel">
        <UiHeading as="h3" class="font-semibold text-strong">{{ t('employer.dashboard.jobPerformance') }}</UiHeading>
        <ul v-if="insights.jobs.length" class="mt-2 divide-y divide-subtle">
          <li v-for="job in insights.jobs" :key="job.id" class="flex flex-wrap items-start justify-between gap-2 py-3 text-sm">
            <UiLink v-if="canViewJobs" :to="scoped(pagePath('employer.jobs.show', { id: job.id }))" purpose="record" class="wrap-anywhere font-semibold">{{ job.title }}</UiLink>
            <span v-else class="wrap-anywhere font-semibold text-strong">{{ job.title }}</span>
            <dl class="flex flex-wrap gap-x-4 gap-y-1">
              <UiDescriptionItem class="flex gap-1" icon="statistics" :label="t('employer.ui.views')" term-class="text-secondary" value-class="font-semibold">
                  {{ number(job.views) }}
              </UiDescriptionItem>
              <UiDescriptionItem class="flex gap-1" icon="statistics" :label="t('employer.dashboard.applications')" term-class="text-secondary" value-class="font-semibold">
                  {{ number(job.applications) }}
              </UiDescriptionItem>
              <UiDescriptionItem class="flex gap-1" icon="statistics" :label="t('employer.ui.hired')" term-class="text-secondary" value-class="font-semibold">
                  {{ number(job.hires) }}
              </UiDescriptionItem>
              <UiDescriptionItem class="flex gap-1" icon="statistics" :label="t('employer.dashboard.applicationConversion')" term-class="text-secondary" value-class="font-semibold">
                  {{ rate(job.application_conversion_rate) }}
              </UiDescriptionItem>
            </dl>
          </li>
        </ul>
        <p v-else class="mt-3 text-sm text-secondary">{{ t('employer.dashboard.jobsEmpty') }}</p>
      </div>
    </section>
</template>
