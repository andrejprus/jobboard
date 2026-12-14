<script setup>
import UiLoadingState from '@/components/feedback/UiLoadingState.vue';
import UiTableContent from './UiTableContent.vue';
import UiTableFilters from './UiTableFilters.vue';
import UiTableSettings from './UiTableSettings.vue';
import { useTablePresentation } from './useTablePresentation';
import '../../../scss/components/_data-table.scss';
import {
    columnFilteringFeature, columnOrderingFeature, columnPinningFeature, columnVisibilityFeature, functionalUpdate, globalFilteringFeature,
    rowPaginationFeature, rowSelectionFeature, rowSortingFeature, tableFeatures, useTable,
} from '@tanstack/vue-table';
import { computed, onScopeDispose, ref, useId, useSlots, watch } from 'vue';
import { useLanguageStore } from '@/stores/language';
import StateBlock from '../feedback/StateBlock.vue';
import UiErrorState from '../feedback/UiErrorState.vue';
import FormCheckbox from '../forms/FormCheckbox.vue';
import FormCheckboxGroup from '../forms/FormCheckboxGroup.vue';
import FormField from '../forms/FormField.vue';
import FormSelect from '../forms/FormSelect.vue';
import UiIcon from '../icons/UiIcon.vue';
import UiButton from '../ui/UiButton.vue';
import UiConfirmDialog from '../overlays/UiConfirmDialog.vue';
import { useComponentCopy } from '../copy';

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
    selectionLimit: Number,
    rowLabel: Function,
    selectionLabel: Function,
    selectPageLabel: String,
    bulkActions: { type: Array, default: () => [] },
});
const slots = useSlots();
const contentId = useId();
const selectedIds = defineModel('selectedIds', { type: Array, default: () => [] });
const emit = defineEmits(['sort', 'update:page', 'apply-query', 'bulk-action', 'retry']);
const { text: t } = useLanguageStore();
const defaults = useComponentCopy();
const tableLabels = computed(() => props.labels ?? defaults.value.table);
const denied = computed(() => ['forbidden', 'not-found'].includes(props.errorState));
const locked = computed(() => denied.value || props.loading || props.refreshing || props.disabled);
const retained = computed(() => props.stale && !denied.value);
const mutationsLocked = computed(() => locked.value || retained.value || Boolean(props.error));
const showRows = computed(() => !props.loading && !denied.value && (!props.error || retained.value) && props.rows.length > 0);
const showPagination = computed(() => !denied.value && (props.lastPage > 1 || props.total !== null));
const media = typeof window !== 'undefined' ? window.matchMedia?.('(width < 40rem)') : undefined;
const compact = ref(media?.matches ?? false);
const updateCompact = ({ matches }) => { compact.value = matches; };
media?.addEventListener('change', updateCompact);
onScopeDispose(() => media?.removeEventListener('change', updateCompact));
const cards = computed(() => props.layout === 'cards' || (props.layout === 'auto' && compact.value));
const label = (column) => column.labelKey ? t(column.labelKey) : column.label;
const alignClass = (column) => (column.align === 'right' ? 'text-right' : column.align === 'center' ? 'text-center' : 'text-left');
const retry = () => { if (!locked.value) emit('retry'); };

const canPin = computed(() => !cards.value && !compact.value);
const presentation = useTablePresentation(props, { locked, canPin, label });
const { contextKey, columnDefs, columnState, primary, density, layoutEnabled, showColumnOptions, activePin, columnSizes } = presentation;

