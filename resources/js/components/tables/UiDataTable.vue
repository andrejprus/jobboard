<script setup>
import { computed, onMounted, onScopeDispose, ref } from 'vue';
import { useLanguageStore } from '@/stores/language';
import StateBlock from '../feedback/StateBlock.vue';
import UiButton from '../ui/UiButton.vue';
import { useComponentCopy } from '../copy';

// A sortable, paginated table with loading / empty / error states. It owns no data: the page
// loads rows, passes them in and reacts to the events.
//   columns: [{ key: 'name', label: 'Name', sortable?: true, align?: 'right' }]
//   rows: array of objects; cell content comes from row[key] or the `cell-<key>` slot ({ row, value })
//   sort: { key, dir: 'asc' | 'desc' } the current order; @sort emits the next { key, dir }
//   pagination: page (1-based), lastPage, total; @update:page emits the requested page
//   states: `loading`, `error` (a message string; @retry), otherwise `emptyTitle`/`emptyMessage` when rows is empty
const props = defineProps({
    columns: { type: Array, required: true },
    rows: { type: Array, default: () => [] },
    rowKey: { type: String, default: 'id' },
    caption: { type: String, required: true },
    sort: { type: Object, default: () => ({ key: null, dir: 'asc' }) },
    page: { type: Number, default: 1 },
    lastPage: { type: Number, default: 1 },
    total: { type: Number, default: null },
    loading: { type: Boolean, default: false },
    disabled: Boolean,
    error: { type: String, default: '' },
    emptyTitle: { type: String, default: undefined },
    emptyMessage: { type: String, default: '' },
    errorTitle: { type: String, default: undefined },
    retryLabel: { type: String, default: undefined },
    loadingText: { type: String, default: undefined },
    labels: { type: Object, default: undefined },
});

const emit = defineEmits(['sort', 'update:page', 'retry']);
const locked = computed(() => props.loading || props.disabled);

const alignClass = (column) => (column.align === 'right' ? 'text-right' : column.align === 'center' ? 'text-center' : 'text-left');

const ariaSort = (column) => {
    if (!column.sortable) return undefined;
    if (props.sort?.key !== column.key) return 'none';
    return props.sort.dir === 'desc' ? 'descending' : 'ascending';
};

function requestSort(column) {
    if (locked.value) return;
    const same = props.sort?.key === column.key;
    emit('sort', { key: column.key, dir: same && props.sort.dir === 'asc' ? 'desc' : 'asc' });
}

function goTo(page) {
    if (!locked.value && page >= 1 && page <= props.lastPage && page !== props.page) emit('update:page', page);
}

function retry() {
    if (!locked.value) emit('retry');
}

const showRows = computed(() => !props.loading && !props.error && props.rows.length > 0);
const showPagination = computed(() => props.lastPage > 1 || props.total !== null);
const cellKey = (row, index) => row[props.rowKey] ?? index;
const defaults = useComponentCopy();
const { text: t } = useLanguageStore();
const tableLabels = computed(() => props.labels ?? defaults.value.table);
const scrollRegion = ref(null);
const table = ref(null);
const overflow = ref(false);
let observer;
onMounted(() => {
    const region = scrollRegion.value;
    const measure = () => { overflow.value = region.scrollWidth > region.clientWidth; };
    measure();
    if (typeof ResizeObserver === 'function') {
        observer = new ResizeObserver(measure);
        observer.observe(region);
        observer.observe(table.value);
    }
});
onScopeDispose(() => observer?.disconnect());
</script>

<template>
  <div class="ui-table overflow-hidden rounded-lg bg-surface shadow-sm ring-1 ring-subtle" :aria-busy="loading || undefined" data-test="data-table">
    <div ref="scrollRegion" class="overflow-x-auto focus-visible:outline focus-visible:-outline-offset-2 focus-visible:outline-focus"
      :role="overflow ? 'region' : undefined" :aria-label="overflow ? caption : undefined" :tabindex="overflow ? 0 : undefined">
      <table ref="table" class="min-w-full divide-y divide-subtle text-sm">
        <caption class="sr-only">{{ caption }}</caption>
        <thead class="bg-canvas">
          <tr>
            <th
              v-for="column in columns"
              :key="column.key"
              scope="col"
              :aria-sort="ariaSort(column)"
              class="px-4 py-2.5 font-semibold text-secondary"
              :class="alignClass(column)"
            >
              <button v-if="column.sortable" type="button" class="group inline-flex items-center gap-1 rounded font-semibold hover:text-strong focus-visible:outline focus-visible:outline-2 focus-visible:outline-primary" :disabled="locked" data-test="sort-button" @click="requestSort(column)">
                {{ column.labelKey ? t(column.labelKey) : column.label }}
                <span aria-hidden="true" class="text-xs text-muted" :class="{ 'text-strong': sort?.key === column.key }">{{ sort?.key === column.key ? (sort.dir === 'desc' ? '▼' : '▲') : '⇅' }}</span>
                <span v-if="sort?.key === column.key" class="sr-only">({{ sort.dir === 'desc' ? tableLabels.sortedDescending : tableLabels.sortedAscending }})</span>
              </button>
              <template v-else>{{ column.labelKey ? t(column.labelKey) : column.label }}</template>
            </th>
          </tr>
        </thead>
        <tbody v-if="showRows" class="divide-y divide-subtle">
          <tr v-for="(row, index) in rows" :key="cellKey(row, index)" class="hover:bg-canvas" data-test="data-row">
            <td v-for="column in columns" :key="column.key" class="px-4 py-2.5 text-strong" :class="alignClass(column)">
              <slot :name="`cell-${column.key}`" :row="row" :value="row[column.key]">{{ row[column.key] }}</slot>
            </td>
          </tr>
        </tbody>
        <tbody v-else>
          <tr>
            <td :colspan="columns.length" class="p-4">
              <slot v-if="loading" name="loading"><StateBlock state="loading" :title="loadingText ?? defaults.loading" /></slot>
              <slot v-else-if="error" name="error" :message="error" :retry="retry" :disabled="disabled">
                <StateBlock state="error" :title="errorTitle ?? defaults.errorTitle" :message="error"
                  :action-label="disabled ? undefined : retryLabel ?? defaults.retry" @action="retry" />
              </slot>
              <slot v-else name="empty"><StateBlock state="empty" :title="emptyTitle ?? defaults.emptyTitle" :message="emptyMessage" /></slot>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <nav v-if="showPagination" :aria-label="tableLabels.pagination" class="flex flex-wrap items-center justify-between gap-3 border-t border-subtle px-4 py-2.5 text-sm" data-test="pagination">
      <p class="text-secondary">
        <span data-test="page-status">{{ tableLabels.page(page, lastPage) }}</span>
        <span v-if="total !== null" class="ml-2 text-muted" data-test="page-total">{{ tableLabels.total(total) }}</span>
      </p>
      <div class="flex flex-wrap items-center gap-2">
        <UiButton variant="secondary" size="sm" :disabled="page <= 1 || locked" data-test="page-prev" @click="goTo(page - 1)">{{ tableLabels.previous }}</UiButton>
        <UiButton variant="secondary" size="sm" :disabled="page >= lastPage || locked" data-test="page-next" @click="goTo(page + 1)">{{ tableLabels.next }}</UiButton>
      </div>
    </nav>
  </div>
</template>
