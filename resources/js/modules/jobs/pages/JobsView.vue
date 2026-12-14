<script setup>
import '../../../../scss/layouts/_employer-records.scss';
import UiText from '@/components/ui/UiText.vue';
import UiRegion from '@/components/layouts/UiRegion.vue';
import JobManagementFilters from '../components/JobManagementFilters.vue';
import JobManagementToolbar from '../components/JobManagementToolbar.vue';
import JobManagementTitle from '../components/JobManagementTitle.vue';
import JobManagementCard from '../components/JobManagementCard.vue';
import { pagePath } from '../../../router/pagePath.ts';
import * as apiRoutes from '@/generated/apiRoutes';

import UiHeading from '@/components/ui/UiHeading.vue';
import { JobLifecycle, JobManagementSort, SortDirection } from '@/generated/enums';
import { computed, inject, onScopeDispose, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useLanguageStore } from '@/stores/language';
import { formatDate, humanize, useWorkspaceData } from '@/composables/employerWorkspace';
import UiDataTable from '@/components/tables/UiDataTable.vue';
import UiStatusBadge from '@/components/data-display/UiStatusBadge.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import FormField from '@/components/forms/FormField.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
import JobManagementDialog from '../components/JobManagementDialog.vue';
import JobManagementMetrics from '../components/JobManagementMetrics.vue';
import JobDraftsTable from '../components/JobDraftsTable.vue';
import { jobActionLabels, jobBulkActions, jobLifecycleStates, jobManagementSorts, jobPriorities } from '../utils/management';

const route = useRoute();
const router = useRouter();
const language = useLanguageStore();
const { text: t } = language;
const company = inject('selectedEmployerCompany', ref(null));
const canManage = computed(() => company.value?.abilities?.includes('jobs.manage') === true);
const canCreate = computed(() => company.value?.can_create_jobs === true);
const canSeeApplications = computed(() => company.value?.abilities?.includes('applications.view') === true);
const compactMedia = typeof window.matchMedia === 'function' ? window.matchMedia('(width < 40rem)') : null;
const compact = ref(compactMedia?.matches ?? false);
const layoutPreference = ref(null);
const layout = computed({
    get: () => layoutPreference.value ?? (compact.value ? 'cards' : 'table'),
    set: (value) => { layoutPreference.value = value; },
});
function changeLayout(event) { compact.value = event.matches; }
compactMedia?.addEventListener('change', changeLayout);
onScopeDispose(() => compactMedia?.removeEventListener('change', changeLayout));
const dialog = ref(null);
const selected = ref([]);
const groupedAction = ref('');
const notice = ref('');
const current = reactive({ search: '', lifecycle: '', priority: '' });

const search = computed(() => typeof route.query.search === 'string' ? route.query.search.slice(0, 150) : '');
const state = computed(() => jobLifecycleStates.includes(route.query.lifecycle) ? route.query.lifecycle : '');
const priority = computed(() => jobPriorities.includes(route.query.priority) ? route.query.priority : '');
const sort = computed(() => jobManagementSorts.includes(route.query.sort) ? route.query.sort : JobManagementSort.PublishedAt);
const direction = computed(() => route.query.direction === SortDirection.Asc ? SortDirection.Asc : SortDirection.Desc);
const page = computed(() => {
    const n = Number(route.query.page);
    return Number.isInteger(n) && n > 0 && n <= 1_000_000 ? n : 1;
});
const perPage = computed(() => {
    const n = Number(route.query.per_page);
    return Number.isInteger(n) && n > 0 && n <= 50 ? n : 15;
});
const { data, meta, loading, refreshing, stale, error, errorState, load, refresh, scoped } = useWorkspaceData(apiRoutes.audienceEmployerJobsIndex(), { locale: () => language.current, filters: () => ({
    view: 'management', search: search.value || undefined, lifecycle: state.value || undefined, priority: priority.value || undefined,
    sort: sort.value === JobManagementSort.ApplicationsCount && company.value && !canSeeApplications.value ? undefined : sort.value,
    direction: direction.value, page: page.value, per_page: perPage.value,
}) });
const columns = computed(() => [
    { key: 'title', labelKey: 'common.ui.vacancy', sortable: true },
    { key: 'published_at', labelKey: 'common.ui.published', sortable: true },
    { key: 'expires_at', labelKey: 'jobForm.fields.expiresOn', sortable: true },
    { key: 'priority', labelKey: 'common.ui.priority', sortable: true },
    { key: 'workload', labelKey: 'employer.jobs.workload' },
    { key: 'actions', labelKey: 'common.ui.actions' },
]);
const availableRows = computed(() => (data.value ?? []).filter((row) => jobBulkActions.some((name) => row.actions.includes(name))));
const selectedRows = computed(() => availableRows.value.filter((row) => selected.value.includes(row.id)));
const availableBulkActions = computed(() => selectedRows.value.length
    ? jobBulkActions.filter((name) => selectedRows.value.every((row) => row.actions.includes(name))) : []);
