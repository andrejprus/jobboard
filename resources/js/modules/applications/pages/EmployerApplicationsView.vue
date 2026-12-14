<script setup>
import UiText from '@/components/ui/UiText.vue';
import { pagePath } from '../../../router/pagePath.ts';
import * as apiRoutes from '@/generated/apiRoutes';

import UiButton from '@/components/ui/UiButton.vue';
import UiLink from '@/components/ui/UiLink.vue';
import UiForm from '@/components/forms/UiForm.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import FormSearchActions from '@/components/forms/FormSearchActions.vue';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import { useLanguageStore } from '@/stores/language';
import { useAuthStore } from '@/stores/auth';
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import UiDataTable from '@/components/tables/UiDataTable.vue';
import { FormCheckbox, FormField, FormSelect } from '@/components/forms';
import FormAutocomplete from '@/components/forms/FormAutocomplete.vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
import { formatDate, humanize, secondaryButton, useWorkspaceData } from '../../../composables/employerWorkspace';

const page = ref(1);
const search = ref('');
const selected = ref('');
const comparing = ref([]);
const filters = ref({});
const route = useRoute();
const auth = useAuthStore();
const workspace = computed(() => [auth.user?.id, route.query.company_id ?? auth.user?.company?.id].join('/'));
const linkedVacancy = computed(() => typeof route.query.job_id === 'string' && /^[1-9]\d{0,14}$/.test(route.query.job_id)
    ? route.query.job_id : '');

// Reset a private name filter before the list watcher can request another company's rows.
watch(workspace, () => {
    page.value = 1;
    search.value = '';
    selected.value = linkedVacancy.value;
    comparing.value = [];
    filters.value = { job_id: selected.value || undefined };
});
const { data, meta, loading, error, errorState, load, scoped } = useWorkspaceData(apiRoutes.audienceEmployerApplicationsIndex(), { filters: () => ({ ...filters.value, page: page.value }) });
const applicantNames = computed(() => (data.value ?? [])
    .filter(row => !selected.value || String(row.job.id) === String(selected.value))
    .map(row => ({ value: row.candidate.name, icon: 'candidate' })));
const { data: jobs } = useWorkspaceData(apiRoutes.audienceEmployerJobsIndex(), { filters: () => ({ per_page: 50 }) });
const { data: extraJob } = useWorkspaceData(() => linkedVacancy.value && jobs.value
    && !jobs.value.some(({ id }) => String(id) === linkedVacancy.value) ? apiRoutes.audienceEmployerJobsShow(linkedVacancy.value) : null);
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
      <UiButton icon="ats" variant="secondary" :to="scoped(pagePath('employer.pipeline'))" :class="secondaryButton">{{ uiText('employer.ui.open-pipeline') }}</UiButton>
      <UiButton icon="comparison" variant="secondary" v-if="comparing.length >= 2 && comparing.length <= 8" :to="scoped(pagePath('employer.candidates.compare'), { application_ids: comparing.join(',') })" :class="secondaryButton">{{ uiText('employer.ui.compare-scorecards') }}</UiButton>
    </template>
  </PageHeader>
  <UiForm validation-route="audience.employer.applications.index" class="mb-4 grid min-w-0 items-start gap-3 md:grid-cols-2" @submit="apply">
    <FormField name="search" icon="profile" :label="uiText('employer.ui.candidate-name')">
      <FormSearchActions>
        <FormAutocomplete v-model="search" type="search" icon="profile" :context-key="workspace" :suggestions="applicantNames" :maxlength="150" />
        <template #actions>
          <UiButton variant="secondary" type="submit" :class="secondaryButton"><UiIcon name="filters" size="inline" /> {{ uiText('common.ui.apply-filters') }}</UiButton>
        </template>
      </FormSearchActions>
    </FormField>
    <FormField icon="jobs" :label="uiText('common.ui.vacancy')">
      <FormSelect v-model="selected" :options="vacancyOptions.map(({ id, title }) => ({ value: id, label: title }))" :placeholder="uiText('employer.ui.all-vacancies')" />
    </FormField>
  </UiForm>
  <UiDataTable table-key="employer.applications" :columns="columns" :rows="data ?? []" :caption="uiText('employer.ui.company-applicants')" :loading="loading" :error="error" :error-state="errorState"
    :page="meta.current_page ?? page" :last-page="meta.last_page ?? 1" :total="meta.total ?? null"
    :empty-title="uiText('employer.ui.no-applications-found')" @retry="load" @update:page="page = $event">
    <template #cell-compare="{ row }">
      <FormCheckbox icon="comparison" v-model="comparing" :value="row.id"
        :aria-label="uiText('employer.applications.compareCandidate', undefined, { name: row.candidate.name })" />
    </template>
    <template #cell-candidate="{ row }">
      <UiLink :to="scoped(pagePath('employer.applications.show', { id: row.id }))" purpose="record" class="inline-flex items-center gap-2 font-semibold">
        <UiAvatar :name="row.candidate.name" :src="row.candidate.avatar_url" :size="32" decorative />
        <UiText as="span" inherit class="min-w-0 wrap-anywhere">{{ row.candidate.name }}</UiText>
      </UiLink>
    </template>
    <template #cell-job="{ row }">{{ row.job.title }}</template>
    <template #cell-status="{ row }">{{ humanize(row.status) }}</template>
    <template #cell-created_at="{ row }">{{ formatDate(row.created_at) }}</template>
  </UiDataTable>
</template>
