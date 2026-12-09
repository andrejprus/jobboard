<script setup>
import { computed, reactive, ref } from 'vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import OperationNotice from '../components/OperationNotice.vue';
import WorkspaceStatus from '../components/WorkspaceStatus.vue';
import { employerApi } from '../api';
import { field, panel, primaryButton, secondaryButton, useOperation, useWorkspaceData } from '../workspace';

const { data, loading, error, load, params } = useWorkspaceData('/analytics');
const { data: jobs } = useWorkspaceData('/jobs', { filters: () => ({ per_page: 50 }) });
const { saving, notice, problem, submit } = useOperation();
const draft = reactive({ from: '', to: '', job_id: '', group: 'summary' });
const chosen = ref(['applications', 'hires', 'rejections']);
const rows = ref([]);
const headers = ref([]);
const groupMetrics = ['applications', 'hires', 'rejections'];
const formats = [{ value: 'csv', label: 'CSV' }, { value: 'xlsx', label: 'Excel' }, { value: 'json', label: 'JSON' }, { value: 'pdf', label: 'PDF' }];
const labels = computed(() => data.value?.labels ?? {});
const allowed = computed(() => Object.entries(labels.value).filter(([key]) => draft.group === 'summary' || groupMetrics.includes(key)));
const selected = computed(() => chosen.value.filter((key) => allowed.value.some(([allowedKey]) => key === allowedKey)));

function query(format) {
    const keys = new URLSearchParams({ ...params.value, group: draft.group, format });
    for (const [key, value] of Object.entries(draft)) {
        if (value) keys.set(key, value);
    }
    for (const metric of selected.value) keys.append('metrics[]', metric);
    return keys;
}

function download(format) {
    return '/api/v1/employer/reports?' + query(format).toString();
}

function preview() {
    submit(async () => {
        const group = draft.group;
        const metrics = [...selected.value];
        const response = await employerApi.get('/reports', { params: query('json') });
        if (group === 'summary') {
            headers.value = ['Metric', 'Value'];
            rows.value = Object.entries(response.data).map(([key, value]) => [labels.value[key], value]);
        } else {
            headers.value = ['Group', ...metrics.map((key) => labels.value[key])];
            rows.value = response.data.map((row) => [row.label, ...metrics.map((key) => row[key])]);
        }
    });
}
</script>

<template>
  <PageHeader title="Report builder" description="Select metrics, dates and grouping, then preview or export your company report." />
  <WorkspaceStatus :loading="loading" :error="error" @retry="load">
    <div v-if="data" class="grid items-start gap-5 xl:grid-cols-[1fr_1.2fr]">
      <form :class="panel" class="space-y-4" @submit.prevent="preview">
        <div class="grid gap-3 sm:grid-cols-2">
          <label class="block space-y-1 text-sm"><span>Applications from</span><input v-model="draft.from" type="date" :class="field"></label>
          <label class="block space-y-1 text-sm"><span>Applications through</span><input v-model="draft.to" type="date" :class="field"></label>
        </div>
        <label class="block space-y-1 text-sm"><span>Vacancy</span>
          <select v-model="draft.job_id" :class="field"><option value="">All vacancies</option><option v-for="job in jobs ?? []" :key="job.id" :value="job.id">{{ job.title }}</option></select>
        </label>
        <label class="block space-y-1 text-sm"><span>Group by</span>
          <select v-model="draft.group" :class="field">
            <option value="summary">Company summary</option><option value="month">Month</option><option value="job">Vacancy</option><option value="source">Application source</option>
          </select>
        </label>
        <fieldset class="grid gap-2 sm:grid-cols-2">
          <legend class="mb-2 text-sm font-semibold">Metrics</legend>
          <label v-for="[key, label] in allowed" :key="key" class="flex items-start gap-2 text-sm">
            <input v-model="chosen" type="checkbox" class="mt-0.5" :value="key">{{ label }}
          </label>
        </fieldset>
        <OperationNotice :notice="notice" :problem="problem" />
        <div class="flex flex-wrap gap-2">
          <button type="submit" :class="primaryButton" :disabled="saving || !selected.length">Preview</button>
          <template v-if="selected.length">
            <a v-for="format in formats" :key="format.value" :href="download(format.value)" :class="secondaryButton" download>Export {{ format.label }}</a>
          </template>
        </div>
      </form>

      <div :class="panel" class="overflow-x-auto">
        <h2 class="font-semibold">Report preview</h2>
        <table v-if="rows.length" class="mt-3 w-full divide-y divide-gray-200 text-left text-sm">
          <thead><tr><th v-for="label in headers" :key="label" scope="col" class="p-2">{{ label }}</th></tr></thead>
          <tbody class="divide-y divide-gray-100">
            <tr v-for="(row, index) in rows" :key="index"><td v-for="(value, column) in row" :key="column" class="p-2">{{ value ?? '—' }}</td></tr>
          </tbody>
        </table>
        <p v-else class="mt-3 text-sm text-secondary">Select Preview to display the report.</p>
      </div>
    </div>
  </WorkspaceStatus>
</template>
