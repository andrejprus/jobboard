<script setup>
import UiDisclosure from '@/components/ui/UiDisclosure.vue';
import { ref, useTemplateRef, watchPostEffect } from 'vue';
import { fieldIcon } from '../forms/fieldIcons';
import UiSkeleton from '../feedback/UiSkeleton.vue';
import UiIcon from '../icons/UiIcon.vue';

defineProps({
    rows: { type: Array, required: true },
    columns: { type: Array, required: true },
    columnAttributes: { type: Object, required: true },
    caption: { type: String, required: true },
    label: { type: Function, required: true },
    rowName: { type: Function, required: true },
    cardGridClass: String,
    pinned: String,
    cards: Boolean,
    stickyHeader: Boolean,
    selectable: Boolean,
    skeleton: Boolean,
});

const scrollRegion = useTemplateRef('scrollRegion');
const tableElement = useTemplateRef('tableElement');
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
  <div v-if="cards" class="ui-table-cards">
    <ul v-if="rows.length" role="list" :aria-label="caption" class="grid gap-3" :class="cardGridClass">
      <li v-for="row in rows" :key="row.id" class="min-w-0">
        <slot name="card" :row="row">
          <UiDisclosure class="ui-table-card" :data-selected="row.getIsSelected() || undefined" summary-class="">
            <template #summary>
              <span>{{ rowName(row.original) }}</span>
              <UiIcon name="lucide:chevron-down" class="ui-table-chevron" decorative />
            </template>
            <slot name="select" :row="row" />
            <dl class="ui-table-facts">
              <div v-for="cell in row.getVisibleCells()" :key="cell.id" :data-column="cell.column.id">
                <dt><UiIcon :name="fieldIcon(cell.column.id)" decorative /><span>{{ label(cell.column.columnDef.meta) }}</span></dt>
                <dd><slot name="cell" :row="row.original" :column="cell.column.id" :value="cell.getValue()" /></dd>
              </div>
            </dl>
          </UiDisclosure>
        </slot>
      </li>
    </ul>
    <div v-else-if="skeleton" class="grid gap-3" aria-hidden="true">
      <div v-for="item in 4" :key="item" class="grid gap-2 rounded-lg border border-subtle p-3" data-test="table-skeleton">
        <UiSkeleton width="70%" /><UiSkeleton width="40%" />
      </div>
    </div>
    <slot v-else name="status" />
  </div>
  <div v-else ref="scrollRegion" class="ui-table-scroll focus-visible:outline focus-visible:-outline-offset-2 focus-visible:outline-focus"
    :role="overflow ? 'region' : undefined" :aria-label="overflow ? caption : undefined" :tabindex="overflow ? 0 : undefined"
    @keydown="scrollHorizontally">
    <table ref="tableElement" class="min-w-full divide-y divide-subtle text-sm" :data-pinned-column="pinned || undefined"
      :data-sticky-selection="selectable && pinned ? true : undefined">
      <caption class="sr-only">{{ caption }}</caption>
      <thead :class="{ 'ui-table-sticky': stickyHeader }">
        <slot name="heading" />
      </thead>
      <tbody v-if="rows.length" class="divide-y divide-subtle">
        <tr v-for="row in rows" :key="row.id" :data-selected="row.getIsSelected() || undefined" data-test="data-row">
          <td v-if="selectable" class="ui-table-cell ui-table-selection-cell">
            <slot name="select" :row="row" />
          </td>
          <td v-for="cell in row.getVisibleCells()" :key="cell.id" class="ui-table-cell text-strong"
            v-bind="columnAttributes[cell.column.id]">
            <slot name="cell" :row="row.original" :column="cell.column.id" :value="cell.getValue()" />
          </td>
        </tr>
      </tbody>
      <tbody v-else-if="skeleton" class="divide-y divide-subtle" aria-hidden="true">
        <tr v-for="row in 4" :key="row" data-test="table-skeleton">
          <td v-if="selectable" class="ui-table-cell"><UiSkeleton width="70%" /></td>
          <td v-for="column in columns" :key="column.id" class="ui-table-cell">
            <UiSkeleton width="70%" />
          </td>
        </tr>
      </tbody>
      <tbody v-else>
        <tr>
          <td :colspan="Math.max(1, columns.length + Number(selectable))" class="p-4">
            <slot name="status" />
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>
