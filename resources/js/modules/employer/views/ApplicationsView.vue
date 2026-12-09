<script setup>
import { ref, watch } from 'vue';
import DataTable from '@/components/tables/DataTable.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import { field, formatDate, humanize, secondaryButton, useWorkspaceData } from '../workspace';

const page = ref(1);
const search = ref('');
const selected = ref('');
const comparing = ref([]);
const filters = ref({});
const { data, meta, loading, error, load, scoped } = useWorkspaceData('/applications', { filters: () => ({ ...filters.value, page: page.value }) });
const { data: jobs } = useWorkspaceData('/jobs', { filters: () => ({ per_page: 50 }) });
const columns = [
    { key: 'compare', label: 'Compare' }, { key: 'candidate', label: 'Candidate' }, { key: 'job', label: 'Vacancy' },
    { key: 'status', label: 'Status' }, { key: 'created_at', label: 'Applied' },
];
watch(data, (rows) => { if (rows) comparing.value = comparing.value.filter((id) => rows.some((row) => row.id === id)); });

function apply() {
    page.value = 1;
    filters.value = { search: search.value, job_id: selected.value || undefined };
}
</script>

<template>
  <PageHeader title="Applicants" description="Review applications, sent documents and candidate history for your vacancies.">
    <template #actions>
      <RouterLink :to="scoped('/employer/pipeline')" :class="secondaryButton">Open pipeline</RouterLink>
      <RouterLink v-if="comparing.length >= 2 && comparing.length <= 8" :to="scoped('/employer/candidates/compare', { application_ids: comparing.join(',') })" :class="secondaryButton">Compare scorecards</RouterLink>
    </template>
  </PageHeader>
  <form class="mb-4 flex flex-wrap items-end gap-3" @submit.prevent="apply">
    <label class="block space-y-1 text-sm"><span>Candidate name</span><input v-model="search" type="search" :class="field"></label>
    <label class="block space-y-1 text-sm">
      <span>Vacancy</span>
      <select v-model="selected" :class="field">
        <option value="">All vacancies</option><option v-for="job in jobs ?? []" :key="job.id" :value="job.id">{{ job.title }}</option>
      </select>
    </label>
    <button type="submit" :class="secondaryButton">Apply filters</button>
  </form>
  <DataTable :columns="columns" :rows="data ?? []" caption="Company applicants" :loading="loading" :error="error"
    :page="meta.current_page ?? page" :last-page="meta.last_page ?? 1" :total="meta.total ?? null"
    empty-title="No applications found" @retry="load" @update:page="page = $event">
    <template #cell-compare="{ row }">
      <input v-model="comparing" type="checkbox" :value="row.id" :aria-label="`Compare ${row.candidate.name}`">
    </template>
    <template #cell-candidate="{ row }">
      <RouterLink :to="scoped(`/employer/applications/${row.id}`)" class="font-semibold text-primary-700 hover:underline">{{ row.candidate.name }}</RouterLink>
    </template>
    <template #cell-job="{ row }">{{ row.job.title }}</template>
    <template #cell-status="{ row }">{{ humanize(row.status) }}</template>
    <template #cell-created_at="{ row }">{{ formatDate(row.created_at) }}</template>
  </DataTable>
</template>
