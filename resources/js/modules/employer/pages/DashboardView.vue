<script setup>
import { computed } from 'vue';
import UiChart from '@/components/charts/UiChart.vue';
import UiStatCard from '@/components/charts/UiStatCard.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import WorkspaceStatus from '@/components/feedback/WorkspaceStatus.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
import { formatDate as localizedDate, formatNumber } from '@/localization/format';
import { useLanguageStore } from '@/stores/language';
import { formatDate, humanize, panel, primaryButton, useWorkspaceData } from '@/composables/employerWorkspace';

const { data, loading, error, load, scoped } = useWorkspaceData('/dashboard');
const language = useLanguageStore();
const { text: t } = language;
const number = (value) => formatNumber(value, undefined, language.current);
const conversion = computed(() => data.value?.insights?.application_conversion_rate == null
    ? null : formatNumber(data.value.insights.application_conversion_rate / 100, { style: 'percent', maximumFractionDigits: 1 }, language.current));

const vacancies = [
    { key: 'active', label: 'employer.dashboard.activeJobs', icon: 'jobs' },
    { key: 'draft', label: 'employer.dashboard.drafts', icon: 'documents' },
    { key: 'paused', label: 'employer.dashboard.pausedJobs', icon: 'clock' },
    { key: 'closed', label: 'employer.dashboard.closedJobs', icon: 'archive' },
];

const stages = [
    { key: 'new_applications', label: 'employer.dashboard.newApplications', to: '/employer/candidates', icon: 'documents' },
    { key: 'reviewing', label: 'candidate.status.reviewed', to: '/employer/pipeline', icon: 'view' },
    { key: 'shortlisted', label: 'candidate.status.shortlisted', to: '/employer/pipeline', icon: 'favorites' },
    { key: 'interviews', label: 'candidate.dashboard.upcomingInterviews', to: '/employer/interviews', icon: 'interview' },
    { key: 'offers', label: 'employer.dashboard.offersIssued', to: '/employer/offers', icon: 'send' },
    { key: 'hired', label: 'employer.ui.hired', to: '/employer/pipeline', icon: 'success' },
];

const activityLinks = {
    application: (id) => ['/employer/applications/' + id, 'navigation.employer.candidates'],
    interview: () => ['/employer/interviews', 'navigation.employer.interviews'],
    job: (id) => ['/employer/jobs/' + id, 'navigation.employer.jobs'],
    task: () => ['/employer/tasks', 'navigation.employer.tasks'],
    offer: () => ['/employer/offers', 'navigation.employer.offers'],
    company: () => ['/employer/company', 'navigation.employer.company'],
    company_member: () => ['/employer/team', 'navigation.employer.team'],
};

function activityLink(event) {
    const [path] = activityLinks[event.subject_type](event.subject_id);
    return scoped(event.action === 'pipeline.stages_updated' ? '/employer/pipeline' : path);
}

function activityTitle(event) {
    if (event.kind === 'stage') return event.job;
    const [, label] = activityLinks[event.subject_type](event.subject_id);
    return event.subject_type === 'offer' ? t('offers.activity.' + event.action, t(label)) : t(label);
}

function trend(field) {
    return (data.value?.insights?.trend ?? []).map(({ month, ...counts }) => {
        const [year, monthNumber] = month.split('-').map(Number);
        return { label: localizedDate(new Date(year, monthNumber - 1, 1), { month: 'short' }, language.current), value: counts[field] };
    });
}
</script>

