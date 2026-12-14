<script setup>
import UiRegion from '@/components/layouts/UiRegion.vue';
import { pagePath } from '../../../router/pagePath.ts';
import * as apiRoutes from '@/generated/apiRoutes';

import UiButton from '@/components/ui/UiButton.vue';
import UiForm from '@/components/forms/UiForm.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import FormSearchActions from '@/components/forms/FormSearchActions.vue';
import { useLanguageStore } from '@/stores/language';
import { defineAsyncComponent, computed, reactive, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { FormDatePicker, FormField, FormSelect } from '@/components/forms';
import UiDataTable from '@/components/tables/UiDataTable.vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
import UiStatCard from '@/components/charts/UiStatCard.vue';
import WorkspaceStatus from '../../../components/feedback/WorkspaceStatus.vue';
import { secondaryButton, useWorkspaceData } from '../../../composables/employerWorkspace';

const UiChart = defineAsyncComponent(() => import('@/components/charts/UiChart.vue'));

const filters = ref({});
const route = useRoute();
const linkedVacancy = computed(() => typeof route.query.job_id === 'string' && /^[1-9]\d{0,14}$/.test(route.query.job_id)
    ? route.query.job_id : '');

const draft = reactive({ from: '', to: '', job_id: '' });
const { data, loading, error, errorState, load, scoped } = useWorkspaceData(apiRoutes.audienceEmployerAnalytics(), { filters: () => filters.value });
const { data: jobs } = useWorkspaceData(apiRoutes.audienceEmployerJobsIndex(), { filters: () => ({ per_page: 50 }) });
const { data: extraJob } = useWorkspaceData(() => linkedVacancy.value && jobs.value
    && !jobs.value.some(({ id }) => String(id) === linkedVacancy.value) ? apiRoutes.audienceEmployerJobsShow(linkedVacancy.value) : null);
const vacancyOptions = computed(() => extraJob.value && !jobs.value?.some(({ id }) => id === extraJob.value.id)
    ? [extraJob.value, ...(jobs.value ?? [])] : jobs.value ?? []);
watch(linkedVacancy, (id) => {
    draft.job_id = id;
    filters.value = { ...filters.value, job_id: id || undefined };
}, { immediate: true });

const trend = computed(() => [...(data.value?.trend ?? [])].reverse().map((row) => ({ label: row.label, value: row.applications })));
const sources = computed(() => (data.value?.sources ?? []).map((row) => ({ label: row.label, value: row.applications })));
const columns = [
    { key: 'label', labelKey: 'common.ui.vacancy' }, { key: 'applications', labelKey: 'navigation.admin.applications' },
    { key: 'hires', labelKey: 'employer.ui.hires' }, { key: 'rejections', labelKey: 'employer.ui.rejections' },
];
const recruiterColumns = [{ key: 'label', labelKey: 'employer.ui.recruiter' }, { key: 'changes', labelKey: 'employer.ui.stage-updates' }];

function apply() {
    filters.value = Object.fromEntries(Object.entries(draft).filter(([, value]) => value));
}

const { text: uiText } = useLanguageStore();
</script>

<template>
  <PageHeader :title="uiText('employer.ui.recruitment-analytics')" :description="uiText('employer.analytics.intro')">
    <template #actions><UiButton icon="report" variant="secondary" :to="scoped(pagePath('employer.reports'))" :class="secondaryButton">{{ uiText('employer.ui.build-a-report') }}</UiButton></template>
  </PageHeader>
  <UiForm validation-route="audience.employer.analytics" :validation-values="draft" class="mb-5 grid min-w-0 items-start gap-3 sm:grid-cols-2 lg:grid-cols-3" @submit="apply">
    <FormField name="from" icon="calendar" :label="uiText('employer.ui.applications-from')"><FormDatePicker v-model="draft.from" :max="draft.to || undefined" /></FormField>
    <FormField name="to" icon="calendar" :label="uiText('employer.ui.applications-through')"><FormDatePicker v-model="draft.to" :min="draft.from || undefined" /></FormField>
    <FormField name="job_id" icon="jobs" :label="uiText('common.ui.vacancy')">
      <FormSearchActions>
        <FormSelect v-model="draft.job_id" :options="vacancyOptions.map(({ id, title }) => ({ value: id, label: title }))" :placeholder="uiText('employer.ui.all-vacancies')" />
        <template #actions>
          <UiButton variant="secondary" type="submit" :class="secondaryButton"><UiIcon name="filters" size="inline" /> {{ uiText('common.ui.apply-filters') }}</UiButton>
        </template>
      </FormSearchActions>
    </FormField>
  </UiForm>
  <WorkspaceStatus layout="dashboard" :loading="loading" :error="error" :error-state="errorState" @retry="load">
    <UiRegion v-if="data" class="space-y-5">
      <UiRegion class="grid grid-cols-2 gap-3 sm:grid-cols-3 2xl:grid-cols-5">
        <UiStatCard v-for="(label, name) in data.labels" :key="name" :label="label" :value="data.metrics[name]" />
      </UiRegion>
      <UiRegion v-if="data.company_structure" class="grid grid-cols-2 gap-3 sm:grid-cols-3">
        <UiStatCard :label="uiText('company.public.locations')" :value="data.company_structure.locations_count" />
        <UiStatCard :label="uiText('company.public.departmentStructure')" :value="data.company_structure.departments_count" />
        <UiStatCard :label="uiText('company.management.activeRecruiters')" :value="data.company_structure.active_recruiters_count" />
      </UiRegion>
      <UiRegion class="grid gap-5 xl:grid-cols-2">
        <UiChart :title="uiText('employer.ui.applications-by-month')" :data="trend"
          :value-label="uiText('employer.dashboard.applications')" :label-label="uiText('employer.ui.month')" show-table-control />
        <UiChart :title="uiText('employer.ui.application-sources')" :data="sources"
          :value-label="uiText('employer.dashboard.applications')" :label-label="uiText('employer.ui.application-sources')" show-table-control />
      </UiRegion>
      <UiDataTable table-key="employer.analytics-jobs" :columns="columns" :rows="data.jobs" row-key="label" :caption="uiText('employer.ui.vacancy-results')" :empty-title="uiText('employer.analytics.emptyApplications')" />
      <UiDataTable table-key="employer.analytics-recruiters" :columns="recruiterColumns" :rows="data.recruiter_activity" row-key="label" :caption="uiText('employer.ui.recruiter-activity')" :empty-title="uiText('employer.analytics.emptyStageChanges')" />
    </UiRegion>
  </WorkspaceStatus>
</template>
