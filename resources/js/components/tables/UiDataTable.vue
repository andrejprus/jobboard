<script setup>
import UiLoadingState from '@/components/feedback/UiLoadingState.vue';
import UiForm from '@/components/forms/UiForm.vue';
import { fieldIcon } from '@/components/forms/fieldIcons';
import FormSearchActions from '@/components/forms/FormSearchActions.vue';
import '../../../scss/components/_data-table.scss';
import {
    columnFilteringFeature, columnOrderingFeature, columnPinningFeature, columnVisibilityFeature, functionalUpdate, globalFilteringFeature,
    rowPaginationFeature, rowSelectionFeature, rowSortingFeature, tableFeatures, useTable,
} from '@tanstack/vue-table';
import { computed, nextTick, onBeforeUnmount, onMounted, onScopeDispose, ref, useId, watch, watchPostEffect } from 'vue';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import StateBlock from '../feedback/StateBlock.vue';
import UiErrorState from '../feedback/UiErrorState.vue';
import UiSkeleton from '../feedback/UiSkeleton.vue';
import FormCheckbox from '../forms/FormCheckbox.vue';
import FormField from '../forms/FormField.vue';
import FormInput from '../forms/FormInput.vue';
import FormSearchInput from '../forms/FormSearchInput.vue';
import FormSelect from '../forms/FormSelect.vue';
import UiIcon from '../icons/UiIcon.vue';
import UiButton from '../ui/UiButton.vue';
import UiIconButton from '../ui/UiIconButton.vue';
import UiConfirmDialog from '../overlays/UiConfirmDialog.vue';
import UiPopover from '../overlays/UiPopover.vue';
import { useComponentCopy } from '../copy';
import {
    columnWidths, defaultTableDensity, readTablePreferences, tableDensities, tablePreferenceKey, tableViewLimit, tableViewName, tableViewNameLimit,
    writeTablePreferences,
} from './tableViewPreferences';

const props = defineProps({
    columns: { type: Array, required: true },
    rows: { type: Array, default: () => [] },
    rowKey: { type: String, default: 'id' },
    caption: { type: String, required: true },
    tableKey: String,
    cardGridClass: String,
    layout: { type: String, default: 'auto' },
    stickyHeader: { type: Boolean, default: true },
    sort: { type: Object, default: () => ({ key: null, dir: 'asc' }) },
    page: { type: Number, default: 1 },
    pageSize: { type: Number, default: 25 },
    lastPage: { type: Number, default: 1 },
    total: { type: Number, default: null },
    loading: { type: Boolean, default: false },
    disabled: Boolean,
    error: { type: String, default: '' },
    errorState: { type: String, default: 'error' },
    stale: Boolean,
    partial: Boolean,
    refreshing: Boolean,
    emptyTitle: { type: String, default: undefined },
    emptyMessage: { type: String, default: '' },
    errorTitle: { type: String, default: undefined },
    retryLabel: { type: String, default: undefined },
    loadingText: { type: String, default: undefined },
    labels: { type: Object, default: undefined },
    manageColumns: { type: Boolean, default: undefined },
    query: Object,
    searchLimit: { type: Number, default: 255 },
    selectionScope: [String, Number],
    selectable: Boolean,
    canSelect: { type: Function, default: () => true },
    selectionLimit: { type: Number, default: 100 },
    rowLabel: Function,
    selectionLabel: Function,
    bulkActions: { type: Array, default: () => [] },
});
const selectedIds = defineModel('selectedIds', { type: Array, default: () => [] });
const emit = defineEmits(['sort', 'update:page', 'apply-query', 'bulk-action', 'retry']);
const auth = useAuthStore();
const { text: t } = useLanguageStore();
const defaults = useComponentCopy();
const tableLabels = computed(() => props.labels ?? defaults.value.table);
const locked = computed(() => props.loading || props.refreshing || props.disabled);
const denied = computed(() => ['forbidden', 'not-found'].includes(props.errorState));
const retained = computed(() => props.stale && !denied.value);
const mutationsLocked = computed(() => locked.value || retained.value || Boolean(props.error));
const showRows = computed(() => !props.loading && !denied.value && (!props.error || retained.value) && props.rows.length > 0);
const showPagination = computed(() => props.lastPage > 1 || props.total !== null);
const media = typeof window !== 'undefined' ? window.matchMedia?.('(width < 40rem)') : undefined;
const compact = ref(media?.matches ?? false);
const updateCompact = ({ matches }) => { compact.value = matches; };
media?.addEventListener('change', updateCompact);
onScopeDispose(() => media?.removeEventListener('change', updateCompact));
const cards = computed(() => props.layout === 'cards' || (props.layout === 'auto' && compact.value));
const label = (column) => column.labelKey ? t(column.labelKey) : column.label;
const alignClass = (column) => (column.align === 'right' ? 'text-right' : column.align === 'center' ? 'text-center' : 'text-left');
const retry = () => { if (!locked.value) emit('retry'); };

