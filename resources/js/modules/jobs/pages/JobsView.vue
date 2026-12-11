<script setup>
import UiDescriptionItem from '@/components/data-display/UiDescriptionItem.vue';
import { pagePath } from '../../../router/pagePath.ts';
import * as apiRoutes from '@/generated/apiRoutes';

import UiForm from '@/components/forms/UiForm.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import FormSearchActions from '@/components/forms/FormSearchActions.vue';
import { JobLifecycle, JobManagementSort, ModerationStatus, SortDirection } from '@/generated/enums';
import { computed, inject, onScopeDispose, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useLanguageStore } from '@/stores/language';
import { formatDate, humanize, useWorkspaceData } from '@/composables/employerWorkspace';
import UiDataTable from '@/components/tables/UiDataTable.vue';
import UiStatusBadge from '@/components/data-display/UiStatusBadge.vue';
import { jobLifecyclePresentation } from '@/components/data-display/enumStatus';
import UiButton from '@/components/ui/UiButton.vue';
import UiLink from '@/components/ui/UiLink.vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import FormCheckbox from '@/components/forms/FormCheckbox.vue';
import FormField from '@/components/forms/FormField.vue';
import FormSearchInput from '@/components/forms/FormSearchInput.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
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
const orderLabel = computed(() => t(direction.value === SortDirection.Asc ? 'employer.jobs.ascending' : 'employer.jobs.descending'));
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
const salary = (row) => formatJobSalary(row.salary, row.salary_range, row.currency, language.current, t);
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
  <UiForm validation-route="audience.employer.jobs.index" class="workspace-panel mb-4 grid gap-3 items-start sm:grid-cols-2 xl:grid-cols-4" @submit="apply">
    <FormField name="search" icon="search" id="job-management-search" :label="t('common.fields.search')" class="xl:col-span-2">
      <FormSearchActions>
        <FormSearchInput v-model="current.search" :maxlength="150" />
        <template #actions>
          <UiButton icon="filters" type="submit">{{ t('common.ui.apply-filters') }}</UiButton>
          <UiButton icon="restore" variant="secondary" @click="clear"><span class="sr-only sm:not-sr-only">{{ t('employer.jobs.reset') }}</span></UiButton>
        </template>
      </FormSearchActions>
    </FormField>
    <FormField name="lifecycle" icon="verification" id="job-management-status" :label="t('common.ui.status')">
      <FormSelect v-model="current.lifecycle" :options="[{ value: '', label: t('common.ui.all-statuses') }, ...jobLifecycleStates.map((value) => ({ value, label: lifecycleLabel(value) }))]" />
    </FormField>
    <FormField name="priority" icon="statistics" id="job-management-priority" :label="t('common.ui.priority')">
      <FormSelect v-model="current.priority" :options="[{ value: '', label: t('jobs.ui.any') }, ...jobPriorities.map((value) => ({ value, label: humanize(value) }))]" />
    </FormField>
  </UiForm>

  <section v-if="state === JobLifecycle.Draft && canManage" aria-labelledby="job-management-personal-drafts" class="mb-6 space-y-3">
    <UiHeading as="h2" id="job-management-personal-drafts" class="text-section-title font-semibold text-strong">{{ t('jobForm.ui.my-vacancy-drafts') }}</UiHeading>
    <JobDraftsTable new-only :search="search" />
  </section>

  <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
    <div class="flex flex-wrap gap-2">
      <UiButton icon="layout" variant="secondary" :aria-pressed="layout === 'table'" @click="layout = 'table'">{{ t('employer.jobs.table') }}</UiButton>
      <UiButton icon="layout" variant="secondary" :aria-pressed="layout === 'cards'" @click="layout = 'cards'">{{ t('employer.jobs.cards') }}</UiButton>
      <UiButton variant="secondary" :loading="refreshing" :disabled="loading && !refreshing" @click="refresh">
        <UiIcon name="refresh" size="button" />{{ t('components.states.refresh') }}
      </UiButton>
    </div>
    <div class="flex flex-wrap items-end gap-3">
      <FormField icon="sort" id="job-management-sort" :label="t('employer.jobs.sort')">
        <FormSelect :model-value="sort" :options="sortChoices" @update:model-value="pickSort($event)" />
      </FormField>
      <UiButton variant="secondary" :aria-label="orderLabel + '. ' + t('employer.jobs.reverseOrder')" @click="pickSort(sort, direction === SortDirection.Asc ? SortDirection.Desc : SortDirection.Asc)">
        <template #leading><UiIcon name="sort" size="button" /></template>{{ orderLabel }}
      </UiButton>
    </div>
  </div>

  <p v-if="notice" role="status" class="mb-4 text-sm text-success">{{ notice }}</p>

  <UiDataTable v-model:selected-ids="selected" table-key="employer.jobs" :layout="layout" card-grid-class="lg:grid-cols-2"
    :columns="columns" :rows="data ?? []" :caption="t('employer.ui.company-vacancies')"
    :loading="loading && !refreshing" :refreshing="refreshing" :stale="stale" :error="error" :error-state="errorState"
    :selectable="canManage" :can-select="rowSelectable" :selection-limit="25" :selection-label="selectionLabel"
    :sort="{ key: sort, dir: direction }" :page="meta.current_page ?? page" :page-size="perPage" :last-page="meta.last_page ?? 1" :total="meta.total ?? null"
    :empty-title="t('employer.ui.no-vacancies-found')" @retry="refresh" @sort="pickSort($event.key, $event.dir)" @update:page="changePage">
    <template #selection="{ allSelected, togglePage, disabled }">
      <UiButton icon="verification" variant="secondary" :disabled="disabled" @click="togglePage(!allSelected)">{{ t(allSelected ? 'employer.jobs.clearSelection' : 'employer.jobs.selectPage') }}</UiButton>
      <p v-if="hasSelection" role="status" class="text-sm text-secondary">{{ t('employer.jobs.selectionCount', undefined, { count: selectedRows.length }) }}</p>
      <FormField icon="jobs" v-if="hasSelection" id="job-management-bulk" :label="t('employer.jobs.bulkAction')">
        <FormSelect v-model="groupedAction" :options="bulkChoices" :disabled="disabled || !availableBulkActions.length" />
      </FormField>
      <UiButton icon="confirm" v-if="hasSelection" :disabled="disabled || !groupedAction" @click="startBulk">{{ t('common.ui.apply-action') }}</UiButton>
    </template>
    <template #cell-title="{ row }">
      <div class="min-w-40 space-y-1">
        <UiLink purpose="record" :to="scoped(pagePath('employer.jobs.show', { id: row.id }))" class="wrap-anywhere font-semibold text-info underline">{{ row.title }}</UiLink>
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
    <template #cell-actions="{ row, disabled }">
      <UiButton icon="more" variant="secondary" :disabled="disabled" :aria-label="t('employer.jobs.actionsFor', undefined, { title: row.title })" @click="dialog = { job: row }">
        {{ t('common.ui.actions') }}
      </UiButton>
    </template>
    <template #card="{ row, selectable, selected: checked, selectionDisabled, disabled, toggle }">
      <UiCard as="article" data-test="job-management-card">
        <div class="space-y-4">
          <div class="flex flex-wrap items-start justify-between gap-3">
            <UiHeading as="h2" class="min-w-0 flex-1 wrap-anywhere text-card-title">
              <UiLink purpose="record" :to="scoped(pagePath('employer.jobs.show', { id: row.id }))" class="text-info underline">{{ row.title }}</UiLink>
            </UiHeading>
            <UiStatusBadge :status="row.lifecycle" :label="lifecycleLabel(row.lifecycle)"
              :variant="jobLifecyclePresentation[row.lifecycle]?.variant" :icon="jobLifecyclePresentation[row.lifecycle]?.icon" />
          </div>
          <p v-if="row.moderation_status === ModerationStatus.Hidden" class="text-sm text-secondary">{{ t('employer.jobs.moderationHidden') }}</p>
          <p v-if="row.location || salary(row)" class="wrap-anywhere text-sm text-secondary">{{ [row.location, salary(row)].filter(Boolean).join(' · ') }}</p>
          <dl class="grid grid-cols-2 gap-3 text-sm">
            <UiDescriptionItem icon="calendar" :label="t('common.ui.published')" term-class="text-secondary">
                {{ formatDate(row.published_at) }}
            </UiDescriptionItem>
            <UiDescriptionItem icon="calendar" :label="t('jobForm.fields.expiresOn')" term-class="text-secondary">
                {{ formatDate(row.expires_at) }}
            </UiDescriptionItem>
            <UiDescriptionItem icon="candidates" :label="t('common.ui.responsible-recruiter')" term-class="text-secondary" value-class="wrap-anywhere">
                {{ row.recruiter?.name ?? t('employer.ui.unassigned') }}
            </UiDescriptionItem>
            <UiDescriptionItem icon="candidates" :label="t('jobForm.ui.department')" term-class="text-secondary" value-class="wrap-anywhere">
                {{ row.department?.name ?? '—' }}
            </UiDescriptionItem>
            <UiDescriptionItem icon="statistics" :label="t('common.ui.priority')" term-class="text-secondary">
                {{ humanize(row.priority) }}
            </UiDescriptionItem>
          </dl>
          <JobManagementMetrics :job="row" />
          <div class="flex flex-wrap items-center justify-between gap-3">
            <FormCheckbox icon="confirm" v-if="selectable" :model-value="checked" :disabled="selectionDisabled"
              :aria-label="selectionLabel(row)" @update:model-value="toggle($event)" />
            <UiButton icon="more" variant="secondary" :disabled="disabled" :aria-label="t('employer.jobs.actionsFor', undefined, { title: row.title })" @click="dialog = { job: row }">
              {{ t('common.ui.actions') }}
            </UiButton>
          </div>
        </div>
      </UiCard>
    </template>
  </UiDataTable>
  <JobManagementDialog v-if="dialog" v-bind="dialog" @close="dialog = null" @updated="updated" />
</template>
