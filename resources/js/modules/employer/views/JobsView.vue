<script setup>
import { ref, watch } from 'vue';
import DataTable from '@/components/tables/DataTable.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import { field, formatDate, humanize, useWorkspaceData } from '../workspace';

const page = ref(1);
const status = ref('');
watch(status, () => { page.value = 1; });

const { data, meta, loading, error, load, scoped } = useWorkspaceData('/jobs', { filters: () => ({ page: page.value, status: status.value || undefined }) });
const columns = [
    { key: 'title', label: 'Vacancy' }, { key: 'lifecycle', label: 'Status' },
    { key: 'published_at', label: 'Published' }, { key: 'views_count', label: 'Views', align: 'right' },
    { key: 'applications_count', label: 'Applications', align: 'right' },
];
</script>

<template>
  <PageHeader title="Vacancies" description="Review vacancies and their recruitment activity." />
  <label class="mb-4 block max-w-xs space-y-1 text-sm font-medium">
    <span>Status</span>
    <select v-model="status" :class="field">
      <option value="">All statuses</option><option value="active">Active</option><option value="closed">Closed and paused</option>
    </select>
  </label>
  <DataTable :columns="columns" :rows="data ?? []" caption="Company vacancies" :loading="loading" :error="error"
    :page="meta.current_page ?? page" :last-page="meta.last_page ?? 1" :total="meta.total ?? null"
    empty-title="No vacancies found" @retry="load" @update:page="page = $event">
    <template #cell-title="{ row }">
      <RouterLink :to="scoped(`/employer/jobs/${row.id}`)" class="font-semibold text-primary-700 hover:underline">{{ row.title }}</RouterLink>
      <p class="text-xs text-gray-600">{{ row.location }}</p>
    </template>
    <template #cell-lifecycle="{ row }">{{ humanize(row.lifecycle) }}</template>
    <template #cell-published_at="{ row }">{{ formatDate(row.published_at) }}</template>
  </DataTable>
</template>