const search = ref('');
const filters = ref({});
watch(() => props.query?.search, (value) => { search.value = value ?? ''; }, { immediate: true });
watch(() => props.query?.filters, (value) => { filters.value = { ...value }; }, { immediate: true });
function setFilter(key, value) {
    filters.value = { ...filters.value, [key]: value };
}
function applyQuery() {
    if (!locked.value) emit('apply-query', {
        search: typeof props.query.search === 'string' ? search.value.trim() : undefined,
        filters: { ...filters.value },
    });
}

const order = ref([]);
const visibility = ref({});
const columnSizes = ref({});
const pinnedColumn = ref('');
const editedColumn = ref('');
const density = ref(defaultTableDensity);
const views = ref([]);
const activeView = ref('');
const viewName = ref('');
const viewNameIssue = computed(() => {
    const name = tableViewName(viewName.value);
    if (!name) return 'components.table.viewNameInvalid';
    if (views.value.some((view) => view.name.toLowerCase() === name.toLowerCase())) return 'components.table.viewNameUsed';
    return views.value.length >= tableViewLimit ? 'components.table.viewLimit' : '';
});
const viewMessage = ref('');
const storageAvailable = ref(true);
const viewSelectId = useId();
const storageKey = computed(() => tablePreferenceKey(auth.user?.id, props.tableKey));
const layoutEnabled = computed(() => Boolean(storageKey.value) && props.manageColumns !== false);
const utilityColumns = ['actions', 'detail', 'details', 'select'];
const primary = computed(() => props.columns.find(({ key }) => !utilityColumns.includes(key)));
const columnDefs = computed(() => props.columns.map((column) => ({
    id: column.key,
    accessorFn: (row) => row[column.key],
    meta: column,
    enableSorting: Boolean(column.sortable),
    sortDescFirst: false,
    enableHiding: column !== primary.value && !utilityColumns.includes(column.key)
        && column.hideable !== false && column.required !== true,
    enablePinning: layoutEnabled.value && !utilityColumns.includes(column.key),
})));
const columnOptions = computed(() => columnDefs.value.filter(({ id, enablePinning }) => enablePinning && visibility.value[id] !== false)
    .map(({ id, meta }) => ({ value: id, label: label(meta) })));
const currentColumn = computed(() => columnOptions.value.some(({ value }) => value === editedColumn.value)
    ? editedColumn.value : columnOptions.value[0]?.value);
const activePin = computed(() => !cards.value && !compact.value && columnOptions.value.some(({ value }) => value === pinnedColumn.value)
    ? pinnedColumn.value : '');
const widthOptions = computed(() => [
    { value: 'auto', label: t('components.table.widthAuto') },
    { value: 'narrow', label: t('components.table.widthNarrow') },
    { value: 'standard', label: t('components.table.widthStandard') },
    { value: 'wide', label: t('components.table.widthWide') },
]);
const densityOptions = computed(() => [
    { value: 'compact', label: t('components.table.compact') },
    { value: 'comfortable', label: t('components.table.comfortable') },
    { value: 'spacious', label: t('components.table.spacious') },
]);

function applyPresentation(presentation) {
    order.value = presentation.order;
    visibility.value = Object.fromEntries(presentation.hidden.map((key) => [key, false]));
    columnSizes.value = { ...presentation.sizes };
    pinnedColumn.value = presentation.pinned ?? '';
    density.value = presentation.density;
}

function readPreferences() {
    const saved = readTablePreferences(storageKey.value, columnDefs.value);
    applyPresentation(saved);
    views.value = saved.views;
    activeView.value = saved.active;
    viewMessage.value = '';
    storageAvailable.value = true;
}

watch(storageKey, () => {
    viewName.value = '';
    editedColumn.value = '';
    readPreferences();
}, { immediate: true });

function otherTabChangedPreferences(event) {
    if (storageKey.value && event.key === storageKey.value) readPreferences();
}

onMounted(() => window.addEventListener('storage', otherTabChangedPreferences));
onBeforeUnmount(() => window.removeEventListener('storage', otherTabChangedPreferences));