<template>
  <PageHeader :title="t('dashboard.employer.title')"
    :description="data?.company ? t('dashboard.employer.description', undefined, { company: data.company.name }) : ''">
    <template v-if="data?.can_manage_jobs" #actions>
      <RouterLink :to="scoped('/employer/jobs/new')" :class="primaryButton">{{ t('navigation.postJob') }}</RouterLink>
    </template>
  </PageHeader>

  <WorkspaceStatus :loading="loading" :error="error" @retry="load">
    <StateBlock v-if="data && !data.company" :title="t('employer.ui.create-a-company-workspace')" :message="t('employer.dashboard.companySetupHint')">
      <template #action><RouterLink :to="scoped('/employer/company')" :class="primaryButton">{{ t('employer.ui.set-up-company') }}</RouterLink></template>
    </StateBlock>

    <div v-else-if="data?.company" class="space-y-6">
      <div v-if="data.operations" class="grid gap-3 sm:grid-cols-2" data-test="employer-dashboard-operations">
        <RouterLink v-if="data.operations.overdue_tasks !== null" :to="scoped('/employer/tasks')" :class="panel" class="flex items-center gap-3 hover:border-control">
          <span class="rounded-md bg-warning-surface p-2 text-warning"><UiIcon name="tasks" size="navigation" /></span>
          <span class="flex-1 text-sm font-medium text-secondary">{{ t('employer.dashboard.overdueTasks') }}</span>
          <strong class="text-card-title text-strong">{{ number(data.operations.overdue_tasks) }}</strong>
        </RouterLink>
        <RouterLink :to="scoped('/employer/messages')" :class="panel" class="flex items-center gap-3 hover:border-control">
          <span class="rounded-md bg-info-surface p-2 text-info"><UiIcon name="messages" size="navigation" /></span>
          <span class="flex-1 text-sm font-medium text-secondary">{{ t('employer.dashboard.unreadMessages') }}</span>
          <strong class="text-card-title text-strong">{{ number(data.operations.unread_messages) }}</strong>
        </RouterLink>
      </div>

      <section v-if="data.vacancies" aria-labelledby="vacancy-overview">
        <h2 id="vacancy-overview" class="mb-3 text-section-title font-semibold text-strong">{{ t('navigation.employer.jobs') }}</h2>
        <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
          <RouterLink v-for="item in vacancies" :key="item.key" :to="scoped('/employer/jobs', { lifecycle: item.key })">
            <UiStatCard :label="t(item.label)" :value="data.vacancies[item.key]" :icon="item.icon" />
          </RouterLink>
        </div>
      </section>

      <section v-if="data.hiring" aria-labelledby="hiring-funnel">
        <h2 id="hiring-funnel" class="mb-3 text-section-title font-semibold text-strong">{{ t('employer.ui.recruitment-funnel') }}</h2>
        <div class="grid grid-cols-2 gap-3 md:grid-cols-3 2xl:grid-cols-6">
          <template v-for="item in stages" :key="item.key">
            <RouterLink v-if="data.hiring[item.key] !== null" :to="scoped(item.to)">
              <UiStatCard :label="t(item.label)" :value="data.hiring[item.key]" :icon="item.icon" />
            </RouterLink>
          </template>
        </div>
      </section>

      <section v-if="data.insights" aria-labelledby="hiring-insights" class="space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-3">
          <h2 id="hiring-insights" class="text-section-title font-semibold text-strong">{{ t('navigation.employer.analytics') }}</h2>
          <RouterLink :to="scoped('/employer/analytics')" class="py-2 text-sm font-semibold text-info hover:underline">{{ t('employer.ui.view-all') }}</RouterLink>
        </div>
        <div class="grid min-w-0 gap-4 xl:grid-cols-3">
          <UiChart :data="trend('applications')" :title="t('employer.dashboard.applicationTrend')" class="min-w-0" />
          <UiChart :data="trend('hires')" :title="t('employer.dashboard.hiringTrend')" class="min-w-0" />
          <UiStatCard :label="t('employer.dashboard.applicationConversion')" :value="conversion"
            :hint="t('employer.dashboard.conversionHint')" icon="analytics" />
        </div>
        <div :class="panel">
          <h3 class="font-semibold text-strong">{{ t('employer.dashboard.jobPerformance') }}</h3>
          <ul v-if="data.insights.jobs.length" class="mt-2 divide-y divide-subtle">
            <li v-for="job in data.insights.jobs" :key="job.id" class="flex flex-wrap items-start justify-between gap-2 py-3 text-sm">
              <RouterLink v-if="data.vacancies" :to="scoped(`/employer/jobs/${job.id}`)" class="wrap-anywhere font-semibold text-info hover:underline">{{ job.title }}</RouterLink>
              <span v-else class="wrap-anywhere font-semibold text-strong">{{ job.title }}</span>
              <dl class="flex flex-wrap gap-x-4 gap-y-1">
                <div class="flex gap-1"><dt class="text-secondary">{{ t('employer.ui.views') }}</dt><dd class="font-semibold">{{ number(job.views) }}</dd></div>
                <div class="flex gap-1"><dt class="text-secondary">{{ t('employer.dashboard.applications') }}</dt><dd class="font-semibold">{{ number(job.applications) }}</dd></div>
                <div class="flex gap-1"><dt class="text-secondary">{{ t('employer.ui.hired') }}</dt><dd class="font-semibold">{{ number(job.hires) }}</dd></div>
              </dl>
            </li>
          </ul>
          <p v-else class="mt-3 text-sm text-secondary">{{ t('employer.dashboard.jobsEmpty') }}</p>
        </div>
      </section>

      <div v-if="data.hiring" class="grid items-start gap-4 xl:grid-cols-2">
        <section :class="panel" aria-labelledby="recent-applications">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 id="recent-applications" class="font-semibold text-strong">{{ t('common.ui.recent-applications') }}</h2>
            <RouterLink :to="scoped('/employer/candidates')" class="py-2 text-sm font-semibold text-info hover:underline">{{ t('employer.ui.view-all') }}</RouterLink>
          </div>
          <ul v-if="data.latest_applications.length" class="divide-y divide-subtle">
            <li v-for="application in data.latest_applications" :key="application.id" class="flex flex-wrap items-center justify-between gap-2 py-3 text-sm">
              <div class="min-w-0 wrap-anywhere">
                <RouterLink :to="scoped(`/employer/applications/${application.id}`)" class="font-semibold text-info hover:underline">{{ application.candidate?.name ?? application.job?.title }}</RouterLink>
                <p v-if="application.candidate" class="text-secondary">{{ application.job?.title }}</p>
              </div>
              <span class="rounded-sm bg-surface-muted px-3 py-1 text-xs font-medium text-secondary">{{ humanize(application.status) }}</span>
            </li>
          </ul>
          <p v-else class="py-3 text-sm text-secondary">{{ t('employer.dashboard.applicationsEmpty') }}</p>
        </section>

        <section :class="panel" aria-labelledby="recent-team-activity">
          <h2 id="recent-team-activity" class="font-semibold text-strong">{{ t('employer.dashboard.teamActivity') }}</h2>
          <ol v-if="data.activity.length" class="mt-2 divide-y divide-subtle">
            <li v-for="event in data.activity" :key="`${event.kind}-${event.id}`" class="py-3 text-sm">
              <RouterLink :to="activityLink(event)" class="wrap-anywhere font-semibold text-info hover:underline">{{ activityTitle(event) }}</RouterLink>
              <p v-if="event.kind === 'stage'" class="wrap-anywhere text-secondary">{{ t('employer.dashboard.stageChange', undefined, { actor: event.actor, stage: humanize(event.status ?? event.stage) }) }}</p>
              <p v-else class="wrap-anywhere text-secondary">{{ event.actor }}</p>
              <time v-if="event.created_at" :datetime="event.created_at" class="text-xs text-muted">{{ formatDate(event.created_at) }}</time>
            </li>
          </ol>
          <p v-else class="mt-3 text-sm text-secondary">{{ t('employer.dashboard.activityEmpty') }}</p>
        </section>
      </div>
    </div>
  </WorkspaceStatus>
</template>
