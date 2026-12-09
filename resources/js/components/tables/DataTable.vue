<script setup>
import { computed } from 'vue';
import StateBlock from '../feedback/StateBlock.vue';
import { defaults } from '../copy';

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
    error: { type: String, default: '' },
    emptyTitle: { type: String, default: defaults.emptyTitle },
    emptyMessage: { type: String, default: '' },
    errorTitle: { type: String, default: defaults.errorTitle },
    retryLabel: { type: String, default: defaults.retry },
    loadingText: { type: String, default: defaults.loading },
    labels: { type: Object, default: () => defaults.table },
});

const emit = defineEmits(['sort', 'update:page', 'retry']);

const alignClass = (column) => (column.align === 'right' ? 'text-right' : column.align === 'center' ? 'text-center' : 'text-left');

const ariaSort = (column) => {
    if (!column.sortable) return undefined;
    if (props.sort?.key !== column.key) return 'none';
    return props.sort.dir === 'desc' ? 'descending' : 'ascending';
};

function requestSort(column) {
    const same = props.sort?.key === column.key;
    emit('sort', { key: column.key, dir: same && props.sort.dir === 'asc' ? 'desc' : 'asc' });
}

function goTo(page) {
    if (page >= 1 && page <= props.lastPage && page !== props.page) emit('update:page', page);
}

const showRows = computed(() => !props.loading && !props.error && props.rows.length > 0);
const showPagination = computed(() => props.lastPage > 1 || props.total !== null);
const cellKey = (row, index) => row[props.rowKey] ?? index;
</script>

<template>
  <div class="overflow-hidden rounded-lg bg-white shadow-sm ring-1 ring-gray-900/5" :aria-busy="loading ? 'true' : undefined" data-test="data-table">
    <div class="overflow-x-auto">
      <table class="min-w-full divide-y divide-gray-200 text-sm">
        <caption class="sr-only">{{ caption }}</caption>
        <thead class="bg-gray-50">
          <tr>
            <th
              v-for="column in columns"
              :key="column.key"
              scope="col"
              :aria-sort="ariaSort(column)"
              class="px-4 py-2.5 font-semibold text-gray-700"
              :class="alignClass(column)"
            >
              <button v-if="column.sortable" type="button" class="group inline-flex items-center gap-1 rounded font-semibold hover:text-gray-900 focus-visible:outline focus-visible:outline-2 focus-visible:outline-primary-600" data-test="sort-button" @click="requestSort(column)">
                {{ column.label }}
                <span aria-hidden="true" class="text-xs text-gray-400" :class="{ 'text-gray-900': sort?.key === column.key }">{{ sort?.key === column.key ? (sort.dir === 'desc' ? '▼' : '▲') : '⇅' }}</span>
                <span v-if="sort?.key === column.key" class="sr-only">({{ sort.dir === 'desc' ? labels.sortedDescending : labels.sortedAscending }})</span>
              </button>
              <template v-else>{{ column.label }}</template>
            </th>
          </tr>
        </thead>
        <tbody v-if="showRows" class="divide-y divide-gray-100">
          <tr v-for="(row, index) in rows" :key="cellKey(row, index)" class="hover:bg-gray-50" data-test="data-row">
            <td v-for="column in columns" :key="column.key" class="px-4 py-2.5 text-gray-900" :class="alignClass(column)">
              <slot :name="`cell-${column.key}`" :row="row" :value="row[column.key]">{{ row[column.key] }}</slot>
            </td>
          </tr>
        </tbody>
        <tbody v-else>
          <tr>
            <td :colspan="columns.length" class="p-4">
              <StateBlock v-if="loading" state="loading" :title="loadingText" />
              <StateBlock v-else-if="error" state="error" :title="errorTitle" :message="error" :action-label="retryLabel" @action="emit('retry')" />
              <slot v-else name="empty"><StateBlock state="empty" :title="emptyTitle" :message="emptyMessage" /></slot>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <nav v-if="showPagination" :aria-label="labels.pagination" class="flex items-center justify-between gap-3 border-t border-gray-200 px-4 py-2.5 text-sm" data-test="pagination">
      <p class="text-gray-600">
        <span data-test="page-status">{{ labels.page(page, lastPage) }}</span>
        <span v-if="total !== null" class="ml-2 text-gray-500" data-test="page-total">{{ labels.total(total) }}</span>
      </p>
      <div class="flex items-center gap-2">
        <button type="button" class="rounded-md px-3 py-1.5 font-semibold ring-1 ring-inset ring-gray-300 hover:bg-gray-50 disabled:cursor-not-allowed disabled:opacity-50" :disabled="page <= 1 || loading" data-test="page-prev" @click="goTo(page - 1)">{{ labels.previous }}</button>
        <button type="button" class="rounded-md px-3 py-1.5 font-semibold ring-1 ring-inset ring-gray-300 hover:bg-gray-50 disabled:cursor-not-allowed disabled:opacity-50" :disabled="page >= lastPage || loading" data-test="page-next" @click="goTo(page + 1)">{{ labels.next }}</button>
      </div>
    </nav>
  </div>
</template>