function currentPresentation() {
    return {
        order: [...order.value],
        hidden: columnDefs.value.filter(({ id, enableHiding }) => enableHiding && visibility.value[id] === false).map(({ id }) => id),
        density: density.value,
        sizes: { ...columnSizes.value },
        pinned: pinnedColumn.value,
    };
}

function savePreferences() {
    if (storageKey.value) storageAvailable.value = writeTablePreferences(storageKey.value, {
        ...currentPresentation(), views: views.value, active: activeView.value,
    }, columnDefs.value);
}

function layoutChanged() {
    activeView.value = '';
    viewMessage.value = '';
    savePreferences();
}

function selectView(name) {
    if (locked.value) return;
    const view = views.value.find((candidate) => candidate.name === name);
    if (view) applyPresentation(view);
    activeView.value = view?.name ?? '';
    viewMessage.value = '';
    savePreferences();
}

function selectDensity(value) {
    if (locked.value || !tableDensities.includes(value) || density.value === value) return;
    density.value = value;
    layoutChanged();
}

function changeWidth(value) {
    const id = currentColumn.value;
    if (locked.value || !id || (value !== 'auto' && !columnWidths.includes(value))) return;
    const next = { ...columnSizes.value };
    if (value === 'auto') delete next[id];
    else next[id] = value;
    columnSizes.value = next;
    layoutChanged();
}

function pinColumn(checked) {
    if (locked.value || !currentColumn.value) return;
    pinnedColumn.value = checked ? currentColumn.value : '';
    layoutChanged();
}

function saveView() {
    if (locked.value || viewNameIssue.value) return;
    const name = tableViewName(viewName.value);
    views.value = [...views.value, { name, ...currentPresentation() }];
    viewName.value = '';
    activeView.value = name;
    savePreferences();
    if (storageAvailable.value) viewMessage.value = 'components.table.viewSaved';
}

async function removeView() {
    if (locked.value || !activeView.value) return;
    views.value = views.value.filter((view) => view.name !== activeView.value);
    activeView.value = '';
    savePreferences();
    viewMessage.value = storageAvailable.value ? 'components.table.viewRemoved' : '';
    await nextTick();
    document.getElementById(viewSelectId)?.focus();
}

function resetView() {
    if (locked.value) return;
    applyPresentation({ order: [], hidden: [], density: defaultTableDensity });
    layoutChanged();
    viewMessage.value = storageAvailable.value ? 'components.table.viewReset' : '';
}

const sortable = computed(() => props.sort?.key ? [{ id: props.sort.key, desc: props.sort.dir === 'desc' }] : []);
const pagination = computed(() => ({ pageIndex: props.page - 1, pageSize: props.pageSize }));
const rowId = (row) => row[props.rowKey];
const hasRowId = (id) => typeof id === 'string' && id !== '' || typeof id === 'number' && Number.isFinite(id);
const tableRowId = (id) => `row:${id}`;
const rowSelection = computed(() => Object.fromEntries(selectedIds.value.filter(hasRowId).map((id) => [tableRowId(id), true])));
const state = computed(() => ({
    sorting: sortable.value,
    pagination: pagination.value,
    columnOrder: order.value,
    columnPinning: { start: activePin.value ? [activePin.value] : [], end: [] },
    columnVisibility: Object.fromEntries(columnDefs.value
        .filter((column) => column.enableHiding && visibility.value[column.id] === false)
        .map((column) => [column.id, false])),
    rowSelection: rowSelection.value,
    globalFilter: props.query?.search ?? '',
    columnFilters: Object.entries(props.query?.filters ?? {}).map(([id, value]) => ({ id, value })),
}));
const table = useTable({
    features: tableFeatures({
        columnFilteringFeature, columnOrderingFeature, columnPinningFeature, columnVisibilityFeature, globalFilteringFeature,
        rowPaginationFeature, rowSelectionFeature, rowSortingFeature,
    }),
    data: computed(() => props.rows),
    columns: columnDefs,
    state,
    pageCount: computed(() => props.lastPage),
    rowCount: computed(() => props.total ?? props.rows.length),
    manualFiltering: true,
    manualSorting: true,
    manualPagination: true,
    enableSortingRemoval: false,
    enableMultiSort: false,
    enableRowSelection: (row) => props.selectable && hasRowId(rowId(row.original)) && props.canSelect(row.original),
    getRowId: (row, index) => hasRowId(rowId(row)) ? tableRowId(rowId(row)) : `index:${index}`,
    onSortingChange: (update) => {
        if (locked.value) return;
        const [next] = functionalUpdate(update, sortable.value);
        if (next) emit('sort', { key: next.id, dir: next.desc ? 'desc' : 'asc' });
    },
    onPaginationChange: (update) => {
        const next = functionalUpdate(update, pagination.value).pageIndex + 1;
        if (!locked.value && next >= 1 && next <= props.lastPage && next !== props.page) emit('update:page', next);
    },
    onColumnOrderChange: (update) => {
        order.value = functionalUpdate(update, order.value);
        layoutChanged();
    },
    onColumnVisibilityChange: (update) => {
        visibility.value = functionalUpdate(update, state.value.columnVisibility);
        if (visibility.value[pinnedColumn.value] === false) pinnedColumn.value = '';
        layoutChanged();
    },
    onRowSelectionChange: (update) => {
        if (mutationsLocked.value) return;
        const next = functionalUpdate(update, rowSelection.value);
        selectedIds.value = eligibleRows.value.filter((row) => next[row.id]).slice(0, props.selectionLimit)
            .map((row) => rowId(row.original));
    },
});