const sortable = computed(() => props.sort?.key ? [{ id: props.sort.key, desc: props.sort.dir === 'desc' }] : []);
const pagination = computed(() => ({ pageIndex: props.page - 1, pageSize: props.pageSize }));
const rowId = (row) => row[props.rowKey];
const hasRowId = (id) => typeof id === 'string' && id !== '' || typeof id === 'number' && Number.isFinite(id);
const tableRowId = (id) => `row:${typeof id}:${id}`;
const rowSelection = computed(() => Object.fromEntries(selectedIds.value.filter(hasRowId).map((id) => [tableRowId(id), true])));
const state = computed(() => ({
    sorting: sortable.value,
    pagination: pagination.value,
    ...columnState.value,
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
    onColumnOrderChange: presentation.onColumnOrderChange,
    onColumnVisibilityChange: presentation.onColumnVisibilityChange,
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
const columnAttributes = computed(() => Object.fromEntries(visibleColumns.value.map((column) => [column.id, {
    class: alignClass(column.columnDef.meta),
    'data-column': column.id,
    'data-column-width': layoutEnabled.value ? columnSizes.value[column.id] : undefined,
    'data-pinned': activePin.value === column.id || undefined,
}])));
const hasTools = () => (showColumnOptions.value || layoutEnabled.value) && (!cards.value || !slots.card);
const hasSelection = computed(() => showRows.value && props.selectable && eligibleRows.value.length > 0);
const sortChoices = computed(() => columnDefs.value.filter((column) => column.enableSorting).flatMap((column) =>
    [false, true].map((desc) => ({
        value: `${column.id}:${desc ? 'desc' : 'asc'}`,
        label: `${label(column.meta)} · ${desc ? tableLabels.value.sortedDescending : tableLabels.value.sortedAscending}`,
        sorting: { id: column.id, desc },
    }))));
const hasSortMenu = () => cards.value && !slots.card && sortChoices.value.length > 0;
const currentSortChoice = computed(() => sortChoices.value.find(({ sorting }) => sorting.id === props.sort?.key
    && sorting.desc === (props.sort.dir === 'desc'))?.value ?? '');
function pickSortChoice(value) {
    const choice = sortChoices.value.find((option) => option.value === value);
    if (choice) table.setSorting([choice.sorting]);
}
function sortedDirection(column) {
    const direction = column.getIsSorted();
    return direction ? (direction === 'desc' ? 'descending' : 'ascending') : undefined;
}

const eligibleRows = computed(() => modelRows.value.filter((row) => row.getCanSelect()));
const selectedRows = computed(() => eligibleRows.value.filter((row) => row.getIsSelected()));
const selectedCount = computed(() => selectedRows.value.length);
const selectedPageIds = computed(() => selectedRows.value.map((row) => rowId(row.original)));
const limitReached = computed(() => props.selectionLimit != null && selectedCount.value >= props.selectionLimit);
const eligibleIds = computed(() => eligibleRows.value.map((row) => rowId(row.original)));
const pageSelected = computed(() => eligibleRows.value.length > 0 && (limitReached.value || selectedCount.value === eligibleRows.value.length));
const selectionText = (count) => t('components.table.selected', undefined, { count: defaults.value.table.number(count) });
const rowName = (row) => props.rowLabel?.(row) ?? row[primary.value?.key] ?? rowId(row);
const selectRowLabel = (row) => props.selectionLabel?.(row)
    ?? t('components.table.selectRow', undefined, { row: rowName(row) });
const selectionDisabled = (row) => mutationsLocked.value || (limitReached.value && !row.getIsSelected());
function toggleRow(row, checked) {
    if (row.getCanSelect() && !selectionDisabled(row)) row.toggleSelected(checked);
}
function selectPageIds(ids) {
    if (mutationsLocked.value || !props.selectable) return;
    table.setRowSelection(Object.fromEntries(ids.map((id) => [tableRowId(id), true])));
}
function togglePage(checked) {
    selectPageIds(checked ? eligibleIds.value : []);
}
const confirmation = ref(null);

watch([contextKey, () => props.page, () => props.pageSize, () => props.selectionScope,
    () => props.sort?.key, () => props.sort?.dir, () => props.query], () => {
    if (selectedIds.value.length) selectedIds.value = [];
    confirmation.value = null;
});
const confirmationValid = computed(() => {
    if (!confirmation.value || mutationsLocked.value || !props.selectable) return false;
    const { action, ids } = confirmation.value;
    return props.bulkActions.some((item) => item.key === action.key && !item.disabled)
        && ids.length === selectedCount.value && ids.every((id) => selectedPageIds.value.includes(id));
});
watch([confirmation, confirmationValid], ([pending, valid]) => {
    if (pending && !valid) confirmation.value = null;
});
watch([() => props.selectable, denied], ([enabled, inaccessible]) => {
    if ((!enabled || inaccessible) && selectedIds.value.length) selectedIds.value = [];
});

function startBulk(action) {
    if (!mutationsLocked.value && selectedCount.value && !action.disabled) {
        confirmation.value = { action, ids: [...selectedPageIds.value] };
    }
}
function confirmBulk() {
    if (!confirmationValid.value) return;
    const { action, ids } = confirmation.value;
    confirmation.value = null;
    emit('bulk-action', { key: action.key, ids });
}
</script>

<template>
  <div class="ui-table" :data-density="density" :aria-busy="loading || refreshing || undefined"
    data-test="data-table">
    <UiLoadingState v-if="refreshing && !loading" layout="inline" class="p-3" :label="loadingText ?? defaults.loading" />
    <span v-else-if="loading && !$slots.loading" class="sr-only" role="status">{{ loadingText ?? defaults.loading }}</span>
    <StateBlock v-if="!loading && !denied && (retained || (partial && !error))" class="m-2" :state="retained ? 'stale' : 'partial'"
      :message="error" :action-label="locked ? undefined : retryLabel ?? defaults.retry" @action="retry" />
    <UiTableFilters v-if="query" :key="contextKey" :query="query" :search-limit="searchLimit" :refreshing="refreshing"
      :locked="locked" @apply="emit('apply-query', $event)">
      <template v-if="$slots['primary-filter']" #primary-filter="params"><slot name="primary-filter" v-bind="params" /></template>
      <template #filters="params"><slot name="filters" v-bind="params" /></template>
    </UiTableFilters>
    <div v-if="hasSelection || hasTools() || hasSortMenu()" class="ui-table-toolbar" :data-selecting="selectedCount > 0 || undefined">
      <div v-if="hasSelection" class="ui-table-selection" data-test="table-selection">
        <slot name="selection" :all-selected="pageSelected" :count="selectedCount" :toggle-page="togglePage" :disabled="mutationsLocked">
          <FormCheckboxGroup icon="lucide:list-checks" data-test="select-page" :aria-controls="contentId" :model-value="selectedPageIds"
            :values="limitReached ? selectedPageIds : eligibleIds" :label="caption" :all-label="selectPageLabel ?? t('components.table.selectPage')"
            :disabled="mutationsLocked" @update:model-value="selectPageIds" />
          <span role="status" class="ui-table-selected-count" :class="{ 'sr-only': !selectedCount }">
            <slot name="selection-count" :count="selectedCount">{{ selectionText(selectedCount) }}</slot>
          </span>
        </slot>
        <slot name="bulk" :ids="selectedPageIds" :count="selectedCount" :disabled="mutationsLocked" />
        <template v-if="selectedCount">
          <UiButton icon="settings" v-for="action in bulkActions" :key="action.key" :data-test="`bulk-${action.key}`" :variant="action.variant ?? 'secondary'"
            :disabled="mutationsLocked || action.disabled" @click="startBulk(action)">{{ action.label }}</UiButton>
        </template>
      </div>
      <div v-if="hasSortMenu()" class="ui-table-sort-menu">
        <FormField icon="sort" :label="t('jobs.search.sort')">
          <FormSelect :model-value="currentSortChoice" :options="sortChoices" :placeholder="currentSortChoice ? undefined : t('components.table.defaultSort')"
            :disabled="locked" @update:model-value="pickSortChoice" />
        </FormField>
      </div>
      <UiTableSettings v-if="hasTools()" :key="'settings-' + contextKey"
        :presentation="presentation" :table="table" :locked="locked" :can-pin="canPin" :label="label" />
    </div>
    <UiConfirmDialog v-if="confirmation" open :title="confirmation.action.label" :description="selectionText(confirmation.ids.length)"
      :confirm-label="confirmation.action.confirmLabel ?? confirmation.action.label" :variant="confirmation.action.variant ?? 'primary'"
      :disabled="mutationsLocked" @update:open="confirmation = null" @confirm="confirmBulk">
      <slot name="bulk-confirmation" :action="confirmation.action.key" :count="confirmation.ids.length" />
    </UiConfirmDialog>
    <UiTableContent :id="contentId" :rows="showRows ? modelRows : []" :columns="visibleColumns" :column-attributes="columnAttributes"
      :caption="caption" :pinned="activePin" :sticky-header="stickyHeader" :cards="cards" :card-grid-class="cardGridClass"
      :skeleton="loading && !$slots.loading" :selectable="selectable" :label="label" :row-name="rowName">
      <template #heading>
        <tr>
          <th v-if="selectable" scope="col" class="ui-table-heading ui-table-selection-cell"><span class="sr-only">{{ t('components.table.selection') }}</span></th>
          <th v-for="column in visibleColumns" :key="column.id" scope="col" :aria-sort="sortedDirection(column)"
            class="ui-table-heading font-semibold text-secondary" v-bind="columnAttributes[column.id]">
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
      </template>
      <template v-if="$slots.card" #card="{ row }">
        <slot name="card" :row="row.original" :disabled="mutationsLocked" :selectable="row.getCanSelect()"
          :selected="row.getIsSelected()" :selection-disabled="selectionDisabled(row)" :toggle="checked => toggleRow(row, checked)" />
      </template>
      <template #select="{ row }">
        <FormCheckbox icon="confirm" v-if="row.getCanSelect()" :class="{ 'mt-2': cards }" :model-value="row.getIsSelected()"
          :disabled="selectionDisabled(row)" :aria-label="cards ? undefined : selectRowLabel(row.original)"
          :label="cards ? selectRowLabel(row.original) : undefined" @update:model-value="toggleRow(row, $event)" />
      </template>
      <template #cell="{ row, column, value }">
        <slot :name="'cell-' + column" :row="row" :value="value" :disabled="mutationsLocked">{{ value }}</slot>
      </template>
      <template #status>
        <slot v-if="loading" name="loading" />
        <slot v-else-if="denied || (error && !retained)" name="error" :message="error" :retry="retry" :disabled="locked" :state="errorState">
          <UiErrorState :state="errorState" :title="errorTitle" :message="error"
            :action-label="locked ? '' : retryLabel ?? defaults.retry" @retry="retry" />
        </slot>
        <slot v-else name="empty"><StateBlock state="empty" :title="emptyTitle ?? defaults.emptyTitle" :message="emptyMessage" /></slot>
      </template>
    </UiTableContent>

    <nav v-if="showPagination" :aria-label="tableLabels.pagination" class="ui-pagination text-sm" data-test="pagination">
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
