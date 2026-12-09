<script setup>
import { computed } from 'vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import StatCard from '@/components/ui/StatCard.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import WorkspaceStatus from '../components/WorkspaceStatus.vue';
import { humanize, panel, primaryButton, useWorkspaceData } from '../workspace';

const { data, loading, error, load, scoped } = useWorkspaceData('/dashboard');
const stats = {
    active_jobs: 'Active vacancies', new_applications: 'New applications', candidates: 'Candidates',
    interviews: 'Upcoming interviews', offers: 'Offers issued', hires: 'Hired',
};

const funnel = computed(() => {
    if (!data.value?.metrics) return [];
    const metrics = data.value.metrics;
    return [
        { label: 'Applications', value: metrics.applications },
        { label: 'Offers issued', value: metrics.offers },
        { label: 'Offers accepted', value: metrics.accepted_offers },
        { label: 'Hired', value: metrics.hires },
    ];
});

const maxValue = computed(() => Math.max(1, ...funnel.value.map(({ value }) => value)));
</script>

<template>
  <PageHeader title="Hiring dashboard" :description="data?.company ? `Recruitment activity for ${data.company.name}.` : ''">
    <template v-if="data?.can_manage_jobs" #actions>
      <RouterLink :to="scoped('/employer/jobs/new')" :class="primaryButton">Post a vacancy</RouterLink>
    </template>
  </PageHeader>

  <WorkspaceStatus :loading="loading" :error="error" @retry="load">
    <StateBlock v-if="data && !data.company" title="Create a company workspace" message="Set up your company profile to publish a vacancy and start receiving applications.">
      <template #action><RouterLink :to="scoped('/employer/company')" :class="primaryButton">Set up company</RouterLink></template>
    </StateBlock>

    <template v-else-if="data?.metrics">
      <div class="grid grid-cols-2 gap-3 md:grid-cols-3 2xl:grid-cols-6">
        <StatCard v-for="(label, name) in stats" :key="name" :label="label" :value="data.metrics[name]" />
      </div>
      <div class="mt-6 grid items-start gap-6 xl:grid-cols-2">
        <section :class="panel" aria-labelledby="hiring-funnel">
          <div class="mb-5 flex items-center justify-between gap-3">
            <h2 id="hiring-funnel" class="font-semibold text-gray-900">Recruitment funnel</h2>
            <RouterLink :to="scoped('/employer/pipeline')" class="text-sm font-semibold text-primary-700">Open pipeline</RouterLink>
          </div>
          <dl class="space-y-4">
            <div v-for="row in funnel" :key="row.label">
              <div class="flex justify-between gap-3 text-sm">
                <dt class="text-gray-600">{{ row.label }}</dt>
                <dd class="font-semibold text-gray-900">{{ row.value }}</dd>
              </div>
              <div aria-hidden="true" class="mt-1 h-2 rounded-full bg-gray-100">
                <div class="h-full rounded-full bg-primary-600" :style="{ width: (100 * row.value / maxValue) + '%' }" />
              </div>
            </div>
          </dl>
        </section>

        <section :class="panel" aria-labelledby="recent-applications">
          <div class="mb-3 flex items-center justify-between gap-3">
            <h2 id="recent-applications" class="font-semibold text-gray-900">Recent applications</h2>
            <RouterLink :to="scoped('/employer/candidates')" class="text-sm font-semibold text-primary-700">View all</RouterLink>
          </div>
          <ul v-if="data.latest_applications.length" class="divide-y divide-gray-100">
            <li v-for="application in data.latest_applications" :key="application.id" class="flex items-center justify-between gap-3 py-3 text-sm">
              <div>
                <RouterLink :to="scoped(`/employer/applications/${application.id}`)" class="font-semibold text-gray-900 hover:text-primary-700">{{ application.candidate.name }}</RouterLink>
                <p class="text-gray-600">{{ application.job.title }}</p>
              </div>
              <span class="shrink-0 rounded-full bg-gray-100 px-2.5 py-1 text-xs font-medium text-gray-700">{{ humanize(application.status) }}</span>
            </li>
          </ul>
          <p v-else class="py-3 text-sm text-gray-600">Applications will appear here as candidates respond to your vacancies.</p>
        </section>
      </div>
    </template>
    <div v-else-if="data?.company" :class="panel">
      <RouterLink :to="scoped('/employer/jobs')" :class="primaryButton">View assigned vacancies</RouterLink>
    </div>
  </WorkspaceStatus>
</template>
