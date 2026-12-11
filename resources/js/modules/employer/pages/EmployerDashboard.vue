<script setup>
import UiDescriptionItem from '@/components/data-display/UiDescriptionItem.vue';
import { pagePath } from '../../../router/pagePath.ts';
import * as apiRoutes from '@/generated/apiRoutes';

import UiHeading from '@/components/ui/UiHeading.vue';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import { defineAsyncComponent, computed } from 'vue';
import UiStatCard from '@/components/charts/UiStatCard.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import WorkspaceStatus from '@/components/feedback/WorkspaceStatus.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiLink from '@/components/ui/UiLink.vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
import { formatDate as localizedDate, formatNumber } from '@/localization/format';
import { useLanguageStore } from '@/stores/language';
import { formatDate, humanize, panel, primaryButton, useWorkspaceData } from '@/composables/employerWorkspace';

const UiChart = defineAsyncComponent(() => import('@/components/charts/UiChart.vue'));

const language = useLanguageStore();
const { data, loading, error, errorState, load, scoped } = useWorkspaceData(apiRoutes.audienceEmployerDashboard(), { locale: () => language.current });
const { text: t } = language;
const number = (value) => formatNumber(value, undefined, language.current);
const rate = (value) => value == null ? '—' : formatNumber(value / 100, { style: 'percent', maximumFractionDigits: 1 }, language.current);
const conversion = computed(() => rate(data.value?.insights?.application_conversion_rate));
const trends = [
    { key: 'publications', title: 'employer.dashboard.publicationTrend', unit: 'employer.ui.vacancies' },
    { key: 'applications', title: 'employer.dashboard.applicationTrend', unit: 'employer.dashboard.applications' },
    { key: 'hires', title: 'employer.dashboard.hiringTrend', unit: 'employer.ui.hires' },
];

const vacancies = [
    { key: 'active', label: 'employer.dashboard.activeJobs', icon: 'jobs' },
    { key: 'draft', label: 'employer.dashboard.drafts', icon: 'documents' },
    { key: 'paused', label: 'employer.dashboard.pausedJobs', icon: 'pause' },
    { key: 'closed', label: 'employer.dashboard.closedJobs', icon: 'archive' },
];

const stages = [
    { key: 'new_applications', label: 'employer.dashboard.newApplications', to: pagePath('employer.candidates'), icon: 'documents' },
    { key: 'reviewing', label: 'candidate.status.reviewed', to: pagePath('employer.pipeline'), icon: 'view' },
    { key: 'shortlisted', label: 'candidate.status.shortlisted', to: pagePath('employer.pipeline'), icon: 'favorites' },
    { key: 'interviews', label: 'candidate.dashboard.upcomingInterviews', to: pagePath('employer.interviews'), icon: 'interview' },
    { key: 'offers', label: 'employer.dashboard.offersIssued', to: pagePath('employer.offers'), icon: 'send' },
    { key: 'hired', label: 'employer.ui.hired', to: pagePath('employer.pipeline'), icon: 'success' },
];

const activityLinks = {
    application: (id) => [pagePath('employer.applications.show', { id }), 'navigation.employer.candidates'],
    interview: () => [pagePath('employer.interviews'), 'navigation.employer.interviews'],
    job: (id) => [pagePath('employer.jobs.show', { id }), 'navigation.employer.jobs'],
    task: () => [pagePath('employer.tasks'), 'navigation.employer.tasks'],
    offer: () => [pagePath('employer.offers'), 'navigation.employer.offers'],
    company: () => [pagePath('employer.company'), 'navigation.employer.company'],
    company_member: () => [pagePath('employer.team'), 'navigation.employer.team'],
};
const jobEvents = {
    'job.publish': 'common.ui.published',
    'job.pause': 'jobs.lifecycle.paused',
    'job.close': 'common.ui.closed',
    'job.archive': 'jobs.lifecycle.archived',
    'job.extend': 'employer.dashboard.activity.extended',
    'job.updated': 'employer.ui.vacancy-updated',
    'job.recruitment_updated': 'employer.ui.vacancy-updated',
};

function activityLink(event) {
    const [path] = activityLinks[event.subject_type](event.subject_id);
    return scoped(event.action === 'pipeline.stages_updated' ? pagePath('employer.pipeline') : path);
}

