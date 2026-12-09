<script setup>
import { computed, reactive, ref } from 'vue';
import BarChart from '@/components/charts/BarChart.vue';
import DataTable from '@/components/tables/DataTable.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import StatCard from '@/components/ui/StatCard.vue';
import WorkspaceStatus from '../components/WorkspaceStatus.vue';
import { field, secondaryButton, useWorkspaceData } from '../workspace';

const filters = ref({});
const draft = reactive({ from: '', to: '', job_id: '' });
const { data, loading, error, load, scoped } = useWorkspaceData('/analytics', { filters: () => filters.value });
const { data: jobs } = useWorkspaceData('/jobs', { filters: () => ({ per_page: 50 }) });
const trend = computed(() => [...(data.value?.trend ?? [])].reverse().map((row) => ({ label: row.label, value: row.applications })));
const sources = computed(() => (data.value?.sources ?? []).map((row) => ({ label: row.label, value: row.applications })));
const columns = [
    { key: 'label', label: 'Vacancy' }, { key: 'applications', label: 'Applications' },
    { key: 'hires', label: 'Hires' }, { key: 'rejections', label: 'Rejections' },
];
const recruiterColumns = [{ key: 'label', label: 'Recruiter' }, { key: 'changes', label: 'Stage updates' }];

function apply() {
    filters.value = Object.fromEntries(Object.entries(draft).filter(([, value]) => value));
}
</script>

<template>
  <PageHeader title="Recruitment analytics" description="Measure results for this company’s applications and vacancies.">
    <template #actions><RouterLink :to="scoped('/employer/reports')" :class="secondaryButton">Build a report</RouterLink></template>
  </PageHeader>
  <form class="mb-5 flex flex-wrap items-end gap-3" @submit.prevent="apply">
    <label class="block space-y-1 text-sm"><span>Applications from</span><input v-model="draft.from" type="date" :class="field"></label>
    <label class="block space-y-1 text-sm"><span>Applications through</span><input v-model="draft.to" type="date" :class="field"></label>
    <label class="block space-y-1 text-sm"><span>Vacancy</span>
      <select v-model="draft.job_id" :class="field"><option value="">All vacancies</option><option v-for="job in jobs ?? []" :key="job.id" :value="job.id">{{ job.title }}</option></select>
    </label>
    <button type="submit" :class="secondaryButton">Apply filters</button>
  </form>
  <WorkspaceStatus :loading="loading" :error="error" @retry="load">
    <div v-if="data" class="space-y-5">
      <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 2xl:grid-cols-5">
        <StatCard v-for="(label, name) in data.labels" :key="name" :label="label" :value="data.metrics[name]" />
      </div>
      <div class="grid gap-5 xl:grid-cols-2">
        <BarChart title="Applications by month" :data="trend" value-label="Applications" />
        <BarChart title="Application sources" :data="sources" value-label="Applications" />
      </div>
      <DataTable :columns="columns" :rows="data.jobs" row-key="label" caption="Vacancy results" empty-title="No applications for these filters" />
      <DataTable :columns="recruiterColumns" :rows="data.recruiter_activity" row-key="label" caption="Recruiter activity" empty-title="No stage updates for these filters" />
    </div>
  </WorkspaceStatus>
</template>