const modelRows = computed(() => table.getRowModel().rows);
const visibleColumns = computed(() => activePin.value
    ? [...table.getStartVisibleLeafColumns(), ...table.getCenterVisibleLeafColumns()]
    : table.getVisibleLeafColumns());
const orderedColumns = computed(() => table.getAllLeafColumns());
const showColumnOptions = computed(() => props.manageColumns ?? (Boolean(props.tableKey) && props.columns.length > 1
    || props.columns.length > 4 && columnDefs.value.some((column) => column.enableHiding)));
const sortChoices = computed(() => columnDefs.value.filter((column) => column.enableSorting).flatMap((column) =>
    [false, true].map((desc) => ({
        value: `${column.id}:${desc ? 'desc' : 'asc'}`,
        label: `${label(column.meta)} · ${desc ? tableLabels.value.sortedDescending : tableLabels.value.sortedAscending}`,
        sorting: { id: column.id, desc },
    }))));
const currentSortChoice = computed(() => sortChoices.value.find(({ sorting }) => sorting.id === props.sort?.key
    && sorting.desc === (props.sort.dir === 'desc'))?.value ?? '');
function pickSortChoice(value) {
    const choice = sortChoices.value.find((option) => option.value === value);
    if (choice) table.setSorting([choice.sorting]);
}
async function moveColumn(index, direction, { currentTarget }) {
    const next = orderedColumns.value.map(({ id }) => id);
    const target = index + direction;
    if (locked.value || target < 0 || target >= next.length) return;
    [next[index], next[target]] = [next[target], next[index]];
    table.setColumnOrder(next);
    await nextTick();
    currentTarget.focus({ preventScroll: true });
}
function sortedDirection(column) {
    const direction = column.getIsSorted();
    return direction ? (direction === 'desc' ? 'descending' : 'ascending') : undefined;
}

const eligibleRows = computed(() => modelRows.value.filter((row) => row.getCanSelect()));
const selectedRows = computed(() => eligibleRows.value.filter((row) => row.getIsSelected()));
const pageSelected = computed(() => eligibleRows.value.length > 0
    && selectedRows.value.length >= Math.min(props.selectionLimit, eligibleRows.value.length));
const selectedCount = computed(() => selectedRows.value.length);
const selectedPageIds = computed(() => selectedRows.value.map((row) => rowId(row.original)));
const selectionText = (count) => t('components.table.selected', undefined, { count: defaults.value.table.number(count) });
const rowName = (row) => props.rowLabel?.(row) ?? row[primary.value?.key] ?? rowId(row);
const selectRowLabel = (row) => props.selectionLabel?.(row)
    ?? t('components.table.selectRow', undefined, { row: rowName(row) });
const selectionDisabled = (row) => mutationsLocked.value || (selectedCount.value >= props.selectionLimit && !row.getIsSelected());
const togglePage = (checked) => table.setRowSelection(checked
    ? Object.fromEntries(eligibleRows.value.slice(0, props.selectionLimit).map(({ id }) => [id, true])) : {});
const confirmation = ref(null);

watch([storageKey, () => props.page, () => props.pageSize, () => props.selectionScope,
    () => props.sort?.key, () => props.sort?.dir, () => props.query], () => {
    if (selectedIds.value.length) selectedIds.value = [];
    confirmation.value = null;
});
watch([mutationsLocked, selectedPageIds], ([disabled, ids]) => {
    if (confirmation.value && (disabled || confirmation.value.ids.length !== ids.length
        || confirmation.value.ids.some((id) => !ids.includes(id)))) confirmation.value = null;
});
watch(() => [props.selectable, denied.value], ([enabled, inaccessible]) => {
    if ((!enabled || inaccessible) && selectedIds.value.length) selectedIds.value = [];
});