const bulkChoices = computed(() => [{ value: '', label: t('employer.ui.choose-an-action') }, ...availableBulkActions.value.map((name) => ({
    value: name, label: t(jobActionLabels[name]),
}))]);
const hasSelection = computed(() => selectedRows.value.length > 0);

watch([search, state, priority, () => route.query.company_id], () => Object.assign(current, {
    search: search.value, lifecycle: state.value, priority: priority.value,
}), { immediate: true });
watch([search, state, priority, sort, direction, page, perPage, () => route.query.company_id], () => {
    selected.value = [];
    groupedAction.value = '';
    dialog.value = null;
});
watch(availableBulkActions, (actions) => {
    if (!actions.includes(groupedAction.value)) groupedAction.value = '';
});

function change(query) {
    return router.push({ query: { ...route.query, ...query } });
}

function apply() {
    change({ search: current.search.trim() || undefined, lifecycle: current.lifecycle || undefined, priority: current.priority || undefined, page: undefined });
}

function clear() {
    change({ search: undefined, lifecycle: undefined, priority: undefined, page: undefined });
    Object.assign(current, { search: '', lifecycle: '', priority: '' });
}

function pickSort(key, dir = direction.value) {
    change({ sort: key, direction: dir, page: undefined });
}

function changePage(next) {
    change({ page: next === 1 ? undefined : String(next) });
}

function startBulk() {
    if (groupedAction.value && availableBulkActions.value.includes(groupedAction.value)) {
        dialog.value = { ids: selectedRows.value.map(({ id }) => id), bulkAction: groupedAction.value };
    }
}

async function updated(message) {
    dialog.value = null;
    notice.value = message;
    selected.value = [];
    await load();
    if (meta.value.last_page && page.value > meta.value.last_page) changePage(meta.value.last_page);
}

const rowSelectable = (row) => jobBulkActions.some((name) => row.actions.includes(name));
const selectionLabel = (row) => t('employer.jobs.selectVacancy', undefined, { title: row.title });
</script>

