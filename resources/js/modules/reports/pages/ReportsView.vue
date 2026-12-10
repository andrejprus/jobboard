<script setup>
import { ExportFormat, RecruitmentMetric, RecruitmentReportGroup } from '@/generated/enums';
import FormSelect from '@/components/forms/FormSelect.vue';
import { loadRecruitmentReport } from '@/modules/reports/api';
import { useLanguageStore } from '@/stores/language';
import { computed, reactive, ref } from 'vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
import OperationNotice from '../../../components/feedback/OperationNotice.vue';
import WorkspaceStatus from '../../../components/feedback/WorkspaceStatus.vue';
import { field, panel, primaryButton, secondaryButton, useOperation, useWorkspaceData } from '../../../composables/employerWorkspace';

const { data, loading, error, load, params } = useWorkspaceData('/analytics');
const { data: jobs } = useWorkspaceData('/jobs', { filters: () => ({ per_page: 50 }) });
const { saving, notice, problem, submit } = useOperation();
const draft = reactive({ from: '', to: '', job_id: '', group: RecruitmentReportGroup.Summary });
const groupMetrics = [RecruitmentMetric.Applications, RecruitmentMetric.Hires, RecruitmentMetric.Rejections];
const chosen = ref([...groupMetrics]);
const rows = ref([]);
const headers = ref([]);
const formats = [
    { value: ExportFormat.Csv, label: 'CSV' }, { value: ExportFormat.Xlsx, label: 'Excel' },
    { value: ExportFormat.Json, label: 'JSON' }, { value: ExportFormat.Pdf, label: 'PDF' },
];
const groupLabels = {
    [RecruitmentReportGroup.Summary]: 'employer.ui.company-summary',
    [RecruitmentReportGroup.Month]: 'employer.ui.month',
    [RecruitmentReportGroup.Job]: 'common.ui.vacancy',
    [RecruitmentReportGroup.Source]: 'employer.ui.application-source',
};
const labels = computed(() => data.value?.labels ?? {});
const allowed = computed(() => Object.entries(labels.value).filter(([key]) => draft.group === RecruitmentReportGroup.Summary || groupMetrics.includes(key)));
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
        const response = await loadRecruitmentReport({ params: query(ExportFormat.Json) });
        if (group === RecruitmentReportGroup.Summary) {
            headers.value = ['Metric', 'Value'];
            rows.value = Object.entries(response.data).map(([key, value]) => [labels.value[key], value]);
        } else {
            headers.value = ['Group', ...metrics.map((key) => labels.value[key])];
            rows.value = response.data.map((row) => [row.label, ...metrics.map((key) => row[key])]);
        }
    });
}

const { text: uiText } = useLanguageStore();
</script>

<template>
  <PageHeader :title="uiText('employer.ui.report-builder')" :description="uiText('employer.reports.intro')" />
  <WorkspaceStatus :loading="loading" :error="error" @retry="load">
    <div v-if="data" class="grid items-start gap-5 xl:layout-report-editor">
      <form :class="panel" class="space-y-4" @submit.prevent="preview">
        <div class="grid gap-3 sm:grid-cols-2">
          <label class="block space-y-1 text-sm"><span>{{ uiText('employer.ui.applications-from') }}</span><input v-model="draft.from" type="date" :class="field"></label>
          <label class="block space-y-1 text-sm"><span>{{ uiText('employer.ui.applications-through') }}</span><input v-model="draft.to" type="date" :class="field"></label>
        </div>
        <label class="block space-y-1 text-sm"><span>{{ uiText('common.ui.vacancy') }}</span>
          <select v-model="draft.job_id" :class="field"><option value="">{{ uiText('employer.ui.all-vacancies') }}</option><option v-for="job in jobs ?? []" :key="job.id" :value="job.id">{{ job.title }}</option></select>
        </label>
        <label class="block space-y-1 text-sm"><span>{{ uiText('employer.ui.group-by') }}</span>
          <FormSelect v-model="draft.group" :options="Object.values(RecruitmentReportGroup).map(value => ({ value, label: uiText(groupLabels[value]) }))" />
        </label>
        <fieldset class="grid gap-2 sm:grid-cols-2">
          <legend class="mb-2 text-sm font-semibold">{{ uiText('employer.ui.metrics') }}</legend>
          <label v-for="[key, label] in allowed" :key="key" class="flex items-start gap-2 text-sm">
            <input v-model="chosen" type="checkbox" class="mt-1" :value="key">{{ label }}
          </label>
        </fieldset>
        <OperationNotice :notice="notice" :problem="problem" />
        <div class="flex flex-wrap gap-2">
          <button type="submit" :class="primaryButton" :disabled="saving || !selected.length">{{ uiText('common.ui.preview') }}</button>
          <template v-if="selected.length">
            <a v-for="format in formats" :key="format.value" :href="download(format.value)" :class="secondaryButton" download>{{ uiText('employer.ui.export-value1', undefined, { value1: (format.label) }) }}</a>
          </template>
        </div>
      </form>

      <div :class="panel" class="overflow-x-auto">
        <h2 class="font-semibold">{{ uiText('employer.ui.report-preview') }}</h2>
        <table v-if="rows.length" class="mt-3 w-full divide-y divide-subtle text-left text-sm">
          <thead><tr><th v-for="label in headers" :key="label" scope="col" class="p-2">{{ label }}</th></tr></thead>
          <tbody class="divide-y divide-subtle">
            <tr v-for="(row, index) in rows" :key="index"><td v-for="(value, column) in row" :key="column" class="p-2">{{ value ?? '—' }}</td></tr>
          </tbody>
        </table>
        <p v-else class="mt-3 text-sm text-secondary">{{ uiText('employer.reports.previewEmpty') }}</p>
      </div>
    </div>
  </WorkspaceStatus>
</template>
