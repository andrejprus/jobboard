<script setup>
import { JobLifecycle, JobManagementSort, ModerationStatus, SortDirection } from '@/generated/enums';
import { computed, inject, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useLanguageStore } from '@/stores/language';
import { formatNumber } from '@/localization/format';
import { formatDate, humanize, useWorkspaceData } from '@/composables/employerWorkspace';
import UiDataTable from '@/components/tables/UiDataTable.vue';
import UiStatusBadge from '@/components/data-display/UiStatusBadge.vue';
import { jobLifecyclePresentation } from '@/components/data-display/enumStatus';
import UiButton from '@/components/ui/UiButton.vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import FormCheckbox from '@/components/forms/FormCheckbox.vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import UiPagination from '@/components/navigation/UiPagination.vue';
import WorkspaceStatus from '@/components/feedback/WorkspaceStatus.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
import JobManagementDialog from '../components/JobManagementDialog.vue';
import JobManagementMetrics from '../components/JobManagementMetrics.vue';
import JobDraftsTable from '../components/JobDraftsTable.vue';
import { formatJobSalary } from '../utils/jobPresentation';
import { jobActionLabels, jobBulkActions, jobLifecycleStates, jobManagementSorts, jobPriorities } from '../utils/management';

const route = useRoute();
const router = useRouter();
const language = useLanguageStore();
const { text: t } = language;
const lifecycleLabel = (status) => t(jobLifecyclePresentation[status]?.label, humanize(status));
const company = inject('selectedEmployerCompany', ref(null));
const canManage = computed(() => company.value?.abilities?.includes('jobs.manage') === true);
const canCreate = computed(() => company.value?.can_create_jobs === true);
const canSeeApplications = computed(() => company.value?.abilities?.includes('applications.view') === true);
const layout = ref('table');
const dialog = ref(null);
const selected = ref([]);
const groupedAction = ref('');
const notice = ref('');
const current = reactive({ search: '', lifecycle: '', priority: '' });

const compactMedia = typeof window.matchMedia === 'function' ? window.matchMedia('(max-width: 639px)') : null;
if (compactMedia?.matches) layout.value = 'cards';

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
const orderLabel = computed(() => t(direction.value === SortDirection.Asc ? 'employer.jobs.ascending' : 'employer.jobs.descending'));
const { data, meta, loading, error, load, scoped } = useWorkspaceData('/jobs', { filters: () => ({
    view: 'management', search: search.value || undefined, lifecycle: state.value || undefined, priority: priority.value || undefined,
    sort: sort.value === JobManagementSort.ApplicationsCount && company.value && !canSeeApplications.value ? undefined : sort.value,
    direction: direction.value, page: page.value, per_page: perPage.value,
}) });
const columns = computed(() => [
    ...(canManage.value ? [{ key: 'select', labelKey: 'employer.jobs.selection' }] : []),
    { key: 'title', labelKey: 'common.ui.vacancy', sortable: true },
    { key: 'published_at', labelKey: 'common.ui.published', sortable: true },
    { key: 'expires_at', labelKey: 'jobForm.fields.expiresOn', sortable: true },
    { key: 'priority', labelKey: 'common.ui.priority', sortable: true },
    { key: 'workload', labelKey: 'employer.jobs.workload' },
    { key: 'actions', labelKey: 'common.ui.actions' },
]);
const sortChoices = computed(() => [
    { value: JobManagementSort.PublishedAt, label: t('common.ui.published') },
    { value: JobManagementSort.ExpiresAt, label: t('jobForm.fields.expiresOn') },
    { value: JobManagementSort.Title, label: t('common.ui.vacancy') },
    { value: JobManagementSort.Priority, label: t('common.ui.priority') },
    { value: JobManagementSort.ViewsCount, label: t('employer.ui.views') },
    ...(canSeeApplications.value ? [{ value: JobManagementSort.ApplicationsCount, label: t('navigation.admin.applications') }] : []),
]);
const availableRows = computed(() => (data.value ?? []).filter((row) => jobBulkActions.some((name) => row.actions.includes(name))));
const selectedRows = computed(() => availableRows.value.filter((row) => selected.value.includes(row.id)));
const availableBulkActions = computed(() => selectedRows.value.length
    ? jobBulkActions.filter((name) => selectedRows.value.every((row) => row.actions.includes(name))) : []);