function startBulk(action) {
    if (!mutationsLocked.value && selectedCount.value && !action.disabled) {
        confirmation.value = { action, ids: [...selectedPageIds.value] };
    }
}
function confirmBulk() {
    if (mutationsLocked.value || !confirmation.value) return;
    const { action, ids } = confirmation.value;
    if (!props.bulkActions.some((item) => item.key === action.key && !item.disabled)
        || ids.length !== selectedCount.value || ids.some((id) => !selectedPageIds.value.includes(id))) return;
    emit('bulk-action', { key: action.key, ids });
}

const scrollRegion = ref(null);
const tableElement = ref(null);
const overflow = ref(false);
function scrollHorizontally(event) {
    const region = event.currentTarget;
    if (event.target !== region || event.altKey || event.ctrlKey || event.metaKey
        || region.scrollWidth <= region.clientWidth) return;
    const direction = { ArrowLeft: -1, ArrowRight: 1 }[event.key];
    if (!direction) return;
    event.preventDefault();
    region.scrollLeft += direction * Math.floor(region.clientWidth / 3);
}
watchPostEffect((cleanup) => {
    const region = scrollRegion.value;
    const element = tableElement.value;
    if (!region || !element) return;
    const measure = () => {
        overflow.value = region.scrollWidth > region.clientWidth || region.scrollHeight > region.clientHeight;
    };
    measure();
    if (typeof ResizeObserver === 'function') {
        const observer = new ResizeObserver(measure);
        observer.observe(region);
        observer.observe(element);
        cleanup(() => observer.disconnect());
    }
});
</script>