<template>
  <PageHeader :title="t('employer.ui.vacancies')" :description="t('employer.jobs.intro')">
    <template v-if="canManage" #actions>
      <UiButton icon="draft" :to="scoped(pagePath('employer.jobs'), { lifecycle: JobLifecycle.Draft })" variant="secondary">{{ t('employer.ui.my-drafts') }}</UiButton>
      <UiButton v-if="canCreate" :to="scoped(pagePath('employer.jobs.new'))">
        <template #leading><UiIcon name="add" size="button" /></template>{{ t('common.ui.create-vacancy') }}
      </UiButton>
    </template>
  </PageHeader>
  <JobManagementFilters :key="route.query.company_id" :jobs="stale ? [] : data ?? []"
    v-model:search="current.search" v-model:lifecycle="current.lifecycle" v-model:priority="current.priority"
    @apply="apply" @clear="clear" />

  <UiRegion as="section" v-if="state === JobLifecycle.Draft && canManage" aria-labelledby="job-management-personal-drafts" class="mb-6 space-y-3">
    <UiHeading as="h2" id="job-management-personal-drafts" class="text-section-title font-semibold text-strong">{{ t('jobForm.ui.my-vacancy-drafts') }}</UiHeading>
    <JobDraftsTable new-only :search="search" />
  </UiRegion>

  <JobManagementToolbar v-model:layout="layout" :loading="loading" :refreshing="refreshing" :can-see-applications="canSeeApplications"
    :sort="sort" :direction="direction" @refresh="refresh" @sort="pickSort" />

  <UiText inherit v-if="notice" role="status" class="mb-4 text-sm text-success">{{ notice }}</UiText>

  <UiDataTable v-model:selected-ids="selected" table-key="employer.jobs" :layout="layout" card-grid-class="employer-job-cards"
    :columns="columns" :rows="data ?? []" :caption="t('employer.ui.company-vacancies')"
    :loading="loading && !refreshing" :refreshing="refreshing" :stale="stale" :error="error" :error-state="errorState"
    :selectable="canManage" :can-select="rowSelectable" :selection-label="selectionLabel"
    :sort="{ key: sort, dir: direction }" :page="meta.current_page ?? page" :page-size="perPage" :last-page="meta.last_page ?? 1" :total="meta.total ?? null"
    :empty-title="t('employer.ui.no-vacancies-found')" @retry="refresh" @sort="pickSort($event.key, $event.dir)" @update:page="changePage">
    <template #selection="{ allSelected, togglePage, disabled }">
      <UiButton icon="verification" variant="secondary" :disabled="disabled" @click="togglePage(!allSelected)">{{ t(allSelected ? 'employer.jobs.clearSelection' : 'employer.jobs.selectPage') }}</UiButton>
      <UiText inherit v-if="hasSelection" role="status" class="text-sm text-secondary">{{ t('employer.jobs.selectionCount', undefined, { count: selectedRows.length }) }}</UiText>
      <FormField icon="jobs" v-if="hasSelection" id="job-management-bulk" :label="t('employer.jobs.bulkAction')">
        <FormSelect v-model="groupedAction" :options="bulkChoices" :disabled="disabled || !availableBulkActions.length" />
      </FormField>
      <UiButton icon="confirm" v-if="hasSelection" :disabled="disabled || !groupedAction" @click="startBulk">{{ t('common.ui.apply-action') }}</UiButton>
    </template>
    <template #cell-title="{ row }">
      <JobManagementTitle :row="row" :to="scoped(pagePath('employer.jobs.show', { id: row.id }))" />
    </template>
    <template #cell-published_at="{ row }">{{ formatDate(row.published_at) }}</template>
    <template #cell-expires_at="{ row }">{{ formatDate(row.expires_at) }}</template>
    <template #cell-priority="{ row }">
      <UiRegion class="min-w-32 space-y-1">
        <UiStatusBadge :status="row.priority" :label="humanize(row.priority)" :dot="false" />
        <UiText inherit class="wrap-anywhere text-secondary">{{ row.recruiter?.name ?? t('employer.ui.unassigned') }}</UiText>
        <UiText inherit v-if="row.department" class="wrap-anywhere text-secondary">{{ row.department.name }}</UiText>
      </UiRegion>
    </template>
    <template #cell-workload="{ row }"><JobManagementMetrics :job="row" /></template>
    <template #cell-actions="{ row, disabled }">
      <UiButton icon="more" variant="secondary" :disabled="disabled" :aria-label="t('employer.jobs.actionsFor', undefined, { title: row.title })" @click="dialog = { job: row }">
        {{ t('common.ui.actions') }}
      </UiButton>
    </template>
    <template #card="{ row, selectable, selected: checked, selectionDisabled, disabled, toggle }">
      <JobManagementCard :row="row" :to="scoped(pagePath('employer.jobs.show', { id: row.id }))"
        :selectable="selectable" :checked="checked" :disabled="disabled" :selection-disabled="selectionDisabled"
        :selection-label="selectionLabel(row)" @toggle="toggle" @actions="dialog = { job: row }" />
    </template>
  </UiDataTable>
  <JobManagementDialog v-if="dialog" v-bind="dialog" @close="dialog = null" @updated="updated" />
</template>
