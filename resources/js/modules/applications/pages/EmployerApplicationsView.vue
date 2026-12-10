<script setup>
import { useLanguageStore } from '@/stores/language';
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import UiDataTable from '@/components/tables/UiDataTable.vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
import { field, formatDate, humanize, secondaryButton, useWorkspaceData } from '../../../composables/employerWorkspace';

const page = ref(1);
const search = ref('');
const selected = ref('');
const comparing = ref([]);
const filters = ref({});
const route = useRoute();
const linkedVacancy = computed(() => typeof route.query.job_id === 'string' && /^[1-9]\d{0,14}$/.test(route.query.job_id)
    ? route.query.job_id : '');

const { data, meta, loading, error, load, scoped } = useWorkspaceData('/applications', { filters: () => ({ ...filters.value, page: page.value }) });
const { data: jobs } = useWorkspaceData('/jobs', { filters: () => ({ per_page: 50 }) });
const { data: extraJob } = useWorkspaceData(() => linkedVacancy.value && jobs.value
    && !jobs.value.some(({ id }) => String(id) === linkedVacancy.value) ? `/jobs/${linkedVacancy.value}` : null);
const vacancyOptions = computed(() => extraJob.value && !jobs.value?.some(({ id }) => id === extraJob.value.id)
    ? [extraJob.value, ...(jobs.value ?? [])] : jobs.value ?? []);
watch(linkedVacancy, (id) => {
    selected.value = id;
    filters.value = { ...filters.value, job_id: id || undefined };
}, { immediate: true });

const columns = [
    { key: 'compare', labelKey: 'employer.ui.compare' }, { key: 'candidate', labelKey: 'common.ui.candidate' }, { key: 'job', labelKey: 'common.ui.vacancy' },
    { key: 'status', labelKey: 'common.ui.status' }, { key: 'created_at', labelKey: 'employer.ui.applied' },
];
watch(data, (rows) => { if (rows) comparing.value = comparing.value.filter((id) => rows.some((row) => row.id === id)); });

function apply() {
    page.value = 1;
    filters.value = { search: search.value, job_id: selected.value || undefined };
}

const { text: uiText } = useLanguageStore();
</script>

<template>
  <PageHeader :title="uiText('employer.ui.applicants')" :description="uiText('employer.applications.intro')">
    <template #actions>
      <RouterLink :to="scoped('/employer/pipeline')" :class="secondaryButton">{{ uiText('employer.ui.open-pipeline') }}</RouterLink>
      <RouterLink v-if="comparing.length >= 2 && comparing.length <= 8" :to="scoped('/employer/candidates/compare', { application_ids: comparing.join(',') })" :class="secondaryButton">{{ uiText('employer.ui.compare-scorecards') }}</RouterLink>
    </template>
  </PageHeader>
  <form class="mb-4 flex flex-wrap items-end gap-3" @submit.prevent="apply">
    <label class="block space-y-1 text-sm"><span>{{ uiText('employer.ui.candidate-name') }}</span><input v-model="search" type="search" :class="field"></label>
    <label class="block space-y-1 text-sm">
      <span>{{ uiText('common.ui.vacancy') }}</span>
      <select v-model="selected" :class="field">
        <option value="">{{ uiText('employer.ui.all-vacancies') }}</option><option v-for="job in vacancyOptions" :key="job.id" :value="job.id">{{ job.title }}</option>
      </select>
    </label>
    <button type="submit" :class="secondaryButton">{{ uiText('common.ui.apply-filters') }}</button>
  </form>
  <UiDataTable :columns="columns" :rows="data ?? []" :caption="uiText('employer.ui.company-applicants')" :loading="loading" :error="error"
    :page="meta.current_page ?? page" :last-page="meta.last_page ?? 1" :total="meta.total ?? null"
    :empty-title="uiText('employer.ui.no-applications-found')" @retry="load" @update:page="page = $event">
    <template #cell-compare="{ row }">
      <input v-model="comparing" type="checkbox" :value="row.id"
        :aria-label="uiText('employer.applications.compareCandidate', undefined, { name: row.candidate.name })">
    </template>
    <template #cell-candidate="{ row }">
      <RouterLink :to="scoped(`/employer/applications/${row.id}`)" class="font-semibold text-info hover:underline">{{ row.candidate.name }}</RouterLink>
    </template>
    <template #cell-job="{ row }">{{ row.job.title }}</template>
    <template #cell-status="{ row }">{{ humanize(row.status) }}</template>
    <template #cell-created_at="{ row }">{{ formatDate(row.created_at) }}</template>
  </UiDataTable>
</template>