<template>
  <div class="ui-table rounded-lg bg-surface ring-1 ring-subtle" :data-density="density" :aria-busy="loading || refreshing || undefined"
    data-test="data-table">
    <UiLoadingState v-if="refreshing && !loading" layout="inline" class="p-3" :label="loadingText ?? defaults.loading" />
    <span v-else-if="loading && !$slots.loading" class="sr-only" role="status">{{ loadingText ?? defaults.loading }}</span>
    <StateBlock v-if="!loading && (retained || (partial && !error))" class="m-2" :state="retained ? 'stale' : 'partial'"
      :message="error" :action-label="locked ? undefined : retryLabel ?? defaults.retry" @action="retry" />
    <UiForm v-if="query" class="flex flex-wrap items-start gap-3 border-b border-subtle p-4" :aria-label="t('components.table.filterRecords')" @submit="applyQuery">
      <FormField icon="search" v-if="typeof query.search === 'string'" :label="t('common.fields.search')" class="w-full min-w-0 sm:flex-1">
        <FormSearchActions>
          <FormSearchInput v-model="search" :maxlength="searchLimit" :pending="refreshing" @clear="applyQuery" />
          <template #actions><UiButton type="submit" icon="filters" :disabled="locked">{{ t('common.ui.apply-filters') }}</UiButton></template>
        </FormSearchActions>
      </FormField>
      <slot name="primary-filter" :filters="filters" :set-filter="setFilter" :disabled="locked" />
      <slot name="filters" :filters="filters" :set-filter="setFilter" :disabled="locked" />
      <UiButton icon="filters" v-if="typeof query.search !== 'string' && !$slots['primary-filter']" type="submit" :disabled="locked">{{ t('common.ui.apply-filters') }}</UiButton>
    </UiForm>
    <div v-if="showRows && selectable && eligibleRows.length" class="flex flex-wrap items-center gap-3 border-b border-subtle p-3" data-test="table-selection">
      <slot name="selection" :all-selected="pageSelected" :count="selectedCount" :toggle-page="togglePage" :disabled="mutationsLocked">
        <FormCheckbox icon="confirm" data-test="select-page" :model-value="pageSelected" :indeterminate="selectedCount > 0 && !pageSelected"
          :disabled="mutationsLocked" :label="t('components.table.selectPage')" @update:model-value="togglePage" />
        <span role="status" class="text-sm text-secondary">{{ selectionText(selectedCount) }}</span>
      </slot>
      <slot name="bulk" :ids="selectedPageIds" :count="selectedCount" :disabled="mutationsLocked" />
      <template v-if="selectedCount">
        <UiButton icon="settings" v-for="action in bulkActions" :key="action.key" :data-test="`bulk-${action.key}`" :variant="action.variant ?? 'secondary'"
          :disabled="mutationsLocked || action.disabled" @click="startBulk(action)">{{ action.label }}</UiButton>
      </template>
    </div>
    <UiConfirmDialog v-if="confirmation" open :title="confirmation.action.label" :description="selectionText(confirmation.ids.length)"
      :confirm-label="confirmation.action.confirmLabel ?? confirmation.action.label" :variant="confirmation.action.variant ?? 'primary'"
      :disabled="mutationsLocked" @update:open="confirmation = null" @confirm="confirmBulk">
      <slot name="bulk-confirmation" :action="confirmation.action.key" :count="confirmation.ids.length" />
    </UiConfirmDialog>
    <div v-if="cards && !$slots.card && sortChoices.length" class="border-b border-subtle px-3 py-2">
      <FormField icon="sort" :label="t('jobs.search.sort')">
        <FormSelect :model-value="currentSortChoice" :options="sortChoices" :placeholder="currentSortChoice ? undefined : t('components.table.defaultSort')"
          :disabled="locked" @update:model-value="pickSortChoice" />
      </FormField>
    </div>
    <div v-if="(showColumnOptions || layoutEnabled) && (!cards || !$slots.card)"
      class="ui-table-presentation flex flex-wrap justify-end gap-2 border-b border-subtle px-2 py-1">
      <UiPopover v-if="showColumnOptions" placement="bottom-end">
        <template #trigger="{ attrs }">
          <UiButton v-bind="attrs" variant="ghost" size="sm">
            <UiIcon name="filters" size="inline" />{{ t('components.table.columns') }}
          </UiButton>
        </template>
        <fieldset class="ui-table-options grid gap-2">
          <legend class="sr-only">{{ t('components.table.columns') }}</legend>
          <div v-for="(column, index) in orderedColumns" :key="column.id" class="flex items-center justify-between gap-2">
            <FormCheckbox icon="confirm" :model-value="column.getIsVisible()" :label="label(column.columnDef.meta)"
              :disabled="locked || !column.getCanHide()" @update:model-value="column.toggleVisibility($event)" />
            <div class="flex gap-1">
              <UiIconButton variant="ghost" size="sm" :label="t('components.table.moveUp', undefined, { column: label(column.columnDef.meta) })"
                :aria-disabled="locked || index === 0" @click="moveColumn(index, -1, $event)"><UiIcon name="collapse" /></UiIconButton>
              <UiIconButton variant="ghost" size="sm" :label="t('components.table.moveDown', undefined, { column: label(column.columnDef.meta) })"
                :aria-disabled="locked || index === orderedColumns.length - 1" @click="moveColumn(index, 1, $event)"><UiIcon name="expand" /></UiIconButton>
            </div>
          </div>
          <div v-if="!cards && !compact && columnOptions.length" class="grid gap-2 border-t border-subtle pt-2">
            <FormField icon="layout" :label="t('components.table.columnLayout')" :disabled="locked">
              <FormSelect :model-value="currentColumn" :options="columnOptions" :clearable="false" @update:model-value="editedColumn = $event" />
            </FormField>
            <FormField icon="layout" :label="t('components.table.columnWidth')" :disabled="locked">
              <FormSelect :model-value="columnSizes[currentColumn] ?? 'auto'" :options="widthOptions" :clearable="false" @update:model-value="changeWidth" />
            </FormField>
            <FormCheckbox icon="confirm" :model-value="activePin === currentColumn" :label="t('components.table.pinColumn')" :disabled="locked"
              @update:model-value="pinColumn" />
          </div>
        </fieldset>
      </UiPopover>
      <UiPopover v-if="layoutEnabled" placement="bottom-end">
        <template #trigger="{ attrs }">
          <UiButton v-bind="attrs" variant="ghost" size="sm">
            <UiIcon name="view" size="inline" />{{ t('components.table.views') }}
          </UiButton>
        </template>
        <div class="ui-table-views grid gap-3">
          <FormField icon="layout" :label="t('components.table.savedView')" :id="viewSelectId" :disabled="locked">
            <FormSelect :model-value="activeView" :options="views.map(({ name }) => ({ label: name, value: name }))"
              :placeholder="t('components.table.customView')" :clearable="false" @update:model-value="selectView" />
          </FormField>
          <FormField icon="layout" :label="t('components.table.density')" :disabled="locked">
            <FormSelect :model-value="density" :options="densityOptions" :clearable="false" @update:model-value="selectDensity" />
          </FormField>
          <UiForm :validation-issues="{ name: viewNameIssue && t(viewNameIssue) }" class="grid gap-2" @submit="saveView">
            <FormField icon="edit" :label="t('components.table.viewName')" name="name" :disabled="locked" required>
              <FormInput v-model="viewName" :maxlength="tableViewNameLimit" :clearable="false" autocomplete="off" />
            </FormField>
            <div class="flex flex-wrap gap-2">
              <UiButton icon="save" type="submit" size="sm" :disabled="locked || !viewName.trim()">{{ t('components.table.saveView') }}</UiButton>
              <UiButton icon="delete" type="button" size="sm" variant="secondary" :disabled="locked || !activeView" @click="removeView">
                {{ t('components.table.removeView') }}
              </UiButton>
              <UiButton icon="restore" type="button" size="sm" variant="ghost" :disabled="locked" @click="resetView">
                {{ t('components.table.resetView') }}
              </UiButton>
            </div>
          </UiForm>
          <p class="text-meta text-secondary" :class="{ 'sr-only': !viewMessage && storageAvailable }" role="status">
            {{ !storageAvailable ? t('components.table.viewStorageUnavailable') : viewMessage ? t(viewMessage) : '' }}
          </p>
        </div>
      </UiPopover>
    </div>
    <div v-if="cards" class="p-3">
      <ul v-if="showRows" role="list" :aria-label="caption" class="grid gap-3" :class="cardGridClass">
        <li v-for="row in modelRows" :key="row.id" class="min-w-0">
          <slot name="card" :row="row.original" :disabled="mutationsLocked" :selectable="row.getCanSelect()"
            :selected="row.getIsSelected()" :selection-disabled="selectionDisabled(row)" :toggle="row.toggleSelected">
            <details class="ui-table-card rounded-lg border border-subtle">
              <summary class="ui-table-sort cursor-pointer wrap-anywhere">{{ rowName(row.original) }}</summary>
              <FormCheckbox icon="confirm" v-if="row.getCanSelect()" class="mt-2" :model-value="row.getIsSelected()" :disabled="selectionDisabled(row)"
                :label="selectRowLabel(row.original)" @update:model-value="row.toggleSelected($event)" />
              <dl class="mt-3 grid gap-3 wrap-anywhere">
                <div v-for="cell in row.getVisibleCells()" :key="cell.id">
                  <dt class="text-sm text-secondary"><UiIcon :name="fieldIcon(cell.column.id)" class="me-1" decorative /> {{ label(cell.column.columnDef.meta) }}</dt>
                  <dd><slot :name="`cell-${cell.column.id}`" :row="row.original" :value="cell.getValue()" :disabled="mutationsLocked">{{ cell.getValue() }}</slot></dd>
                </div>
              </dl>
            </details>
          </slot>
        </li>
      </ul>
      <div v-else-if="loading && !$slots.loading" class="grid gap-3" aria-hidden="true">
        <div v-for="item in 4" :key="item" class="grid gap-2 rounded-lg border border-subtle p-3" data-test="table-skeleton">
          <UiSkeleton width="70%" /><UiSkeleton width="40%" />
        </div>
      </div>
      <slot v-else-if="loading" name="loading" />
      <slot v-else-if="error && !retained" name="error" :message="error" :retry="retry" :disabled="disabled" :state="errorState">
        <UiErrorState :state="errorState" :title="errorTitle" :message="error" :action-label="disabled || denied ? '' : retryLabel ?? defaults.retry" @retry="retry" />
      </slot>
      <slot v-else name="empty"><StateBlock state="empty" :title="emptyTitle ?? defaults.emptyTitle" :message="emptyMessage" /></slot>
    </div>
    <div v-else ref="scrollRegion" class="ui-table-scroll focus-visible:outline focus-visible:-outline-offset-2 focus-visible:outline-focus"
      :role="overflow ? 'region' : undefined" :aria-label="overflow ? caption : undefined" :tabindex="overflow ? 0 : undefined"
      @keydown="scrollHorizontally">
      <table ref="tableElement" class="min-w-full divide-y divide-subtle text-sm" :data-pinned-column="activePin || undefined"
        :data-sticky-selection="selectable && activePin ? true : undefined">
        <caption class="sr-only">{{ caption }}</caption>
        <thead class="bg-canvas" :class="{ 'ui-table-sticky': stickyHeader }">
          <tr>
            <th v-if="selectable" scope="col" class="ui-table-heading ui-table-selection-cell"><span class="sr-only">{{ t('components.table.selection') }}</span></th>
            <th v-for="column in visibleColumns" :key="column.id" scope="col" :aria-sort="sortedDirection(column)"
              :data-column-width="layoutEnabled ? columnSizes[column.id] : undefined" :data-pinned="activePin === column.id || undefined"
              class="ui-table-heading font-semibold text-secondary" :class="alignClass(column.columnDef.meta)">
              <UiButton unstyled v-if="column.getCanSort()" type="button" class="ui-table-sort font-semibold" :disabled="locked" data-test="sort-button" @click="column.toggleSorting()">
                {{ label(column.columnDef.meta) }}
                <UiIcon :name="column.getIsSorted() ? 'expand' : 'sort'" size="button"
                  :class="column.getIsSorted() ? ['text-strong', { 'rotate-180': column.getIsSorted() === 'asc' }] : 'text-muted'" />
                <span v-if="column.getIsSorted()" class="sr-only">({{ column.getIsSorted() === 'desc' ? tableLabels.sortedDescending : tableLabels.sortedAscending }})</span>
              </UiButton>
              <template v-else>{{ label(column.columnDef.meta) }}</template>
              <UiIcon v-if="activePin === column.id" name="lucide:pin" size="inline" class="ms-1 inline-block text-secondary" />
            </th>
          </tr>
        </thead>
        <tbody v-if="showRows" class="divide-y divide-subtle">
          <tr v-for="row in modelRows" :key="row.id" class="hover:bg-canvas" data-test="data-row">
            <td v-if="selectable" class="ui-table-cell ui-table-selection-cell">
              <FormCheckbox icon="confirm" v-if="row.getCanSelect()" :model-value="row.getIsSelected()" :disabled="selectionDisabled(row)"
                :aria-label="selectRowLabel(row.original)" @update:model-value="row.toggleSelected($event)" />
            </td>
            <td v-for="cell in row.getVisibleCells()" :key="cell.id" class="ui-table-cell text-strong"
              :data-column-width="layoutEnabled ? columnSizes[cell.column.id] : undefined"
              :data-pinned="activePin === cell.column.id || undefined" :class="alignClass(cell.column.columnDef.meta)">
              <slot :name="`cell-${cell.column.id}`" :row="row.original" :value="cell.getValue()" :disabled="mutationsLocked">{{ cell.getValue() }}</slot>
            </td>
          </tr>
        </tbody>
        <tbody v-else-if="loading && !$slots.loading" class="divide-y divide-subtle" aria-hidden="true">
          <tr v-for="row in 4" :key="row" data-test="table-skeleton">
            <td v-if="selectable" class="ui-table-cell"><UiSkeleton width="70%" /></td>
            <td v-for="column in visibleColumns" :key="column.id" class="ui-table-cell">
              <UiSkeleton width="70%" />
            </td>
          </tr>
        </tbody>
        <tbody v-else>
          <tr>
            <td :colspan="Math.max(1, visibleColumns.length + Number(selectable))" class="p-4">
              <slot v-if="loading" name="loading" />
              <slot v-else-if="error && !retained" name="error" :message="error" :retry="retry" :disabled="disabled" :state="errorState">
                <UiErrorState :state="errorState" :title="errorTitle" :message="error"
                  :action-label="disabled || ['forbidden', 'not-found'].includes(errorState) ? '' : retryLabel ?? defaults.retry" @retry="retry" />
              </slot>
              <slot v-else name="empty"><StateBlock state="empty" :title="emptyTitle ?? defaults.emptyTitle" :message="emptyMessage" /></slot>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <nav v-if="showPagination" :aria-label="tableLabels.pagination" class="ui-pagination border-t border-subtle px-4 py-2 text-sm" data-test="pagination">
      <p class="text-secondary" role="status">
        <span data-test="page-status">{{ tableLabels.page(page, lastPage) }}</span>
        <span v-if="total !== null" class="ml-2 text-muted" data-test="page-total">{{ tableLabels.total(total) }}</span>
      </p>
      <div class="flex flex-wrap items-center justify-center gap-2">
        <UiButton icon="back" variant="secondary" :size="cards ? 'md' : 'sm'" :disabled="!table.getCanPreviousPage() || locked" data-test="page-prev" @click="table.previousPage()">{{ tableLabels.previous }}</UiButton>
        <UiButton icon="forward" variant="secondary" :size="cards ? 'md' : 'sm'" :disabled="!table.getCanNextPage() || locked" data-test="page-next" @click="table.nextPage()">{{ tableLabels.next }}</UiButton>
      </div>
    </nav>
  </div>
</template>