const bulkChoices = computed(() => [{ value: '', label: t('employer.ui.choose-an-action') }, ...availableBulkActions.value.map((name) => ({
    value: name, label: t(jobActionLabels[name]),
}))]);
const hasSelection = computed(() => selectedRows.value.length > 0);
const allSelected = computed(() => availableRows.value.length > 0 && selectedRows.value.length === Math.min(availableRows.value.length, 25));

watch([search, state, priority], () => Object.assign(current, { search: search.value, lifecycle: state.value, priority: priority.value }), { immediate: true });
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

function selectPage() {
    selected.value = allSelected.value ? [] : availableRows.value.slice(0, 25).map(({ id }) => id);
}

function toggle(id, checked) {
    selected.value = checked ? [...selected.value, id] : selected.value.filter((item) => item !== id);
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
const salary = (row) => formatJobSalary(row.salary, row.salary_range, row.currency, language.current, t);
</script>

<template>
  <PageHeader :title="t('employer.ui.vacancies')" :description="t('employer.jobs.intro')">
    <template v-if="canManage" #actions>
      <UiButton :to="scoped('/employer/jobs', { lifecycle: JobLifecycle.Draft })" variant="secondary">{{ t('employer.ui.my-drafts') }}</UiButton>
      <UiButton v-if="canCreate" :to="scoped('/employer/jobs/new')">
        <template #leading><UiIcon name="add" size="button" /></template>{{ t('common.ui.create-vacancy') }}
      </UiButton>
    </template>
  </PageHeader>
  <form class="workspace-panel mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-5" @submit.prevent="apply">
    <FormField id="job-management-search" :label="t('common.ui.search')" class="xl:col-span-2">
      <FormInput v-model="current.search" type="search" :maxlength="150" />
    </FormField>
    <FormField id="job-management-status" :label="t('common.ui.status')">
      <FormSelect v-model="current.lifecycle" :options="[{ value: '', label: t('common.ui.all-statuses') }, ...jobLifecycleStates.map((value) => ({ value, label: lifecycleLabel(value) }))]" />
    </FormField>
    <FormField id="job-management-priority" :label="t('common.ui.priority')">
      <FormSelect v-model="current.priority" :options="[{ value: '', label: t('jobs.ui.any') }, ...jobPriorities.map((value) => ({ value, label: humanize(value) }))]" />
    </FormField>
    <div class="flex flex-wrap items-end gap-2">
      <UiButton type="submit">{{ t('common.ui.apply-filters') }}</UiButton>
      <UiButton variant="secondary" @click="clear">{{ t('employer.jobs.reset') }}</UiButton>
    </div>
  </form>

  <section v-if="state === JobLifecycle.Draft && canManage" aria-labelledby="job-management-personal-drafts" class="mb-6 space-y-3">
    <h2 id="job-management-personal-drafts" class="text-section-title font-semibold text-strong">{{ t('jobForm.ui.my-vacancy-drafts') }}</h2>
    <JobDraftsTable new-only :search="search" />
  </section>

  <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
    <div class="flex flex-wrap gap-2">
      <UiButton variant="secondary" :aria-pressed="layout === 'table'" @click="layout = 'table'">{{ t('employer.jobs.table') }}</UiButton>
      <UiButton variant="secondary" :aria-pressed="layout === 'cards'" @click="layout = 'cards'">{{ t('employer.jobs.cards') }}</UiButton>
    </div>
    <p v-if="layout === 'cards' && meta.total != null" class="text-sm text-secondary" role="status">{{ t('employer.jobs.results', undefined, { count: formatNumber(meta.total) }) }}</p>
    <div class="flex flex-wrap items-end gap-3">
      <FormField id="job-management-sort" :label="t('employer.jobs.sort')">
        <FormSelect :model-value="sort" :options="sortChoices" @update:model-value="pickSort($event)" />
      </FormField>
      <UiButton variant="secondary" :aria-label="orderLabel + '. ' + t('employer.jobs.reverseOrder')" @click="pickSort(sort, direction === SortDirection.Asc ? SortDirection.Desc : SortDirection.Asc)">
        <template #leading><UiIcon name="sort" size="button" /></template>{{ orderLabel }}
      </UiButton>
    </div>
  </div>

  <div v-if="canManage && availableRows.length" class="workspace-panel mb-4 flex flex-wrap items-end gap-3">
    <UiButton variant="secondary" @click="selectPage">{{ t(allSelected ? 'employer.jobs.clearSelection' : 'employer.jobs.selectPage') }}</UiButton>
    <p v-if="hasSelection" role="status" class="self-center text-sm text-secondary">{{ t('employer.jobs.selectionCount', undefined, { count: selectedRows.length }) }}</p>
    <FormField v-if="hasSelection" id="job-management-bulk" :label="t('employer.jobs.bulkAction')">
      <FormSelect v-model="groupedAction" :options="bulkChoices" :disabled="!availableBulkActions.length" />
    </FormField>
    <UiButton v-if="hasSelection" :disabled="!groupedAction" @click="startBulk">{{ t('common.ui.apply-action') }}</UiButton>
  </div>
  <p v-if="notice" role="status" class="mb-4 text-sm text-success">{{ notice }}</p>

  <UiDataTable v-if="layout === 'table'" :columns="columns" :rows="data ?? []" :caption="t('employer.ui.company-vacancies')" :loading="loading" :error="error"
    :sort="{ key: sort, dir: direction }" :page="meta.current_page ?? page" :last-page="meta.last_page ?? 1" :total="meta.total ?? null"
    :empty-title="t('employer.ui.no-vacancies-found')" @retry="load" @sort="pickSort($event.key, $event.dir)" @update:page="changePage">
    <template #cell-select="{ row }">
      <FormCheckbox v-if="rowSelectable(row)" :model-value="selected.includes(row.id)" :disabled="selected.length >= 25 && !selected.includes(row.id)"
        :aria-label="t('employer.jobs.selectVacancy', undefined, { title: row.title })" @update:model-value="toggle(row.id, $event)" />
    </template>
    <template #cell-title="{ row }">
      <div class="min-w-40 space-y-1">
        <RouterLink :to="scoped(`/employer/jobs/${row.id}`)" class="wrap-anywhere font-semibold text-info underline">{{ row.title }}</RouterLink>
        <div><UiStatusBadge :status="row.lifecycle" :label="lifecycleLabel(row.lifecycle)"
          :variant="jobLifecyclePresentation[row.lifecycle]?.variant" :icon="jobLifecyclePresentation[row.lifecycle]?.icon" /></div>
        <p v-if="row.moderation_status === ModerationStatus.Hidden" class="text-secondary">{{ t('employer.jobs.moderationHidden') }}</p>
        <p v-if="row.location" class="wrap-anywhere text-secondary">{{ row.location }}</p>
        <p v-if="salary(row)" class="wrap-anywhere text-strong">{{ salary(row) }}</p>
      </div>
    </template>
    <template #cell-published_at="{ row }">{{ formatDate(row.published_at) }}</template>
    <template #cell-expires_at="{ row }">{{ formatDate(row.expires_at) }}</template>
    <template #cell-priority="{ row }">
      <div class="min-w-32 space-y-1">
        <UiStatusBadge :status="row.priority" :label="humanize(row.priority)" :dot="false" />
        <p class="wrap-anywhere text-secondary">{{ row.recruiter?.name ?? t('employer.ui.unassigned') }}</p>
        <p v-if="row.department" class="wrap-anywhere text-secondary">{{ row.department.name }}</p>
      </div>
    </template>
    <template #cell-workload="{ row }"><JobManagementMetrics :job="row" class="min-w-44" /></template>
    <template #cell-actions="{ row }">
      <UiButton variant="secondary" :aria-label="t('employer.jobs.actionsFor', undefined, { title: row.title })" @click="dialog = { job: row }">
        {{ t('common.ui.actions') }}
      </UiButton>
    </template>
  </UiDataTable>
  <WorkspaceStatus v-else :loading="loading" :error="error" @retry="load">
    <StateBlock v-if="!data?.length" state="empty" :title="t('employer.ui.no-vacancies-found')" />
    <div v-else class="grid gap-4 lg:grid-cols-2">
      <UiCard v-for="row in data" :key="row.id" as="article" data-test="job-management-card">
        <div class="space-y-4">
          <div class="flex flex-wrap items-start justify-between gap-3">
            <h2 class="min-w-0 flex-1 wrap-anywhere text-card-title">
              <RouterLink :to="scoped(`/employer/jobs/${row.id}`)" class="text-info underline">{{ row.title }}</RouterLink>
            </h2>
            <UiStatusBadge :status="row.lifecycle" :label="lifecycleLabel(row.lifecycle)"
              :variant="jobLifecyclePresentation[row.lifecycle]?.variant" :icon="jobLifecyclePresentation[row.lifecycle]?.icon" />
          </div>
          <p v-if="row.moderation_status === ModerationStatus.Hidden" class="text-sm text-secondary">{{ t('employer.jobs.moderationHidden') }}</p>
          <p v-if="row.location || salary(row)" class="wrap-anywhere text-sm text-secondary">{{ [row.location, salary(row)].filter(Boolean).join(' · ') }}</p>
          <dl class="grid grid-cols-2 gap-3 text-sm">
            <div><dt class="text-secondary">{{ t('common.ui.published') }}</dt><dd>{{ formatDate(row.published_at) }}</dd></div>
            <div><dt class="text-secondary">{{ t('jobForm.fields.expiresOn') }}</dt><dd>{{ formatDate(row.expires_at) }}</dd></div>
            <div><dt class="text-secondary">{{ t('common.ui.responsible-recruiter') }}</dt><dd class="wrap-anywhere">{{ row.recruiter?.name ?? t('employer.ui.unassigned') }}</dd></div>
            <div><dt class="text-secondary">{{ t('jobForm.ui.department') }}</dt><dd class="wrap-anywhere">{{ row.department?.name ?? '—' }}</dd></div>
            <div><dt class="text-secondary">{{ t('common.ui.priority') }}</dt><dd>{{ humanize(row.priority) }}</dd></div>
          </dl>
          <JobManagementMetrics :job="row" />
          <div class="flex flex-wrap items-center justify-between gap-3">
            <FormCheckbox v-if="canManage && rowSelectable(row)" :model-value="selected.includes(row.id)" :disabled="selected.length >= 25 && !selected.includes(row.id)"
              :aria-label="t('employer.jobs.selectVacancy', undefined, { title: row.title })" @update:model-value="toggle(row.id, $event)" />
            <UiButton variant="secondary" :aria-label="t('employer.jobs.actionsFor', undefined, { title: row.title })" @click="dialog = { job: row }">
              {{ t('common.ui.actions') }}
            </UiButton>
          </div>
        </div>
      </UiCard>
    </div>
    <UiPagination class="mt-4" :page="meta.current_page ?? page" :last-page="meta.last_page ?? 1" size="md" compact @update:page="changePage" />
  </WorkspaceStatus>
  <JobManagementDialog v-if="dialog" v-bind="dialog" @close="dialog = null" @updated="updated" />
</template>
