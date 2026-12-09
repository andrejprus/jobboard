<script setup>
import { computed, inject, ref, watch } from 'vue';
import DataTable from '@/components/tables/DataTable.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import { useAuthStore } from '@/stores/auth';
import { field, formatDate, humanize, primaryButton, secondaryButton, useWorkspaceData } from '../workspace';

const page = ref(1);
const status = ref('');
watch(status, () => { page.value = 1; });

const { data, meta, loading, error, load, params, scoped } = useWorkspaceData('/jobs', { filters: () => ({ page: page.value, status: status.value || undefined }) });
const auth = useAuthStore();
const selectedCompany = inject('selectedEmployerCompany', ref(null));
const canManage = computed(() => {
    const company = selectedCompany.value;
    if (params.value.company_id && !company) return false;
    return auth.can('jobs.manage') && (!Array.isArray(company?.abilities) || company.abilities.includes('jobs.manage'));
});
const canCreate = computed(() => canManage.value && selectedCompany.value?.can_create_jobs !== false);
const columns = [
    { key: 'title', label: 'Vacancy' }, { key: 'lifecycle', label: 'Status' },
    { key: 'published_at', label: 'Published' }, { key: 'views_count', label: 'Views', align: 'right' },
    { key: 'applications_count', label: 'Applications', align: 'right' },
];
</script>

<template>
  <PageHeader title="Vacancies" description="Review vacancies and their recruitment activity.">
    <template v-if="canManage" #actions>
      <RouterLink :to="scoped('/employer/jobs/drafts')" :class="secondaryButton">My drafts</RouterLink>
      <RouterLink v-if="canCreate" :to="scoped('/employer/jobs/new')" :class="primaryButton">Create vacancy</RouterLink>
    </template>
  </PageHeader>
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
      <RouterLink :to="scoped(`/employer/jobs/${row.id}`)" class="font-semibold text-info hover:underline">{{ row.title }}</RouterLink>
      <p class="text-xs text-secondary">{{ row.location }}</p>
    </template>
    <template #cell-lifecycle="{ row }">{{ humanize(row.lifecycle) }}</template>
    <template #cell-published_at="{ row }">{{ formatDate(row.published_at) }}</template>
  </DataTable>
</template>