function activityTitle(event) {
    if (event.job) return event.job;
    const [, label] = activityLinks[event.subject_type](event.subject_id);
    return event.subject_type === 'offer' ? t('offers.activity.' + event.action, t(label)) : t(label);
}

function trend(field) {
    return (data.value?.insights?.trend ?? []).filter((row) => Number.isFinite(row[field])).map(({ month, ...counts }) => {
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
  <PageHeader :title="t('dashboard.employer.title')"
    :description="data?.company ? t('dashboard.employer.description', undefined, { company: data.company.name }) : ''">
    <template v-if="data?.can_manage_jobs" #actions>
      <UiButton :to="scoped(pagePath('employer.jobs.new'))">
        <UiIcon name="add" size="button" />{{ t('navigation.postJob') }}
      </UiButton>
    </template>
  </PageHeader>

  <WorkspaceStatus layout="dashboard" :loading="loading" :error="error" :error-state="errorState" @retry="load">
    <StateBlock v-if="data && !data.company" :title="t('employer.ui.create-a-company-workspace')" :message="t('employer.dashboard.companySetupHint')">
      <template #action><UiButton icon="companies" :to="scoped(pagePath('employer.company'))" :class="primaryButton">{{ t('employer.ui.set-up-company') }}</UiButton></template>
    </StateBlock>

    <div v-else-if="data?.company" class="space-y-6">
      <div v-if="data.operations" class="grid gap-3" :class="{ 'sm:grid-cols-2': data.operations.overdue_tasks !== null }" data-test="employer-dashboard-operations">
        <UiLink v-if="data.operations.overdue_tasks !== null" :to="scoped(pagePath('employer.tasks'))" purpose="record" variant="plain" :class="panel" class="flex items-center gap-3 hover:border-control">
          <span class="rounded-md p-2" :class="data.operations.overdue_tasks ? 'bg-warning-surface text-warning' : 'bg-surface-muted text-secondary'"><UiIcon name="tasks" size="navigation" /></span>
          <span class="flex-1 text-sm font-medium text-secondary">{{ t('employer.dashboard.overdueTasks') }}</span>
          <strong class="text-card-title text-strong">{{ number(data.operations.overdue_tasks) }}</strong>
        </UiLink>
        <UiLink :to="scoped(pagePath('employer.messages'))" purpose="record" variant="plain" :class="panel" class="flex items-center gap-3 hover:border-control">
          <span class="rounded-md bg-info-surface p-2 text-info"><UiIcon name="messages" size="navigation" /></span>
          <span class="flex-1 text-sm font-medium text-secondary">{{ t('employer.dashboard.unreadMessages') }}</span>
          <strong class="text-card-title text-strong">{{ number(data.operations.unread_messages) }}</strong>
        </UiLink>
      </div>

      <section v-if="data.vacancies" aria-labelledby="vacancy-overview">
        <UiHeading as="h2" id="vacancy-overview" class="mb-3 text-section-title font-semibold text-strong">{{ t('navigation.employer.jobs') }}</UiHeading>
        <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
          <UiLink v-for="item in vacancies" :key="item.key" :to="scoped(pagePath('employer.jobs'), { lifecycle: item.key })" purpose="record" variant="plain" class="rounded-xl">
            <UiStatCard :label="t(item.label)" :value="data.vacancies[item.key]" :icon="item.icon" class="h-full" />
          </UiLink>
        </div>
      </section>

      <section v-if="data.hiring" aria-labelledby="hiring-funnel" class="rounded-xl border border-info-line bg-info-surface p-4 sm:p-5">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
          <UiHeading as="h2" id="hiring-funnel" class="text-section-title font-semibold text-strong">{{ t('employer.ui.recruitment-funnel') }}</UiHeading>
          <UiButton :to="scoped(pagePath('employer.pipeline'))" size="sm" variant="ghost">
            {{ t('employer.ui.open-pipeline') }}<UiIcon name="forward" />
          </UiButton>
        </div>
        <div class="grid grid-cols-2 gap-3 md:grid-cols-3 2xl:grid-cols-6">
          <template v-for="item in stages" :key="item.key">
            <UiLink v-if="data.hiring[item.key] !== null" :to="scoped(item.to)" purpose="record" variant="plain" class="rounded-xl">
              <UiStatCard :label="t(item.label)" :value="data.hiring[item.key]" :icon="item.icon" class="h-full" />
            </UiLink>
          </template>
        </div>
      </section>

      <div v-if="data.hiring" class="grid items-start gap-4 xl:grid-cols-2">
        <section :class="panel" aria-labelledby="recent-applications">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <UiHeading as="h2" id="recent-applications" class="font-semibold text-strong">{{ t('common.ui.recent-applications') }}</UiHeading>
            <UiButton :to="scoped(pagePath('employer.candidates'))" icon="candidates" variant="ghost" size="sm">{{ t('employer.ui.view-all') }}</UiButton>
          </div>
          <ul v-if="data.latest_applications.length" class="divide-y divide-subtle">
            <li v-for="application in data.latest_applications" :key="application.id" class="flex flex-wrap items-center justify-between gap-2 py-3 text-sm">
              <div class="flex min-w-0 items-center gap-2 wrap-anywhere">
                <UiAvatar v-if="application.candidate" :name="application.candidate.name" :src="application.candidate.avatar_url" :size="32" decorative />
                <div class="min-w-0">
                  <UiLink :to="scoped(pagePath('employer.applications.show', { id: application.id }))" purpose="record" class="font-semibold">{{ application.candidate?.name ?? application.job?.title }}</UiLink>
                  <p v-if="application.candidate" class="text-secondary">{{ application.job?.title }}</p>
                </div>
              </div>
              <span class="rounded-sm bg-surface-muted px-3 py-1 text-xs font-medium text-secondary">{{ humanize(application.status) }}</span>
            </li>
          </ul>
          <p v-else class="py-3 text-sm text-secondary">{{ t('employer.dashboard.applicationsEmpty') }}</p>
        </section>

        <section :class="panel" aria-labelledby="recent-team-activity">
          <UiHeading as="h2" id="recent-team-activity" class="font-semibold text-strong">{{ t('employer.dashboard.teamActivity') }}</UiHeading>
          <ol v-if="data.activity.length" class="mt-2 divide-y divide-subtle">
            <li v-for="event in data.activity" :key="`${event.kind}-${event.id}`" class="py-3 text-sm">
              <UiLink :to="activityLink(event)" purpose="record" class="wrap-anywhere font-semibold">{{ activityTitle(event) }}</UiLink>
              <p v-if="event.kind === 'stage'" class="wrap-anywhere text-secondary">{{ t('employer.dashboard.stageChange', undefined, { actor: event.actor, stage: humanize(event.status ?? event.stage) }) }}</p>
              <p v-else-if="jobEvents[event.action]" class="wrap-anywhere text-secondary">{{ t(jobEvents[event.action]) }} · {{ event.actor }}</p>
              <p v-else class="wrap-anywhere text-secondary">{{ event.actor }}</p>
              <time v-if="event.created_at" :datetime="event.created_at" class="text-xs text-muted">{{ formatDate(event.created_at) }}</time>
            </li>
          </ol>
          <p v-else class="mt-3 text-sm text-secondary">{{ t('employer.dashboard.activityEmpty') }}</p>
        </section>
      </div>

      <section v-if="data.insights" aria-labelledby="hiring-insights" class="space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-3">
          <UiHeading as="h2" id="hiring-insights" class="text-section-title font-semibold text-strong">{{ t('navigation.employer.analytics') }}</UiHeading>
          <UiButton :to="scoped(pagePath('employer.analytics'))" icon="analytics" variant="ghost" size="sm">{{ t('employer.ui.view-all') }}</UiButton>
        </div>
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
          <ul v-if="data.insights.jobs.length" class="mt-2 divide-y divide-subtle">
            <li v-for="job in data.insights.jobs" :key="job.id" class="flex flex-wrap items-start justify-between gap-2 py-3 text-sm">
              <UiLink v-if="data.vacancies" :to="scoped(pagePath('employer.jobs.show', { id: job.id }))" purpose="record" class="wrap-anywhere font-semibold">{{ job.title }}</UiLink>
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

    </div>
  </WorkspaceStatus>
</template>
