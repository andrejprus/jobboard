<script setup>
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiText from '@/components/ui/UiText.vue';
import FormGroup from '@/components/forms/FormGroup.vue';
import { RecruitmentDocuments } from '@/modules/media/components/documents';
import * as apiRoutes from '@/generated/apiRoutes';
import UiButton from '@/components/ui/UiButton.vue';
import UiForm from '@/components/forms/UiForm.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { ExportFormat, RecruitmentMetric, RecruitmentReportGroup } from '@/generated/enums';
import { FormCheckbox, FormDatePicker, FormField, FormSelect } from '@/components/forms';
import { loadRecruitmentReport, recruitmentReportUrl } from '@/modules/reports/api';
import { useLanguageStore } from '@/stores/language';
import { computed, reactive, ref } from 'vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
import OperationNotice from '../../../components/feedback/OperationNotice.vue';
import WorkspaceStatus from '../../../components/feedback/WorkspaceStatus.vue';
import { panel, primaryButton, secondaryButton, useOperation, useWorkspaceData } from '../../../composables/employerWorkspace';
import UiMatrix from '@/components/tables/UiMatrix.vue';

const { data, loading, error, errorState, load, params } = useWorkspaceData(apiRoutes.audienceEmployerAnalytics());
const { data: jobs } = useWorkspaceData(apiRoutes.audienceEmployerJobsIndex(), { filters: () => ({ per_page: 50 }) });
const { saving, notice, problem, submit } = useOperation();
const draft = reactive({ from: '', to: '', job_id: '', group: RecruitmentReportGroup.Summary });
const groupMetrics = [RecruitmentMetric.Applications, RecruitmentMetric.Hires, RecruitmentMetric.Rejections];
const chosen = ref([...groupMetrics]);
const rows = ref([]);
const headers = ref([]);
const formats = [
    { value: ExportFormat.Csv, labelKey: 'enums.export_format.csv.label' },
    { value: ExportFormat.Xlsx, labelKey: 'employer.reports.excel' },
    { value: ExportFormat.Json, labelKey: 'enums.export_format.json.label' },
    { value: ExportFormat.Pdf, labelKey: 'enums.export_format.pdf.label' },
];
const { text: uiText } = useLanguageStore();
const groupOptions = computed(() => Object.values(RecruitmentReportGroup).map((value) => ({
    value, label: uiText(`enums.recruitment_report_group.${value}.label`),
})));
const jobOptions = computed(() => (jobs.value ?? []).map(({ id, title }) => ({ value: id, label: title })));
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
    return recruitmentReportUrl(query(format));
}

function preview() {
    submit(async () => {
        const group = draft.group;
        const metrics = [...selected.value];
        const response = await loadRecruitmentReport({ params: query(ExportFormat.Json) });
        if (group === RecruitmentReportGroup.Summary) {
            headers.value = [{ labelKey: 'employer.reports.metric' }, { labelKey: 'components.chart.valueHeader' }];
            rows.value = Object.entries(response.data).map(([key, value]) => [labels.value[key], value]);
        } else {
            headers.value = [{ labelKey: 'employer.reports.group' }, ...metrics.map((key) => ({ label: labels.value[key] }))];
            rows.value = response.data.map((row) => [row.label, ...metrics.map((key) => row[key])]);
        }
    });
}
</script>

<template>
  <PageHeader :title="uiText('employer.ui.report-builder')" :description="uiText('employer.reports.intro')" />
  <WorkspaceStatus layout="form" :loading="loading" :error="error" :error-state="errorState" @retry="load">
    <UiRegion v-if="data" class="grid items-start gap-5 xl:layout-report-editor">
      <UiForm validation-route="audience.employer.reports" :class="panel" class="space-y-4" @submit="preview">
        <UiRegion class="grid gap-3 sm:grid-cols-2">
          <FormField name="from" icon="calendar" :label="uiText('employer.ui.applications-from')"><FormDatePicker v-model="draft.from" :max="draft.to || undefined" /></FormField>
          <FormField name="to" icon="calendar" :label="uiText('employer.ui.applications-through')"><FormDatePicker v-model="draft.to" :min="draft.from || undefined" /></FormField>
        </UiRegion>
        <FormField name="job_id" icon="jobs" :label="uiText('common.ui.vacancy')">
          <FormSelect v-model="draft.job_id" :options="jobOptions" :placeholder="uiText('employer.ui.all-vacancies')" />
        </FormField>
        <FormField name="group" icon="category" :label="uiText('employer.ui.group-by')">
          <FormSelect v-model="draft.group" :options="groupOptions" />
        </FormField>
        <FormGroup class="grid gap-2 sm:grid-cols-2" icon="statistics" :legend="uiText('employer.ui.metrics')" legend-class="mb-2 text-sm font-semibold">
          <FormCheckbox icon="statistics" v-for="[key, label] in allowed" :key="key" v-model="chosen" class="mt-1" :value="key" :label="label" />
        </FormGroup>
        <OperationNotice :notice="notice" :problem="problem" />
        <UiRegion layout="actions">
          <UiButton type="submit" :class="primaryButton" :disabled="saving || !selected.length"><UiIcon name="view" size="inline" /> {{ uiText('common.ui.preview') }}</UiButton>
          <template v-if="selected.length">
            <UiButton icon="download" variant="secondary" v-for="format in formats" :key="format.value" :href="download(format.value)" :class="secondaryButton" download>{{ uiText('employer.ui.export-value1', undefined, { value1: uiText(format.labelKey) }) }}</UiButton>
          </template>
        </UiRegion>
      </UiForm>

      <UiRegion :class="panel" class="overflow-x-auto">
        <UiHeading as="h2" class="font-semibold">{{ uiText('employer.ui.report-preview') }}</UiHeading>
        <UiMatrix v-if="rows.length" class="mt-3" :columns="headers" :rows="rows" :caption="uiText('employer.ui.report-preview')">
          <template #heading="{ column }">{{ column.labelKey ? uiText(column.labelKey) : column.label }}</template>
          <template #default="{ row, position }">{{ row[position] ?? '—' }}</template>
        </UiMatrix>
        <UiText inherit v-else class="mt-3 text-sm text-secondary">{{ uiText('employer.reports.previewEmpty') }}</UiText>
      </UiRegion>
    </UiRegion>
    <RecruitmentDocuments v-if="data?.company_id" subject="report" :owner="data.company_id" :company-id="data.company_id" class="mt-4" />
  </WorkspaceStatus>
</template>
